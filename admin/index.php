<?php
// Admin console, in tabs: Overview, Orders, Users and Shops.
require '../includes/db.php';
require '../includes/helpers.php';

$user = requireRole($conn, 'admin');

// ---------- Give a shop to a vendor ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'owner') {
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    $ownerId = (int) ($_POST['user_id'] ?? 0);

    // The new owner must be a vendor with no other shop
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE user_id = ? AND role = 'vendor'
                                   AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL AND shop_id != ?)");
    mysqli_stmt_bind_param($stmt, 'ii', $ownerId, $shopId);
    mysqli_stmt_execute($stmt);
    $vendor = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif ($ownerId !== 0 && !$vendor) {
        flash('Please choose a vendor who has no other shop.', 'error');
    } else {
        $owner = $ownerId === 0 ? null : $ownerId;
        $stmt = mysqli_prepare($conn, 'UPDATE shops SET user_id = ? WHERE shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $owner, $shopId);
        mysqli_stmt_execute($stmt);

        flash($vendor ? 'The shop now belongs to ' . $vendor['name'] . '.' : 'The shop has no owner now.');
    }

    header('Location: index.php?tab=shops');
    exit;
}

$tabs = ['overview' => 'Overview', 'orders' => 'Orders', 'users' => 'Users', 'shops' => 'Shops'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';

// Red numbers in the menu
$waitingForRider = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM orders WHERE rider_id IS NULL AND status IN ('preparing', 'ready')"))[0];
$shopsWithoutOwner = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops WHERE user_id IS NULL'))[0];

$menu = [
    ['admin/index.php?tab=overview', 'Overview', 0],
    ['admin/index.php?tab=orders', 'Orders', $waitingForRider],
    ['admin/index.php?tab=users', 'Users', 0],
    ['admin/index.php?tab=shops', 'Shops', $shopsWithoutOwner],
];
$page = 'admin/index.php?tab=' . $tab;
$roleLabel = 'Admin console';

$orderSql = "SELECT o.order_id, o.status, o.total, o.created_at, u.name AS customer, r.name AS rider,
                    (SELECT COUNT(*) FROM order_shops os WHERE os.order_id = o.order_id) AS shops
             FROM orders o JOIN users u ON u.user_id = o.user_id LEFT JOIN users r ON r.user_id = o.rider_id";

// ---------- Overview ----------
if ($tab === 'overview') {
    $stats = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
        (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'delivered') AS sales,
        (SELECT COALESCE(SUM(os.commission), 0) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
         WHERE o.status = 'delivered' AND os.status = 'ready') AS commission,
        (SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()) AS orders_today,
        (SELECT COUNT(*) FROM orders WHERE status IN ('placed', 'preparing', 'ready', 'picked_up')) AS active,
        (SELECT COUNT(*) FROM users WHERE role = 'customer') AS customers,
        (SELECT COUNT(*) FROM users WHERE role = 'vendor') AS vendors,
        (SELECT COUNT(*) FROM users WHERE role = 'rider') AS riders,
        (SELECT COUNT(*) FROM shops) AS shop_count"));

    $noRider = mysqli_fetch_all(mysqli_query($conn, "$orderSql WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready') ORDER BY o.order_id"), MYSQLI_ASSOC);
    $latest = mysqli_fetch_all(mysqli_query($conn, "$orderSql ORDER BY o.order_id DESC LIMIT 8"), MYSQLI_ASSOC);
}

// ---------- Orders ----------
$statuses = ['placed', 'preparing', 'ready', 'picked_up', 'delivered', 'cancelled'];
if ($tab === 'orders') {
    $status = in_array($_GET['status'] ?? '', $statuses) ? $_GET['status'] : '';

    if ($status) {
        $stmt = mysqli_prepare($conn, "$orderSql WHERE o.status = ? ORDER BY o.order_id DESC LIMIT 100");
        mysqli_stmt_bind_param($stmt, 's', $status);
        mysqli_stmt_execute($stmt);
        $orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    } else {
        $orders = mysqli_fetch_all(mysqli_query($conn, "$orderSql ORDER BY o.order_id DESC LIMIT 100"), MYSQLI_ASSOC);
    }
}

// ---------- Users ----------
$roles = ['customer', 'vendor', 'rider', 'admin'];
if ($tab === 'users') {
    $search = trim($_GET['q'] ?? '');
    $role = in_array($_GET['role'] ?? '', $roles) ? $_GET['role'] : '';
    $like = '%' . $search . '%';
    $roleFilter = $role === '' ? '%' : $role;

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, email, phone, role, google_id, created_at FROM users
                                   WHERE (name LIKE ? OR email LIKE ? OR phone LIKE ?) AND role LIKE ?
                                   ORDER BY user_id DESC LIMIT 200');
    mysqli_stmt_bind_param($stmt, 'ssss', $like, $like, $like, $roleFilter);
    mysqli_stmt_execute($stmt);
    $users = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// ---------- Shops ----------
if ($tab === 'shops') {
    $shops = mysqli_fetch_all(mysqli_query($conn, 'SELECT s.*, u.name AS owner,
                                                          (SELECT COUNT(*) FROM products p WHERE p.shop_id = s.shop_id) AS products,
                                                          (SELECT COUNT(*) FROM order_shops os WHERE os.shop_id = s.shop_id) AS orders
                                                   FROM shops s LEFT JOIN users u ON u.user_id = s.user_id ORDER BY s.name'), MYSQLI_ASSOC);

    // Vendors who don't have a shop yet
    $freeVendors = mysqli_fetch_all(mysqli_query($conn, "SELECT user_id, name, email FROM users
                                                         WHERE role = 'vendor' AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL)
                                                         ORDER BY name"), MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $tabs[$tab] ?> - Admin - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/panel.css">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include '../includes/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1><?= $tabs[$tab] ?></h1>
                <p>
                    <?php if ($tab === 'overview'): ?>QuickKart Nepal at a glance · <?= date('l, j M Y') ?>
                    <?php elseif ($tab === 'orders'): ?>Every order on QuickKart. Click one to see it.
                    <?php elseif ($tab === 'users'): ?>Customers, vendors, riders and admins.
                    <?php else: ?>Kirana shops and who owns them.
                    <?php endif; ?>
                </p>
            </div>
        </header>

        <?= showFlash() ?>

        <?php if ($tab === 'overview'): ?>
            <div class="stat-grid">
                <div class="stat">
                    <span>Total sales</span>
                    <strong><?= money($stats['sales']) ?></strong>
                    <small>Delivered orders</small>
                </div>
                <div class="stat">
                    <span>QuickKart earnings</span>
                    <strong><?= money($stats['commission']) ?></strong>
                    <small><?= COMMISSION_PERCENT ?>% commission</small>
                </div>
                <div class="stat">
                    <span>Orders today</span>
                    <strong><?= $stats['orders_today'] ?></strong>
                    <small><?= $stats['active'] ?> active now</small>
                </div>
                <div class="stat">
                    <span>People</span>
                    <strong><?= $stats['customers'] ?></strong>
                    <small>customers · <?= $stats['vendors'] ?> vendors · <?= $stats['riders'] ?> riders</small>
                </div>
            </div>

            <div class="panel-grid">
                <section class="box">
                    <div class="box-head">
                        <h2>Waiting for a rider</h2>
                        <a href="index.php?tab=orders">All orders →</a>
                    </div>
                    <?php if (!$noRider): ?>
                        <p class="empty">Every packed order has a rider.</p>
                    <?php endif; ?>
                    <?php foreach ($noRider as $order): ?>
                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                            <span>
                                <strong>Order #<?= $order['order_id'] ?></strong>
                                <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= $order['shops'] ?> <?= $order['shops'] == 1 ? 'shop' : 'shops' ?> · <?= date('g:i a', strtotime($order['created_at'])) ?></span>
                            </span>
                            <?= orderStatus($order['status']) ?>
                            <strong><?= money($order['total']) ?></strong>
                        </a>
                    <?php endforeach; ?>

                    <h2 class="second-head">Latest orders</h2>
                    <?php if (!$latest): ?>
                        <p class="empty">No orders yet.</p>
                    <?php endif; ?>
                    <?php foreach ($latest as $order): ?>
                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                            <span>
                                <strong>Order #<?= $order['order_id'] ?></strong>
                                <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= date('j M, g:i a', strtotime($order['created_at'])) ?></span>
                            </span>
                            <?= orderStatus($order['status']) ?>
                            <strong><?= money($order['total']) ?></strong>
                        </a>
                    <?php endforeach; ?>
                </section>

                <section class="box">
                    <h2>Settings</h2>
                    <p class="bill-line"><span>Commission</span> <strong><?= COMMISSION_PERCENT ?>%</strong></p>
                    <p class="bill-line"><span>Delivery fee</span> <strong><?= money(DELIVERY_FEE) ?></strong></p>
                    <p class="bill-line"><span>Free delivery from</span> <strong><?= money(FREE_DELIVERY_FROM) ?></strong></p>
                    <p class="bill-line"><span>Rider earns per delivery</span> <strong><?= money(RIDER_EARNING) ?></strong></p>
                    <p class="bill-line"><span>Low stock warning at</span> <strong><?= LOW_STOCK ?> or fewer · <?= weightLabel(LOW_STOCK_GRAMS) ?> by weight</strong></p>
                    <p class="bill-line"><span>Weights for vegetables and fruits</span> <strong><?= implode(', ', array_map('weightLabel', WEIGHTS)) ?></strong></p>
                    <p class="note">To change these, edit the numbers at the top of helpers.php.</p>
                </section>
            </div>

        <?php elseif ($tab === 'orders'): ?>
            <nav class="tabs">
                <a href="index.php?tab=orders" class="<?= $status === '' ? 'active' : '' ?>">All</a>
                <?php foreach ($statuses as $name): ?>
                    <a href="index.php?tab=orders&status=<?= $name ?>" class="<?= $status === $name ? 'active' : '' ?>"><?= ucfirst(str_replace('_', ' ', $name)) ?></a>
                <?php endforeach; ?>
            </nav>

            <section class="box table-box">
                <?php if (!$orders): ?>
                    <p class="empty">No orders here.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Order</th><th>Customer</th><th>Shops</th><th>Rider</th><th>Total</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>"><strong>#<?= $order['order_id'] ?></strong></a>
                                        <small><?= date('j M, g:i a', strtotime($order['created_at'])) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($order['customer']) ?></td>
                                    <td><?= $order['shops'] ?></td>
                                    <td><?= $order['rider'] ? htmlspecialchars($order['rider']) : '<span class="muted">None yet</span>' ?></td>
                                    <td><?= money($order['total']) ?></td>
                                    <td><?= orderStatus($order['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'users'): ?>
            <form method="get" action="index.php" class="filter-bar">
                <input type="hidden" name="tab" value="users">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, email or phone">
                <select name="role">
                    <option value="">All roles</option>
                    <?php foreach ($roles as $name): ?>
                        <option value="<?= $name ?>" <?= $role === $name ? 'selected' : '' ?>><?= ucfirst($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-green">Search</button>
            </form>

            <section class="box table-box">
                <?php if (!$users): ?>
                    <p class="empty">No users found.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Joined</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $row): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['email']) ?><?= $row['google_id'] ? ' <small>Google</small>' : '' ?></td>
                                    <td><?= htmlspecialchars($row['phone'] ?? '') ?></td>
                                    <td><span class="status status-grey"><?= ucfirst($row['role']) ?></span></td>
                                    <td><?= date('j M Y', strtotime($row['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        <?php else: ?>
            <section class="box table-box">
                <table class="table">
                    <thead>
                        <tr><th>Shop</th><th>Products</th><th>Orders</th><th>Status</th><th>Owner</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shops as $shop): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($shop['name']) ?></strong>
                                    <small><?= htmlspecialchars($shop['address'] ?? '') ?></small>
                                </td>
                                <td><?= $shop['products'] ?></td>
                                <td><?= $shop['orders'] ?></td>
                                <td><?= $shop['is_open'] ? '<span class="status status-green">Open</span>' : '<span class="status status-red">Closed</span>' ?></td>
                                <td>
                                    <form method="post" action="index.php" class="owner-form">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="action" value="owner">
                                        <input type="hidden" name="shop_id" value="<?= $shop['shop_id'] ?>">
                                        <select name="user_id">
                                            <option value="0">No owner</option>
                                            <?php if ($shop['user_id']): ?>
                                                <option value="<?= $shop['user_id'] ?>" selected><?= htmlspecialchars($shop['owner']) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($freeVendors as $vendor): ?>
                                                <option value="<?= $vendor['user_id'] ?>"><?= htmlspecialchars($vendor['name'] . ' (' . $vendor['email'] . ')') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-outline">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <p class="note">A vendor can own one shop. Vendors who sign up can also make their own shop from their dashboard.</p>
        <?php endif; ?>
    </main>

</div>
</body>
</html>
