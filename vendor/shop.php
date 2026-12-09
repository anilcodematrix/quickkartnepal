<?php
// The vendor's shop: set it up the first time, then change its details or open / close it.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

$error = '';
$values = $shop ?: ['name' => '', 'name_np' => '', 'address' => '', 'phone' => $user['phone'], 'distance_km' => '', 'is_open' => 1];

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

        flash($open ? 'Your shop is open. Customers can order now.' : 'Your shop is closed. Customers can\'t order until you open it.');
        header('Location: ' . backTo($_POST['back'] ?? '', 'shop.php'));
        exit;

    // Save the shop details
    } elseif ($action === 'save') {
        $values = [
            'name' => trim($_POST['name'] ?? ''),
            'name_np' => trim($_POST['name_np'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'distance_km' => trim($_POST['distance_km'] ?? ''),
            'is_open' => $shop['is_open'] ?? 1,
        ];

        // Is the name already used by another shop?
        $stmt = mysqli_prepare($conn, 'SELECT shop_id FROM shops WHERE name = ? AND shop_id != ?');
        $myShopId = $shop['shop_id'] ?? 0;
        mysqli_stmt_bind_param($stmt, 'si', $values['name'], $myShopId);
        mysqli_stmt_execute($stmt);
        $nameTaken = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($values['name'] === '' || $values['address'] === '' || $values['phone'] === '') {
            $error = 'Shop name, address and phone are required.';
        } elseif (mb_strlen($values['name']) > 100 || mb_strlen($values['name_np']) > 100 || mb_strlen($values['address']) > 150) {
            $error = 'Some of the details are too long.';
        } elseif ($nameTaken) {
            $error = 'Another shop already has this name. Please add your area, like "Ram Kirana Tokha".';
        } elseif (!preg_match('/^9\d{9}$|^0\d{6,9}$/', $values['phone'])) {
            $error = 'Please enter a mobile number like 98XXXXXXXX or a landline like 014XXXXXX.';
        } elseif ($values['distance_km'] !== '' && (!is_numeric($values['distance_km']) || $values['distance_km'] < 0 || $values['distance_km'] > 50)) {
            $error = 'Distance must be a number of km between 0 and 50.';
        } else {
            [$photo, $error] = savePhoto($_FILES['photo'] ?? null, 'shops', 'shop_' . $user['user_id']);
        }

        if ($error === '') {
            $nameNp = $values['name_np'] === '' ? null : $values['name_np'];
            $distance = $values['distance_km'] === '' ? null : round($values['distance_km'], 1);

            if ($shop) {
                $stmt = mysqli_prepare($conn, 'UPDATE shops SET name = ?, name_np = ?, address = ?, phone = ?, distance_km = ? WHERE shop_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssdi', $values['name'], $nameNp, $values['address'], $values['phone'], $distance, $shop['shop_id']);
                mysqli_stmt_execute($stmt);

                if ($photo) {
                    deleteUpload($shop['photo']);
                    $stmt = mysqli_prepare($conn, 'UPDATE shops SET photo = ? WHERE shop_id = ?');
                    mysqli_stmt_bind_param($stmt, 'si', $photo, $shop['shop_id']);
                    mysqli_stmt_execute($stmt);
                }

                flash('Shop details saved.');
                header('Location: shop.php');
            } else {
                $stmt = mysqli_prepare($conn, 'INSERT INTO shops (user_id, name, name_np, address, phone, distance_km, photo) VALUES (?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssds', $user['user_id'], $values['name'], $nameNp, $values['address'], $values['phone'], $distance, $photo);
                mysqli_stmt_execute($stmt);

                flash('Your shop is ready! Now add the products you sell.');
                header('Location: products.php');
            }
            exit;
        }
    }
}

$page = 'vendor/shop.php';
$roleLabel = $shop ? 'Vendor · ' . $shop['name'] : 'Vendor';
$menu = $shop ? vendorMenu($conn, $shop) : [['vendor/shop.php', 'Set up shop', 0]];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $shop ? 'My shop' : 'Set up your shop' ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/panel.css">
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

        <div class="panel-grid">
            <form method="post" action="shop.php" enctype="multipart/form-data" class="box form">
                <?= tokenField() ?>
                <input type="hidden" name="action" value="save">

                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <label for="name">Shop name</label>
                <input type="text" name="name" id="name" value="<?= htmlspecialchars($values['name']) ?>" placeholder="Shrestha Kirana Pasal" maxlength="100" required>

                <label for="name_np">Shop name in Nepali <span class="optional">(optional)</span></label>
                <input type="text" name="name_np" id="name_np" value="<?= htmlspecialchars($values['name_np'] ?? '') ?>" placeholder="श्रेष्ठ किराना पसल" maxlength="100">

                <label for="address">Address</label>
                <input type="text" name="address" id="address" value="<?= htmlspecialchars($values['address'] ?? '') ?>" placeholder="Tokha-8, Kathmandu" maxlength="150" required>

                <label for="phone">Shop phone</label>
                <input type="tel" name="phone" id="phone" value="<?= htmlspecialchars($values['phone'] ?? '') ?>" placeholder="98XXXXXXXX" maxlength="10" required>

                <label for="distance_km">Distance from Tokha-8 in km <span class="optional">(optional)</span></label>
                <input type="number" name="distance_km" id="distance_km" value="<?= htmlspecialchars($values['distance_km'] ?? '') ?>" min="0" max="50" step="0.1" placeholder="1.5">

                <label for="photo">Shop photo <span class="optional">(optional, JPG / PNG / WEBP, up to 2 MB)</span></label>
                <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">

                <button type="submit" class="btn btn-green"><?= $shop ? 'Save details' : 'Create my shop' ?></button>
            </form>

            <?php if ($shop): ?>
                <aside>
                    <section class="box">
                        <h2>Open or closed</h2>
                        <p class="open-state">
                            <?= $shop['is_open'] ? '<span class="status status-green">Open now</span>' : '<span class="status status-red">Closed now</span>' ?>
                        </p>
                        <p class="note">When the shop is closed, customers can see your products but can't order them.</p>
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
</body>
</html>
