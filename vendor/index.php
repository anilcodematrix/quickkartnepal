<?php
// Vendor dashboard: today's numbers, sales this week, new orders to accept,
// and products that need attention (low stock or near their expiry date).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/charts.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

// A new vendor sets up their shop first
if (!$shop) {
    header('Location: shop.php');
    exit;
}

$shopId = $shop['shop_id'];

// Today's numbers. Parts the shop said no to, and cancelled orders, are not counted.
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS orders, COALESCE(SUM(os.subtotal), 0) AS sales
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE os.shop_id = ? AND os.status != 'rejected' AND o.status != 'cancelled'
                               AND DATE(o.created_at) = CURDATE()");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$today = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$averageBasket = $today['orders'] ? round($today['sales'] / $today['orders']) : 0;

// Money QuickKart still has to pay this shop (delivered orders after the commission, weeks not paid yet)
$nextPayout = unpaidAmount($conn, $shopId);

// Sales on each day of this week and last week (Sunday to Saturday), for the chart
$thisWeek = weekStart('today');
$lastWeek = date('Y-m-d', strtotime($thisWeek . ' -7 days'));
$stmt = mysqli_prepare($conn, "SELECT DATE(o.created_at) AS day, SUM(os.subtotal) AS sales
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE os.shop_id = ? AND os.status != 'rejected' AND o.status != 'cancelled'
                               AND o.created_at >= ? AND o.created_at < ? + INTERVAL 14 DAY
                               GROUP BY day");
mysqli_stmt_bind_param($stmt, 'iss', $shopId, $lastWeek, $lastWeek);
mysqli_stmt_execute($stmt);
$salesByDay = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $salesByDay[$row['day']] = (int) $row['sales'];
}

$dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$thisWeekSales = [];
$lastWeekSales = [];
for ($d = 0; $d < 7; $d++) {
    $thisDay = date('Y-m-d', strtotime("$thisWeek +$d days"));
    $lastDay = date('Y-m-d', strtotime("$lastWeek +$d days"));
    // Days of this week that have not come yet stay empty, so the line stops at today
    $thisWeekSales[] = $thisDay > date('Y-m-d') ? null : ($salesByDay[$thisDay] ?? 0);
    $lastWeekSales[] = $salesByDay[$lastDay] ?? 0;
}
$thisWeekTotal = array_sum($thisWeekSales);
// Last week up to the same day, so the two numbers are fair to compare
$lastWeekSoFar = array_sum(array_slice($lastWeekSales, 0, (int) date('w') + 1));

