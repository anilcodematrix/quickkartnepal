<?php
// Sales & payouts: this month's numbers, sales by month, busy hours, top products,
// and the weekly payout statement (what QuickKart pays the shop each week).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/charts.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

if (!$shop) {
    header('Location: shop.php');
    exit;
}

$shopId = $shop['shop_id'];
$payouts = shopPayouts($conn, $shopId, 12);
$thisWeek = weekStart('today');

// ---------- Download the payout statement as a CSV file (opens in Excel) ----------
if (($_GET['download'] ?? '') === 'payouts') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="quickkart-payouts-' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Week', 'Orders', 'Sales (NPR)', 'Commission (NPR)', 'You receive (NPR)', 'Status']);
    foreach ($payouts as $week) {
        $status = $week['paid_at'] ? 'Paid ' . date('j M Y', strtotime($week['paid_at'])) : ($week['week_start'] === $thisWeek ? 'This week' : 'Waiting for payment');
        fputcsv($out, [weekLabel($week['week_start']) . ' ' . date('Y', strtotime($week['week_start'])), $week['orders'], $week['gross'], $week['commission'], $week['net'], $status]);
    }
    fclose($out);
    exit;
}

// Orders that count: not rejected by this shop, and not cancelled
$counted = "os.shop_id = ? AND os.status != 'rejected' AND o.status != 'cancelled'";

// ---------- This month ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS orders, COALESCE(SUM(os.subtotal), 0) AS sales,
                                      AVG(TIMESTAMPDIFF(SECOND, o.created_at, os.accepted_at)) / 60 AS accept_minutes
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE $counted AND o.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$month = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$averageBasket = $month['orders'] ? round($month['sales'] / $month['orders']) : 0;

// ---------- Sales in each of the last 6 months ----------
$stmt = mysqli_prepare($conn, "SELECT DATE_FORMAT(o.created_at, '%Y-%m') AS month, SUM(os.subtotal) AS sales
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE $counted AND o.created_at >= DATE_FORMAT(CURDATE() - INTERVAL 5 MONTH, '%Y-%m-01')
                               GROUP BY month");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$salesByMonth = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $salesByMonth[$row['month']] = (int) $row['sales'];
}
$monthLabels = [];
$monthSales = [];
for ($m = 5; $m >= 0; $m--) {
    $first = strtotime(date('Y-m-01') . " -$m months");
    $monthLabels[] = date('M', $first);
    $monthSales[] = $salesByMonth[date('Y-m', $first)] ?? 0;
}

// ---------- Busy hours (last 90 days): how many orders came on each day and hour ----------
$stmt = mysqli_prepare($conn, "SELECT DAYOFWEEK(o.created_at) - 1 AS day, HOUR(o.created_at) AS hour, COUNT(*) AS orders
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE $counted AND o.created_at >= CURDATE() - INTERVAL 90 DAY
                               GROUP BY day, hour");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$busy = array_fill(0, 7, array_fill(0, 24, 0));
$busyTotal = 0;
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $busy[$row['day']][$row['hour']] = (int) $row['orders'];
    $busyTotal += $row['orders'];
}

