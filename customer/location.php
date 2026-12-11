<?php
// The customer's delivery spot: a pin on the map and the address (house, street, landmark).
// Shops are sorted by distance from this spot, and the customer can order only from shops that deliver here.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$back = backTo($_POST['back'] ?? $_GET['back'] ?? '', 'index.php');

[$lat, $lng, $hasSpot] = customerSpot($user);
$address = $user['address'] ?? '';
$pickLat = $hasSpot ? $lat : '';
$pickLng = $hasSpot ? $lng : '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['address'] ?? '');
    $pickLat = trim($_POST['latitude'] ?? '');
    $pickLng = trim($_POST['longitude'] ?? '');

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif (!validSpot($pickLat, $pickLng)) {
        $error = 'Please click the map to put the pin on your home.';
    } elseif (mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        $error = 'Please write your address, like "Tokha-8, near Gaurighat temple, blue gate".';
    } else {
        $newLat = round($pickLat, 6);
        $newLng = round($pickLng, 6);
        $stmt = mysqli_prepare($conn, 'UPDATE users SET address = ?, latitude = ?, longitude = ? WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'sddi', $address, $newLat, $newLng, $user['user_id']);
        mysqli_stmt_execute($stmt);

        flash('Delivery spot saved. You now see the shops that deliver there.');
        header('Location: ' . $back);
        exit;
    }
}

// How many shops deliver to the spot now (for the note under the map)
$shopsHere = 0;
if ($hasSpot) {
    $shopsHere = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops s WHERE s.latitude IS NOT NULL AND ' . distanceSql($lat, $lng) . ' <= s.delivery_km'))[0];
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

            <button type="submit" class="btn btn-green">Save delivery spot</button>
        </form>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

<?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