// New orders waiting for this shop to accept
$stmt = mysqli_prepare($conn, "SELECT o.order_id, o.address, o.created_at, os.subtotal, u.name AS customer,
                                      (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = o.order_id AND i.shop_id = os.shop_id) AS items
                               FROM order_shops os
                               JOIN orders o ON o.order_id = os.order_id
                               JOIN users u ON u.user_id = o.user_id
                               WHERE os.shop_id = ? AND os.status = 'new' AND o.status != 'cancelled'
                               ORDER BY o.order_id");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$newOrders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Orders accepted but not packed yet
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE os.shop_id = ? AND os.status = 'accepted' AND o.status != 'cancelled'");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$toPack = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

// Products that are low or out of stock, or near (or past) their expiry date
$stmt = mysqli_prepare($conn, 'SELECT product_id, name, unit, by_weight, stock, reorder_point, expiry_date FROM products
                               WHERE shop_id = ? AND (' . LOW_STOCK_SQL . ' OR ' . NEAR_EXPIRY_SQL . ')
                               ORDER BY ' . OUT_OF_STOCK_SQL . ' DESC, expiry_date IS NULL, expiry_date, name LIMIT 8');
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$lowProducts = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$productCount = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM products WHERE shop_id = ' . (int) $shopId))[0];

$page = 'vendor/index.php';
$roleLabel = 'Vendor · ' . $shop['name'];
$menu = vendorMenu($conn, $shop);
$firstName = explode(' ', $user['name'])[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Load the page again every minute, to show new orders -->
    <meta http-equiv="refresh" content="60">
    <title>Dashboard - QuickKart Nepal</title>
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
                <h1>Namaste, <?= htmlspecialchars($firstName) ?></h1>
                <p><?= htmlspecialchars($shop['name']) ?> · <?= date('l, j M Y') ?></p>
            </div>
            <form method="post" action="shop.php" class="open-toggle">
                <?= tokenField() ?>
                <input type="hidden" name="back" value="index.php">
                <?= shopOpenNow($shop) ? '<span class="status status-green">Open · ' . shopHours($shop) . '</span>' : '<span class="status status-red">' . closedText($shop) . '</span>' ?>
                <button type="submit" name="action" value="toggle" class="btn btn-outline"><?= $shop['is_open'] ? 'Close shop' : 'Open shop' ?></button>
            </form>
        </header>

        <?= showFlash() ?>

        <?php include __DIR__ . '/../includes/shop-status.php'; ?>

        <?php if ($shop['latitude'] === null): ?>
            <p class="msg error">Customers can't see your shop yet, because it is not on the map. <a href="shop.php">Put your shop on the map</a></p>
        <?php endif; ?>

        <?php if ($productCount == 0): ?>
            <p class="msg error">You have no products yet, so customers can't order from you. <a href="products.php">Add your first product</a></p>
        <?php endif; ?>

        <div class="stat-grid">
            <div class="stat">
                <span>Today's sales</span>
                <strong><?= money($today['sales']) ?></strong>
            </div>
            <div class="stat">
                <span>Orders today</span>
                <strong><?= $today['orders'] ?></strong>
            </div>
            <div class="stat">
                <span>Average basket</span>
                <strong><?= money($averageBasket) ?></strong>
            </div>
            <div class="stat">
                <span>Next payout</span>
                <strong><?= money($nextPayout) ?></strong>
                <small>Paid weekly · after <?= COMMISSION_PERCENT ?>% commission · <a href="analytics.php#payouts">Details</a></small>
            </div>
        </div>

        <section class="box chart-box">
            <div class="box-head">
                <h2>Sales this week</h2>
                <a href="analytics.php">Sales &amp; payouts →</a>
            </div>
            <p class="chart-sum">
                <strong><?= money($thisWeekTotal) ?></strong> so far this week
                <span class="muted">· <?= money($lastWeekSoFar) ?> by this day last week</span>
            </p>
            <?php lineChart($dayNames, [
                ['name' => 'This week', 'values' => $thisWeekSales],
                ['name' => 'Last week', 'values' => $lastWeekSales],
            ], 'money', 'Sales this week compared with last week', 1000); ?>
        </section>

        <div class="panel-grid">
            <section class="box">
                <div class="box-head">
                    <h2>New orders</h2>
                    <a href="orders.php">All orders →</a>
                </div>

                <?php if (!$newOrders): ?>
                    <p class="empty">No new orders right now. This page checks again every minute.</p>
                <?php endif; ?>

                <?php foreach ($newOrders as $order): ?>
                    <?php $waited = (int) floor((time() - strtotime($order['created_at'])) / 60); ?>
                    <div class="new-order">
                        <a href="orders.php?id=<?= $order['order_id'] ?>" class="new-order-info">
                            <strong>
                                #<?= $order['order_id'] ?> · <?= htmlspecialchars($order['customer']) ?>
                                <span class="status <?= $waited >= 3 ? 'status-yellow' : 'status-blue' ?>"><?= $waited < 1 ? 'Just now' : 'Waiting ' . $waited . ' min' ?></span>
                            </strong>
                            <span class="muted"><?= $order['items'] ?> <?= $order['items'] == 1 ? 'item' : 'items' ?> · <?= money($order['subtotal']) ?> · Cash on delivery</span>
                            <span class="muted"><?= htmlspecialchars($order['address']) ?> · <?= date('g:i a', strtotime($order['created_at'])) ?></span>
                        </a>
                        <form method="post" action="orders.php" class="order-actions">
                            <?= tokenField() ?>
                            <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                            <input type="hidden" name="back" value="index.php">
                            <button type="submit" name="action" value="reject" class="btn btn-outline danger" onclick="return confirm('Say no to this order? The customer will not get your items.')">Reject</button>
                            <button type="submit" name="action" value="accept" class="btn btn-green">Accept</button>
                        </form>
                    </div>
                <?php endforeach; ?>

                <?php if ($toPack > 0): ?>
                    <p class="note to-pack">
                        <?= $toPack ?> accepted <?= $toPack == 1 ? 'order is' : 'orders are' ?> waiting to be packed.
                        <a href="orders.php?tab=preparing">Pack now →</a>
                    </p>
                <?php endif; ?>
            </section>

            <section class="box">
                <div class="box-head">
                    <h2>Needs attention</h2>
                    <a href="products.php?show=low">All →</a>
                </div>

                <?php if (!$lowProducts): ?>
                    <p class="empty">All products have enough stock, and nothing is near its expiry date.</p>
                <?php endif; ?>

                <?php foreach ($lowProducts as $product): ?>
                    <div class="alert-row">
                        <span>
                            <strong><?= htmlspecialchars($product['name']) ?></strong>
                            <span class="muted"><?= $product['by_weight'] ? 'Sold by weight' : htmlspecialchars($product['unit']) ?></span>
                        </span>
                        <?php if (expiryStatus($product)): ?>
                            <?= expiryLabel($product) ?>
                            <a href="products.php?stock=<?= $product['product_id'] ?>#add-stock" class="btn btn-outline">See batches</a>
                            <a href="products.php?edit=<?= $product['product_id'] ?>#product-form" class="btn btn-outline">Lower price</a>
                        <?php else: ?>
                            <?= inStock($product) ? '<span class="status status-yellow">' . stockText($product) . ' left</span>' : '<span class="status status-red">Out of stock</span>' ?>
                            <a href="forecast.php?product_id=<?= $product['product_id'] ?>" class="btn btn-outline">How much to order</a>
                            <a href="products.php?stock=<?= $product['product_id'] ?>#add-stock" class="btn btn-outline">Add stock</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>
    </main>

</div>
<script src="<?= asset('js/charts.js') ?>"></script>
</body>
</html>
