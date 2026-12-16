<?php
// The customer's delivery spot: a pin on the map and the address (house, street, landmark).
// Shops are sorted by distance from this spot, and the customer can order only from shops that deliver here.
// The spot can also be saved with a name, like Home or Work (the addresses table), to switch back to it with one tap.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$back = backTo($_POST['back'] ?? $_GET['back'] ?? '', 'index.php');

const MAX_PLACES = 10;
const PLACE_NAMES = ['Home', 'Work', 'Parents\' home', 'Hostel'];

[$lat, $lng, $hasSpot] = customerSpot($user);
$address = $user['address'] ?? '';
$pickLat = $hasSpot ? $lat : '';
$pickLng = $hasSpot ? $lng : '';
$label = '';
$error = '';

// The customer's saved places
function savedPlaces($conn, $userId)
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM addresses WHERE user_id = ? ORDER BY label');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// Makes a spot the customer's delivery spot
function useSpot($conn, $userId, $address, $lat, $lng)
{
    $stmt = mysqli_prepare($conn, 'UPDATE users SET address = ?, latitude = ?, longitude = ? WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'sddi', $address, $lat, $lng, $userId);
    mysqli_stmt_execute($stmt);
}

$action = $_POST['action'] ?? 'save';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['use', 'delete'])) {
    // "Use this" or "Delete" on a saved place
    $placeId = (int) ($_POST['address_id'] ?? 0);
    $stmt = mysqli_prepare($conn, 'SELECT * FROM addresses WHERE address_id = ? AND user_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $placeId, $user['user_id']);
    mysqli_stmt_execute($stmt);
    $place = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk() || !$place) {
        flash('Please try again.', 'error');
        header('Location: location.php?back=' . rawurlencode($back));
    } elseif ($action === 'use') {
        useSpot($conn, $user['user_id'], $place['address'], $place['latitude'], $place['longitude']);
        flash('Delivering to ' . $place['label'] . ' now.');
        header('Location: ' . $back);
    } else {
        $stmt = mysqli_prepare($conn, 'DELETE FROM addresses WHERE address_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $placeId, $user['user_id']);
        mysqli_stmt_execute($stmt);
        flash($place['label'] . ' was deleted from your saved places.');
        header('Location: location.php?back=' . rawurlencode($back));
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['address'] ?? '');
    $pickLat = trim($_POST['latitude'] ?? '');
    $pickLng = trim($_POST['longitude'] ?? '');
    $label = trim($_POST['label'] ?? '');

    // Is there a saved place with this name already? Then it is changed, not added.
    $sameName = null;
    foreach (savedPlaces($conn, $user['user_id']) as $place) {
        if (mb_strtolower($place['label']) === mb_strtolower($label)) {
            $sameName = $place;
        }
    }

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif (!validSpot($pickLat, $pickLng)) {
        $error = 'Please click the map to put the pin on your home.';
    } elseif (mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        $error = 'Please write your address, like "Tokha-8, near Gaurighat temple, blue gate".';
    } elseif (mb_strlen($label) > 30) {
        $error = 'The name of the place can be at most 30 letters.';
    } elseif ($label !== '' && !$sameName && count(savedPlaces($conn, $user['user_id'])) >= MAX_PLACES) {
        $error = 'You can save up to ' . MAX_PLACES . ' places. Delete one first.';
    } else {
        $newLat = round($pickLat, 6);
        $newLng = round($pickLng, 6);
        useSpot($conn, $user['user_id'], $address, $newLat, $newLng);

        if ($label !== '' && $sameName) {
            $stmt = mysqli_prepare($conn, 'UPDATE addresses SET address = ?, latitude = ?, longitude = ? WHERE address_id = ?');
            mysqli_stmt_bind_param($stmt, 'sddi', $address, $newLat, $newLng, $sameName['address_id']);
            mysqli_stmt_execute($stmt);
        } elseif ($label !== '') {
            $stmt = mysqli_prepare($conn, 'INSERT INTO addresses (user_id, label, address, latitude, longitude) VALUES (?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'issdd', $user['user_id'], $label, $address, $newLat, $newLng);
            mysqli_stmt_execute($stmt);
        }

        flash('Delivery spot saved' . ($label !== '' ? ' as ' . $label : '') . '. You now see the shops that deliver there.');
        header('Location: ' . $back);
        exit;
    }
}

$places = savedPlaces($conn, $user['user_id']);

// How many shops deliver to the spot now (for the note under the map)
$shopsHere = 0;
if ($hasSpot) {
    $shopsHere = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops s WHERE ' . SHOP_LIVE_SQL . ' AND ' . distanceSql($lat, $lng) . ' <= s.delivery_km'))[0];
}

$pickLetter = 'H';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Delivery spot - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body narrow">
        <a href="<?= htmlspecialchars($back) ?>" class="back-link">← Back</a>
        <h1 class="page-title">Where should we deliver?</h1>
        <p class="page-sub">Put the pin on your home. You will see the shops near it, and the rider uses it to find you.</p>

        <?= showFlash() ?>

        <?php if ($places): ?>
            <section class="box places" id="places">
                <h2>Saved places</h2>
                <?php foreach ($places as $place): ?>
                    <?php $inUse = $hasSpot && abs($place['latitude'] - $lat) < 0.00001 && abs($place['longitude'] - $lng) < 0.00001; ?>
                    <div class="place-row">
                        <span>
                            <strong><?= htmlspecialchars($place['label']) ?></strong>
                            <?php if ($inUse): ?>
                                <span class="status status-green">In use</span>
                            <?php endif; ?>
                            <small><?= htmlspecialchars($place['address']) ?></small>
                        </span>
                        <form method="post" action="location.php" class="place-buttons">
                            <?= tokenField() ?>
                            <input type="hidden" name="address_id" value="<?= $place['address_id'] ?>">
                            <input type="hidden" name="back" value="<?= htmlspecialchars($back) ?>">
                            <?php if (!$inUse): ?>
                                <button type="submit" name="action" value="use" class="btn btn-green">Use this</button>
                            <?php endif; ?>
                            <button type="submit" name="action" value="delete" class="link-btn"
                                    onclick="return confirm('Delete this saved place?')">Delete</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <form method="post" action="location.php" class="box form">
            <?= tokenField() ?>
            <input type="hidden" name="back" value="<?= htmlspecialchars($back) ?>">

            <?php if ($error): ?>
                <p class="msg error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <?php include __DIR__ . '/../includes/map-picker.php'; ?>

            <?php if ($hasSpot): ?>
                <p class="note"><?= $shopsHere ?> <?= $shopsHere == 1 ? 'shop delivers' : 'shops deliver' ?> to your saved spot now.</p>
            <?php endif; ?>

            <label for="address">Address</label>
            <input type="text" name="address" id="address" value="<?= htmlspecialchars($address) ?>" placeholder="Tokha-8, near Gaurighat temple, blue gate" maxlength="255" required>

            <label for="label">Save it as <span class="optional">(optional, like Home or Work)</span></label>
            <input type="text" name="label" id="label" value="<?= htmlspecialchars($label) ?>" list="place-names" maxlength="30" placeholder="Home">
            <datalist id="place-names">
                <?php foreach (PLACE_NAMES as $name): ?>
                    <option value="<?= htmlspecialchars($name) ?>">
                <?php endforeach; ?>
            </datalist>

            <button type="submit" class="btn btn-green">Save delivery spot</button>
        </form>
    </main>

    <?php $navTab = 'account'; include __DIR__ . '/../includes/footer.php'; ?>

<?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