// ---------- Top products (last 30 days) ----------
$stmt = mysqli_prepare($conn, "SELECT i.product_id, i.name, MAX(i.grams IS NOT NULL) AS by_weight,
                                      SUM(i.quantity * COALESCE(i.grams, 1)) AS amount, SUM(i.quantity * i.price) AS sales
                               FROM order_items i
                               JOIN order_shops os ON os.order_id = i.order_id AND os.shop_id = i.shop_id
                               JOIN orders o ON o.order_id = i.order_id
                               WHERE $counted AND o.created_at >= CURDATE() - INTERVAL 30 DAY
                               GROUP BY i.product_id, i.name
                               ORDER BY sales DESC
                               LIMIT 5");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$topProducts = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
$topSales = $topProducts ? max(array_column($topProducts, 'sales')) : 0;

$page = 'vendor/analytics.php';
$roleLabel = 'Vendor · ' . $shop['name'];
$menu = vendorMenu($conn, $shop);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sales &amp; payouts - QuickKart Nepal</title>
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
                <h1>Sales &amp; payouts</h1>
                <p><?= htmlspecialchars($shop['name']) ?> · <?= date('F Y') ?></p>
            </div>
        </header>

        <div class="stat-grid five">
            <div class="stat">
                <span>Sales this month</span>
                <strong><?= money($month['sales']) ?></strong>
            </div>
            <div class="stat">
                <span>Orders this month</span>
                <strong><?= $month['orders'] ?></strong>
            </div>
            <div class="stat">
                <span>Average basket</span>
                <strong><?= money($averageBasket) ?></strong>
            </div>
            <?php $shopStars = shopRating($conn, $shop['shop_id']); ?>
            <div class="stat">
                <span>Shop rating</span>
                <strong><?= $shopStars[0] === null ? '—' : '★ ' . number_format($shopStars[0], 1) ?></strong>
                <small><?= $shopStars[1] ? 'From ' . $shopStars[1] . ($shopStars[1] == 1 ? ' review' : ' reviews') : 'No reviews yet' ?></small>
            </div>
            <div class="stat">
                <span>Average accept time</span>
                <strong><?= $month['accept_minutes'] === null ? '—' : max(1, round($month['accept_minutes'])) . ' min' ?></strong>
                <small>From the order to your "Accept"</small>
            </div>
        </div>

        <div class="panel-grid">
            <section class="box">
                <div class="box-head">
                    <h2>Sales by month</h2>
                </div>
                <?php barChart($monthLabels, $monthSales, 'money', 'Sales in each of the last 6 months'); ?>
            </section>

            <section class="box">
                <div class="box-head">
                    <h2>Top products</h2>
                    <span class="muted">Last 30 days</span>
                </div>
                <?php if (!$topProducts): ?>
                    <p class="empty">No sales in the last 30 days yet.</p>
                <?php endif; ?>
                <?php foreach ($topProducts as $n => $product): ?>
                    <div class="top-product" data-tip="<?= htmlspecialchars($product['name']) ?>: <?= money($product['sales']) ?>">
                        <span class="top-rank"><?= $n + 1 ?></span>
                        <span class="top-name">
                            <strong><?= htmlspecialchars($product['name']) ?></strong>
                            <span class="muted"><?= $product['by_weight'] ? weightLabel($product['amount']) . ' sold' : $product['amount'] . ' sold' ?></span>
                            <span class="top-bar"><span style="width: <?= $topSales ? round($product['sales'] / $topSales * 100) : 0 ?>%"></span></span>
                        </span>
                        <strong><?= money($product['sales']) ?></strong>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>

        <section class="box busy-box">
            <div class="box-head">
                <h2>Busy hours</h2>
                <span class="muted">Orders in the last 90 days, 7 am to 10 pm</span>
            </div>
            <?php if ($busyTotal === 0): ?>
                <p class="empty">No orders yet. When orders come in, this shows the days and hours you are busiest, so you know when to have stock and help ready.</p>
            <?php else: ?>
                <?php hoursHeatmap($busy, 7, 22); ?>
            <?php endif; ?>
        </section>

        <section class="box table-box" id="payouts">
            <div class="box-head">
                <h2>Weekly payouts</h2>
                <?php if ($payouts): ?>
                    <a href="analytics.php?download=payouts">Download (Excel / CSV)</a>
                <?php endif; ?>
            </div>
            <p class="note payout-note">
                Every week QuickKart pays you for your delivered orders, minus the <?= COMMISSION_PERCENT ?>% commission.
                A week runs from Sunday to Saturday. Orders are cash on delivery, so the rider collects the money and QuickKart pays you.
            </p>
            <?php if (!$payouts): ?>
                <p class="empty">No delivered orders yet.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Week</th><th>Orders</th><th>Sales</th><th>Commission</th><th>You receive</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payouts as $week): ?>
                            <tr>
                                <td><strong><?= weekLabel($week['week_start']) ?></strong></td>
                                <td><?= $week['orders'] ?></td>
                                <td><?= money($week['gross']) ?></td>
                                <td>− <?= money($week['commission']) ?></td>
                                <td><strong><?= money($week['net']) ?></strong></td>
                                <td>
                                    <?php if ($week['paid_at']): ?>
                                        <span class="status status-green">Paid <?= date('j M', strtotime($week['paid_at'])) ?></span>
                                    <?php elseif ($week['week_start'] === $thisWeek): ?>
                                        <span class="status status-blue">This week</span>
                                    <?php else: ?>
                                        <span class="status status-yellow">Waiting for payment</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>

</div>
<script src="<?= asset('js/charts.js') ?>"></script>
</body>
</html>
