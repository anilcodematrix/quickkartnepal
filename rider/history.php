<?php
// Rider history: every delivery the rider made, one month at a time, newest first.
// Tap a delivery to see its shops and items.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];

// The months the rider delivered in, for the month list
$stmt = mysqli_prepare($conn, "SELECT DATE_FORMAT(delivered_at, '%Y-%m') AS month, COUNT(*) AS trips FROM orders
                               WHERE rider_id = ? AND status = 'delivered' GROUP BY month ORDER BY month DESC");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$months = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$monthList = array_column($months, 'month');
$month = in_array($_GET['month'] ?? '', $monthList) ? $_GET['month'] : ($monthList[0] ?? date('Y-m'));
$start = $month . '-01';
$end = date('Y-m-d', strtotime($start . ' +1 month'));

$stmt = mysqli_prepare($conn, "SELECT o.order_id, o.address, o.total, o.rider_earning, o.trip_km, o.rider_at, o.delivered_at, u.name AS customer,
                                      GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') AS shops, COUNT(s.shop_id) AS shop_count
                               FROM orders o
                               JOIN users u ON u.user_id = o.user_id
                               LEFT JOIN order_shops os ON os.order_id = o.order_id AND os.status != 'rejected'
                               LEFT JOIN shops s ON s.shop_id = os.shop_id
                               WHERE o.rider_id = ? AND o.status = 'delivered' AND o.delivered_at >= ? AND o.delivered_at < ?
                               GROUP BY o.order_id
                               ORDER BY o.delivered_at DESC");
mysqli_stmt_bind_param($stmt, 'iss', $riderId, $start, $end);
mysqli_stmt_execute($stmt);
$trips = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// The items of these deliveries, by order (for the details under each one)
$items = [];
if ($trips) {
    $ids = implode(',', array_map('intval', array_column($trips, 'order_id')));
    $sql = "SELECT i.order_id, i.name, i.unit, i.quantity FROM order_items i
            JOIN order_shops os ON os.order_id = i.order_id AND os.shop_id = i.shop_id
            WHERE i.order_id IN ($ids) AND os.status != 'rejected' ORDER BY i.name";
    foreach (mysqli_fetch_all(mysqli_query($conn, $sql), MYSQLI_ASSOC) as $item) {
        $items[$item['order_id']][] = $item;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>History - Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="rider-body">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <h1 class="rider-title">History</h1>

        <?php if ($months): ?>
            <form method="get" action="history.php" class="month-pick">
                <label for="month">Month</label>
                <select name="month" id="month" onchange="this.form.submit()">
                    <?php foreach ($months as $row): ?>
                        <option value="<?= $row['month'] ?>" <?= $row['month'] === $month ? 'selected' : '' ?>>
                            <?= date('F Y', strtotime($row['month'] . '-01')) ?> · <?= $row['trips'] ?> <?= $row['trips'] == 1 ? 'delivery' : 'deliveries' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-outline">Show</button></noscript>
            </form>
        <?php endif; ?>

        <section class="box">
            <?php if (!$trips): ?>
                <p class="empty">No deliveries yet. They show here after you deliver your first order.</p>
            <?php else: ?>
                <p class="bill-line history-total">
                    <span><?= count($trips) ?> <?= count($trips) === 1 ? 'delivery' : 'deliveries' ?></span>
                    <strong>Earned <?= money(array_sum(array_column($trips, 'rider_earning'))) ?></strong>
                </p>
            <?php endif; ?>

            <?php foreach ($trips as $trip): ?>
                <details class="trip">
                    <summary>
                        <span>
                            <strong>#<?= $trip['order_id'] ?> · <?= htmlspecialchars($trip['shops'] ?? '') ?></strong>
                            <span class="muted">
                                <?= date('D j M, g:i a', strtotime($trip['delivered_at'])) ?>
                                <?php if ($trip['trip_km'] !== null): ?> · <?= kmText((float) $trip['trip_km']) ?><?php endif; ?>
                            </span>
                        </span>
                        <strong class="trip-earned">+ <?= money($trip['rider_earning']) ?></strong>
                    </summary>
                    <div class="trip-details">
                        <p><span class="muted">Drop</span> <?= htmlspecialchars($trip['customer']) ?>, <?= htmlspecialchars($trip['address']) ?></p>
                        <p><span class="muted">Cash collected</span> <?= money($trip['total']) ?></p>
                        <?php if ($trip['rider_at']): ?>
                            <p><span class="muted">Time</span> <?= max(1, round((strtotime($trip['delivered_at']) - strtotime($trip['rider_at'])) / 60)) ?> min from taking the job to the door</p>
                        <?php endif; ?>
                        <ul>
                            <?php foreach ($items[$trip['order_id']] ?? [] as $item): ?>
                                <li><?= $item['quantity'] ?> × <?= htmlspecialchars($item['name']) ?> <span class="muted">(<?= htmlspecialchars($item['unit']) ?>)</span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </details>
            <?php endforeach; ?>
        </section>
    </main>

    <?= riderTabs('history.php') ?>
</body>
</html>
