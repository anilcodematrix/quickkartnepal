<?php
// The vendor's shop: set it up the first time, then change its details or open / close it.
// The vendor puts the shop on a map, and chooses how far it delivers and its opening hours.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

$error = '';
$values = $shop ?: [
    'name' => '', 'name_np' => '', 'address' => '', 'phone' => $user['phone'], 'latitude' => '', 'longitude' => '',
    'delivery_km' => 3, 'open_time' => '07:00', 'close_time' => '21:00', 'lead_days' => 2, 'is_open' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!tokenOk()) {
        $error = 'Please try again.';

    // Open or close the shop (button on the dashboard and on this page)
    } elseif ($action === 'toggle' && $shop) {
        $open = $shop['is_open'] ? 0 : 1;
        $stmt = mysqli_prepare($conn, 'UPDATE shops SET is_open = ? WHERE shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $open, $shop['shop_id']);
        mysqli_stmt_execute($stmt);

        flash($open ? 'Your shop is open. Customers can order during your opening hours.' : 'Your shop is closed. Customers can\'t order until you open it.');
        header('Location: ' . backTo($_POST['back'] ?? '', 'shop.php'));
        exit;

    // Save the shop details
    } elseif ($action === 'save') {
        $values = [
            'name' => trim($_POST['name'] ?? ''),
            'name_np' => trim($_POST['name_np'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'latitude' => trim($_POST['latitude'] ?? ''),
            'longitude' => trim($_POST['longitude'] ?? ''),
            'delivery_km' => $_POST['delivery_km'] ?? '',
            'open_time' => $_POST['open_time'] ?? '',
            'close_time' => $_POST['close_time'] ?? '',
            'lead_days' => $_POST['lead_days'] ?? '',
            'is_open' => $shop['is_open'] ?? 1,
        ];

        // Is the name already used by another shop?
        $stmt = mysqli_prepare($conn, 'SELECT shop_id FROM shops WHERE name = ? AND shop_id != ?');
        $myShopId = $shop['shop_id'] ?? 0;
        mysqli_stmt_bind_param($stmt, 'si', $values['name'], $myShopId);
        mysqli_stmt_execute($stmt);
        $nameTaken = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $timeOk = preg_match('/^\d{2}:\d{2}$/', $values['open_time']) && preg_match('/^\d{2}:\d{2}$/', $values['close_time']);

        if ($values['name'] === '' || $values['address'] === '' || $values['phone'] === '') {
            $error = 'Shop name, address and phone are required.';
        } elseif (mb_strlen($values['name']) > 100 || mb_strlen($values['name_np']) > 100 || mb_strlen($values['address']) > 150) {
            $error = 'Some of the details are too long.';
        } elseif ($nameTaken) {
            $error = 'Another shop already has this name. Please add your area, like "Ram Kirana Tokha".';
        } elseif (!preg_match('/^9\d{9}$|^0\d{6,9}$/', $values['phone'])) {
            $error = 'Please enter a mobile number like 98XXXXXXXX or a landline like 014XXXXXX.';
        } elseif (!validSpot($values['latitude'], $values['longitude'])) {
            $error = 'Please put your shop on the map: click the spot where your shop is.';
        } elseif (!in_array((int) $values['delivery_km'], DELIVERY_KM_CHOICES)) {
            $error = 'Please choose how far you deliver.';
        } elseif (!$timeOk || $values['open_time'] >= $values['close_time']) {
            $error = 'Please choose the opening hours. The shop must close later than it opens, on the same day.';
        } elseif (!ctype_digit((string) $values['lead_days']) || $values['lead_days'] < 1 || $values['lead_days'] > 7) {
            $error = 'Please choose how many days your supplier takes.';
        } else {
            [$photo, $error] = savePhoto($_FILES['photo'] ?? null, 'shops', 'shop_' . $user['user_id']);
        }

        if ($error === '') {
            $nameNp = $values['name_np'] === '' ? null : $values['name_np'];
            $lat = round($values['latitude'], 6);
            $lng = round($values['longitude'], 6);
            $km = (int) $values['delivery_km'];
            $leadDays = (int) $values['lead_days'];

            if ($shop) {
                // A shop QuickKart did not approve goes back to be checked again when it is saved
                $stmt = mysqli_prepare($conn, "UPDATE shops SET name = ?, name_np = ?, address = ?, phone = ?, latitude = ?, longitude = ?,
                                               delivery_km = ?, open_time = ?, close_time = ?, lead_days = ?,
                                               admin_note = IF(status = 'rejected', NULL, admin_note), status = IF(status = 'rejected', 'waiting', status)
                                               WHERE shop_id = ?");
                mysqli_stmt_bind_param($stmt, 'ssssddissii', $values['name'], $nameNp, $values['address'], $values['phone'], $lat, $lng,
                                       $km, $values['open_time'], $values['close_time'], $leadDays, $shop['shop_id']);
                mysqli_stmt_execute($stmt);

                if ($photo) {
                    deleteUpload($shop['photo']);
                    $stmt = mysqli_prepare($conn, 'UPDATE shops SET photo = ? WHERE shop_id = ?');
                    mysqli_stmt_bind_param($stmt, 'si', $photo, $shop['shop_id']);
                    mysqli_stmt_execute($stmt);
                }

                flash($shop['status'] === 'rejected' ? 'Saved and sent to QuickKart to check again.' : 'Shop details saved.');
                header('Location: shop.php');
            } else {
                $stmt = mysqli_prepare($conn, 'INSERT INTO shops (user_id, name, name_np, address, phone, latitude, longitude, delivery_km, open_time, close_time, lead_days, photo)
                                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssddissis', $user['user_id'], $values['name'], $nameNp, $values['address'], $values['phone'], $lat, $lng,
                                       $km, $values['open_time'], $values['close_time'], $leadDays, $photo);
                mysqli_stmt_execute($stmt);

                flash('Your shop is made! QuickKart will check it before customers can see it. Add the products you sell meanwhile.');
                header('Location: products.php');
            }
            exit;
        }
    }
}

$page = 'vendor/shop.php';
$roleLabel = $shop ? 'Vendor · ' . $shop['name'] : 'Vendor';
$menu = $shop ? vendorMenu($conn, $shop) : [['vendor/shop.php', 'Set up shop', 0]];

// For the map (see includes/map-picker.php)
$pickLat = $values['latitude'] ?? '';
$pickLng = $values['longitude'] ?? '';
$pickLetter = 'S';
$pickKmInput = 'delivery_km';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $shop ? 'My shop' : 'Set up your shop' ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1><?= $shop ? 'My shop' : 'Set up your shop' ?></h1>
                <p><?= $shop ? 'These details are shown to customers.' : 'Tell customers about your kirana shop. You can change this later.' ?></p>
            </div>
        </header>

        <?= showFlash() ?>

        <?php include __DIR__ . '/../includes/shop-status.php'; ?>

        <?php if ($shop && $shop['latitude'] === null): ?>
            <p class="msg error">Customers can't see your shop yet. Put it on the map below and press "Save details".</p>
        <?php endif; ?>

        <div class="panel-grid">
            <form method="post" action="shop.php" enctype="multipart/form-data" class="box form shop-form">
                <?= tokenField() ?>
                <input type="hidden" name="action" value="save">

                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <h2>Shop details</h2>

                <label for="name">Shop name</label>
                <input type="text" name="name" id="name" value="<?= htmlspecialchars($values['name']) ?>" placeholder="Shrestha Kirana Pasal" maxlength="100" required>

                <label for="name_np">Shop name in Nepali <span class="optional">(optional)</span></label>
                <input type="text" name="name_np" id="name_np" value="<?= htmlspecialchars($values['name_np'] ?? '') ?>" placeholder="श्रेष्ठ किराना पसल" maxlength="100">

                <div class="two-fields">
                    <div>
                        <label for="address">Address</label>
                        <input type="text" name="address" id="address" value="<?= htmlspecialchars($values['address'] ?? '') ?>" placeholder="Tokha-8, Kathmandu" maxlength="150" required>
                    </div>
                    <div>
                        <label for="phone">Shop phone</label>
                        <input type="tel" name="phone" id="phone" value="<?= htmlspecialchars($values['phone'] ?? '') ?>" placeholder="98XXXXXXXX" maxlength="10" required>
                    </div>
                </div>

                <h2 class="form-section">Where is your shop?</h2>
                <p class="note">Customers see shops near them, and riders use this pin to find you.</p>
                <?php include __DIR__ . '/../includes/map-picker.php'; ?>

                <div class="two-fields">
                    <div>
                        <label for="delivery_km">You deliver up to</label>
                        <select name="delivery_km" id="delivery_km">
                            <?php foreach (DELIVERY_KM_CHOICES as $km): ?>
                                <option value="<?= $km ?>" <?= (int) $values['delivery_km'] === $km ? 'selected' : '' ?>><?= $km ?> km away</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="lead_days">Your supplier brings stock in</label>
                        <select name="lead_days" id="lead_days">
                            <?php for ($d = 1; $d <= 7; $d++): ?>
                                <option value="<?= $d ?>" <?= (int) $values['lead_days'] === $d ? 'selected' : '' ?>><?= $d ?> <?= $d === 1 ? 'day' : 'days' ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <p class="note">Change it and the map zooms out to show a green circle of how far you deliver. Customers outside it can't order from you.
                    The supplier days are used by the demand forecast.</p>

                <h2 class="form-section">Opening hours</h2>
                <div class="two-fields">
                    <div>
                        <label for="open_time">Opens at</label>
                        <input type="time" name="open_time" id="open_time" value="<?= htmlspecialchars(substr($values['open_time'], 0, 5)) ?>" required>
                    </div>
                    <div>
                        <label for="close_time">Closes at</label>
                        <input type="time" name="close_time" id="close_time" value="<?= htmlspecialchars(substr($values['close_time'], 0, 5)) ?>" required>
                    </div>
                </div>
                <p class="note">Customers can order only during these hours.</p>

                <label for="photo">Shop photo <span class="optional">(optional, JPG / PNG / WEBP, up to 2 MB)</span></label>
                <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">

                <button type="submit" class="btn btn-green"><?= $shop ? 'Save details' : 'Create my shop' ?></button>
            </form>

            <?php if ($shop): ?>
                <aside>
                    <section class="box">
                        <h2>Open or closed</h2>
                        <p class="open-state">
                            <?= shopOpenNow($shop) ? '<span class="status status-green">Open now</span>' : '<span class="status status-red">' . closedText($shop) . '</span>' ?>
                        </p>
                        <p class="note">Opening hours: <?= shopHours($shop) ?>.</p>
                        <p class="note">Taking a day off? Close the shop. Customers can see your products but can't order them until you open it again.</p>
                        <form method="post" action="shop.php">
                            <?= tokenField() ?>
                            <button type="submit" name="action" value="toggle" class="btn <?= $shop['is_open'] ? 'btn-outline' : 'btn-green' ?>">
                                <?= $shop['is_open'] ? 'Close the shop' : 'Open the shop' ?>
                            </button>
                        </form>
                    </section>

                    <section class="box">
                        <h2>Photo</h2>
                        <?php if ($shop['photo'] && file_exists(dirname(__DIR__) . '/' . $shop['photo'])): ?>
                            <img src="<?= BASE_URL . htmlspecialchars($shop['photo']) ?>" alt="" class="shop-preview">
                        <?php else: ?>
                            <p class="note">No photo yet. Customers see your shop's first letters instead.</p>
                        <?php endif; ?>
                    </section>
                </aside>
            <?php endif; ?>
        </div>
    </main>

</div>
<?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
