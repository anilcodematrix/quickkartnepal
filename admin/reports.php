<?php
// Admin reports for any dates: the money (sales, fees, coupons, commission, rider pay, what QuickKart keeps),
// sales by day, the top shops, products and riders, and a CSV file of every delivered order (for Excel).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/charts.php';

$user = requireRole($conn, 'admin');

// ---------- Which dates ----------
$dateOk = fn($date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false;
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
if (!$dateOk($from) || !$dateOk($to) || $to < $from) {
    $from = date('Y-m-01');
    $to = date('Y-m-d');
}
// At most a year, so the chart and the file stay a sensible size
if (strtotime($to) - strtotime($from) > 366 * 86400) {
    $from = date('Y-m-d', strtotime($to . ' -365 days'));
}
$end = date('Y-m-d', strtotime($to . ' +1 day'));   // delivered before this

$quick = [
    'This month' => [date('Y-m-01'), date('Y-m-d')],
    'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Last 7 days' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
    'This year' => [date('Y-01-01'), date('Y-m-d')],
];

// ---------- CSV file of the delivered orders ----------
if (isset($_GET['csv'])) {
    $stmt = mysqli_prepare($conn, "SELECT o.order_id, o.created_at, o.delivered_at, c.name AS customer,
                                          (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ' + ') FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                           WHERE os.order_id = o.order_id AND os.status != 'rejected') AS shops,
                                          o.subtotal, o.delivery_fee, o.discount, o.total,
                                          (SELECT COALESCE(SUM(os.commission), 0) FROM order_shops os WHERE os.order_id = o.order_id AND os.status = 'ready') AS commission,
                                          r.name AS rider, o.rider_earning
                                   FROM orders o JOIN users c ON c.user_id = o.user_id LEFT JOIN users r ON r.user_id = o.rider_id
                                   WHERE o.status = 'delivered' AND o.delivered_at >= ? AND o.delivered_at < ?
                                   ORDER BY o.delivered_at");
    mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    auditLog($conn, $user['user_id'], 'report downloaded', 'Orders ' . $from . ' to ' . $to . ' (' . count($rows) . ' orders)');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="quickkart-orders-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads Nepali names correctly
    fputcsv($out, ['Order', 'Placed', 'Delivered', 'Customer', 'Shops', 'Items (NPR)', 'Delivery fee', 'Coupon', 'Total paid', 'Commission', 'Rider', 'Rider pay']);
    foreach ($rows as $row) {
        // A cell starting with = + - @ could run as a formula in Excel, so it gets a ' in front
        $row = array_map(fn($cell) => is_string($cell) && preg_match('/^[=+\-@]/', $cell) ? "'" . $cell : $cell, $row);
        fputcsv($out, array_values($row));
    }
    fclose($out);
    exit;
}

// ---------- The money ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS orders, COALESCE(SUM(subtotal), 0) AS sales, COALESCE(SUM(delivery_fee), 0) AS fees,
                                      COALESCE(SUM(discount), 0) AS discounts, COALESCE(SUM(rider_earning), 0) AS rider_pay, COALESCE(SUM(total), 0) AS paid
                               FROM orders WHERE status = 'delivered' AND delivered_at >= ? AND delivered_at < ?");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$money = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(os.commission), 0) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE o.status = 'delivered' AND os.status = 'ready' AND o.delivered_at >= ? AND o.delivered_at < ?");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$commission = (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
$keeps = $commission + $money['fees'] - $money['discounts'] - $money['rider_pay'];

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND created_at >= ? AND created_at < ?");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$cancelled = (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

// ---------- Sales by day ----------
$stmt = mysqli_prepare($conn, "SELECT DATE(delivered_at) AS day, SUM(subtotal) AS sales FROM orders
                               WHERE status = 'delivered' AND delivered_at >= ? AND delivered_at < ? GROUP BY DATE(delivered_at)");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$byDay = array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), 'sales', 'day');
$labels = [];
$values = [];
for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
    $labels[] = date('j M', strtotime($day));
    $values[] = (int) ($byDay[$day] ?? 0);
}

// ---------- Top shops, products and riders ----------
$stmt = mysqli_prepare($conn, "SELECT s.name, COUNT(*) AS orders, SUM(os.subtotal) AS sales, SUM(os.commission) AS commission
                               FROM order_shops os JOIN orders o ON o.order_id = os.order_id JOIN shops s ON s.shop_id = os.shop_id
                               WHERE o.status = 'delivered' AND os.status = 'ready' AND o.delivered_at >= ? AND o.delivered_at < ?
                               GROUP BY os.shop_id, s.name ORDER BY sales DESC LIMIT 10");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$topShops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$stmt = mysqli_prepare($conn, "SELECT i.name, s.name AS shop, SUM(i.quantity) AS quantity, SUM(i.price * i.quantity) AS sales
                               FROM order_items i JOIN orders o ON o.order_id = i.order_id JOIN shops s ON s.shop_id = i.shop_id
                               JOIN order_shops os ON os.order_id = i.order_id AND os.shop_id = i.shop_id AND os.status = 'ready'
                               WHERE o.status = 'delivered' AND o.delivered_at >= ? AND o.delivered_at < ?
                               GROUP BY i.name, s.name ORDER BY sales DESC LIMIT 10");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$topProducts = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$stmt = mysqli_prepare($conn, "SELECT r.name, COUNT(*) AS deliveries, SUM(o.rider_earning) AS earned,
                                      AVG(TIMESTAMPDIFF(MINUTE, o.rider_at, o.delivered_at)) AS minutes
                               FROM orders o JOIN users r ON r.user_id = o.rider_id
                               WHERE o.status = 'delivered' AND o.delivered_at >= ? AND o.delivered_at < ?
                               GROUP BY o.rider_id, r.name ORDER BY deliveries DESC LIMIT 10");
mysqli_stmt_bind_param($stmt, 'ss', $from, $end);
mysqli_stmt_execute($stmt);
$topRiders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$page = 'admin/reports.php';
$title = 'Reports';
$subtitle = date('j M Y', strtotime($from)) . ' to ' . date('j M Y', strtotime($to)) . ' · delivered orders';
$hasChart = true;
include __DIR__ . '/../includes/admin-top.php';
?>
        <form method="get" action="reports.php" class="filter-bar report-dates">
            <label for="from">From</label>
            <input type="date" name="from" id="from" value="<?= $from ?>">
            <label for="to">to</label>
            <input type="date" name="to" id="to" value="<?= $to ?>">
            <button type="submit" class="btn btn-green">Show</button>
            <?php foreach ($quick as $label => [$qFrom, $qTo]): ?>
                <a href="reports.php?from=<?= $qFrom ?>&amp;to=<?= $qTo ?>" class="btn btn-outline <?= $qFrom === $from && $qTo === $to ? 'active' : '' ?>"><?= $label ?></a>
            <?php endforeach; ?>
            <a href="reports.php?from=<?= $from ?>&amp;to=<?= $to ?>&amp;csv=1" class="btn btn-outline">Download CSV</a>
        </form>

        <div class="stat-grid five">
            <div class="stat">
                <span>Sales (items)</span>
                <strong><?= money($money['sales']) ?></strong>
                <small><?= $money['orders'] ?> orders · <?= $cancelled ?> cancelled</small>
            </div>
            <div class="stat">
                <span>Commission</span>
                <strong><?= money($commission) ?></strong>
                <small>From the shops</small>
            </div>
            <div class="stat">
                <span>Delivery fees</span>
                <strong><?= money($money['fees']) ?></strong>
                <small>Coupons − <?= money($money['discounts']) ?></small>
            </div>
            <div class="stat">
                <span>Rider pay</span>
                <strong><?= money($money['rider_pay']) ?></strong>
                <small>Customers paid <?= money($money['paid']) ?></small>
            </div>
            <div class="stat">
                <span>QuickKart keeps</span>
                <strong><?= money($keeps) ?></strong>
                <small>Commission + fees − coupons − riders</small>
            </div>
        </div>

        <section class="box">
            <h2>Sales by day</h2>
            <?php if ($money['orders'] == 0): ?>
                <p class="empty">No delivered orders between these dates.</p>
            <?php else: ?>
                <?php barChart($labels, $values, 'money', 'Sales by day'); ?>
            <?php endif; ?>
        </section>

        <div class="report-grid">
            <section class="box table-box">
                <h2>Top shops</h2>
                <?php if (!$topShops): ?>
                    <p class="empty">No sales yet.</p>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Shop</th><th>Orders</th><th>Sales</th><th>Commission</th></tr></thead>
                        <tbody>
                            <?php foreach ($topShops as $row): ?>
                                <tr><td><strong><?= htmlspecialchars($row['name']) ?></strong></td><td><?= $row['orders'] ?></td><td><?= money($row['sales']) ?></td><td><?= money($row['commission']) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="box table-box">
                <h2>Top products</h2>
                <?php if (!$topProducts): ?>
                    <p class="empty">No sales yet.</p>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Product</th><th>Sold</th><th>Sales</th></tr></thead>
                        <tbody>
                            <?php foreach ($topProducts as $row): ?>
                                <tr><td><strong><?= htmlspecialchars($row['name']) ?></strong><small><?= htmlspecialchars($row['shop']) ?></small></td><td><?= $row['quantity'] ?></td><td><?= money($row['sales']) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="box table-box">
                <h2>Top riders</h2>
                <?php if (!$topRiders): ?>
                    <p class="empty">No deliveries yet.</p>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Rider</th><th>Deliveries</th><th>Earned</th><th>Average job</th></tr></thead>
                        <tbody>
                            <?php foreach ($topRiders as $row): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                    <td><?= $row['deliveries'] ?></td>
                                    <td><?= money($row['earned']) ?></td>
                                    <td><?= $row['minutes'] === null ? '—' : max(1, round($row['minutes'])) . ' min' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
