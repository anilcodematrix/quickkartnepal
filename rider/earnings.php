<?php
// Rider earnings: a chart of one week (by day) or one month (by day), the numbers for that time,
// and the weekly cash statements (the cash the rider collected minus what they earned is handed in to QuickKart).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';
require __DIR__ . '/../includes/charts.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];

// ---------- Which week or month ----------
// The "before" arrow stops at the week or month the rider joined
$stmt = mysqli_prepare($conn, 'SELECT created_at FROM users WHERE user_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$joined = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

$view = ($_GET['view'] ?? '') === 'month' ? 'month' : 'week';
$thisWeek = weekStart('today');
$thisMonth = date('Y-m');

if ($view === 'week') {
    $start = $_GET['week'] ?? $thisWeek;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || weekStart($start) !== $start || $start > $thisWeek) {
        $start = $thisWeek;
    }
    $end = date('Y-m-d', strtotime($start . ' +7 days'));
    $title = $start === $thisWeek ? 'This week · ' . weekLabel($start) : weekLabel($start);
    $prevLink = $start > weekStart($joined) ? 'earnings.php?view=week&week=' . date('Y-m-d', strtotime($start . ' -7 days')) : '';
    $nextLink = $start < $thisWeek ? 'earnings.php?view=week&week=' . $end : '';
} else {
    $month = $_GET['month'] ?? $thisMonth;
    if (!preg_match('/^\d{4}-\d{2}$/', $month) || $month > $thisMonth) {
        $month = $thisMonth;
    }
    $start = $month . '-01';
    $end = date('Y-m-d', strtotime($start . ' +1 month'));
    $title = date('F Y', strtotime($start));
    $prevLink = $month > date('Y-m', strtotime($joined)) ? 'earnings.php?view=month&month=' . date('Y-m', strtotime($start . ' -1 month')) : '';
    $nextLink = $month < $thisMonth ? 'earnings.php?view=month&month=' . date('Y-m', strtotime($end)) : '';
}

// ---------- Earnings by day ----------
$stmt = mysqli_prepare($conn, "SELECT DATE(delivered_at) AS day, SUM(rider_earning) AS earned FROM orders
                               WHERE rider_id = ? AND status = 'delivered' AND delivered_at >= ? AND delivered_at < ?
                               GROUP BY DATE(delivered_at)");
mysqli_stmt_bind_param($stmt, 'iss', $riderId, $start, $end);
mysqli_stmt_execute($stmt);
$byDay = array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), 'earned', 'day');

$labels = [];
$values = [];
for ($day = $start; $day < $end; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
    $labels[] = $view === 'week' ? date('D', strtotime($day)) : date('j', strtotime($day));
    $values[] = (int) ($byDay[$day] ?? 0);
}

// ---------- The numbers for that time ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS trips, COALESCE(SUM(o.rider_earning), 0) AS earned, COALESCE(SUM(o.total), 0) AS cash,
                                      COALESCE(SUM(o.trip_km), 0) AS km,
                                      AVG(TIMESTAMPDIFF(MINUTE, o.rider_at, o.delivered_at)) AS minutes,
                                      SUM((SELECT COUNT(*) FROM order_shops os WHERE os.order_id = o.order_id AND os.status != 'rejected') > 1) AS batched
                               FROM orders o
                               WHERE o.rider_id = ? AND o.status = 'delivered' AND o.delivered_at >= ? AND o.delivered_at < ?");
mysqli_stmt_bind_param($stmt, 'iss', $riderId, $start, $end);
mysqli_stmt_execute($stmt);
$totals = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// How many job offers the rider accepted
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS offers, COALESCE(SUM(status = 'accepted'), 0) AS accepted FROM job_offers
                               WHERE user_id = ? AND status != 'waiting' AND offered_at >= ? AND offered_at < ?");
mysqli_stmt_bind_param($stmt, 'iss', $riderId, $start, $end);
mysqli_stmt_execute($stmt);
$offers = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// The rider's stars from customers (all time)
$rating = riderRating($conn, $riderId);

// ---------- Weekly cash statements ----------
$weeks = riderWeeks($conn, $riderId, 8);
$toHandIn = 0;
foreach ($weeks as $row) {
    if (!$row['settled_at']) {
        $toHandIn += $row['cash'] - $row['earnings'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Earnings - Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="rider-body">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <h1 class="rider-title">Earnings</h1>

        <nav class="tabs rider-switch">
            <a href="earnings.php?view=week" class="<?= $view === 'week' ? 'active' : '' ?>">Week</a>
            <a href="earnings.php?view=month" class="<?= $view === 'month' ? 'active' : '' ?>">Month</a>
        </nav>

        <section class="box">
            <div class="period-head">
                <?php if ($prevLink): ?>
                    <a href="<?= $prevLink ?>" class="period-arrow" title="Before">←</a>
                <?php else: ?>
                    <span class="period-arrow off"></span>
                <?php endif; ?>
                <div>
                    <span class="muted"><?= htmlspecialchars($title) ?></span>
                    <strong><?= money($totals['earned']) ?></strong>
                </div>
                <?php if ($nextLink): ?>
                    <a href="<?= $nextLink ?>" class="period-arrow" title="After">→</a>
                <?php else: ?>
                    <span class="period-arrow off"></span>
                <?php endif; ?>
            </div>

            <?php barChart($labels, $values, 'money', 'Earnings by day', 360); ?>

            <div class="rider-stats">
                <div><strong><?= $totals['trips'] ?></strong><span>Deliveries</span></div>
                <div><strong><?= $totals['batched'] ?? 0 ?></strong><span>Batched (2+ shops)</span></div>
                <div><strong><?= $rating[0] === null ? '—' : '★ ' . number_format($rating[0], 1) ?></strong><span>Rating<?= $rating[1] ? ' (' . $rating[1] . ')' : '' ?></span></div>
                <div><strong><?= $totals['minutes'] === null ? '—' : max(1, round($totals['minutes'])) . ' min' ?></strong><span>Average job time</span></div>
                <div><strong><?= $offers['offers'] ? round($offers['accepted'] / $offers['offers'] * 100) . '%' : '—' ?></strong><span>Offers accepted</span></div>
                <div><strong><?= money($totals['cash']) ?></strong><span>Cash collected</span></div>
            </div>
        </section>

        <section class="box">
            <div class="box-head">
                <h2>Weekly cash</h2>
                <?php if ($toHandIn > 0): ?>
                    <strong><?= money($toHandIn) ?> to hand in</strong>
                <?php endif; ?>
            </div>
            <p class="note">
                Customers pay you in cash. You keep what you earned, and hand in the rest to QuickKart once a week (Sunday to Saturday).
                You earn <?= money(RIDER_EARNING) ?> a delivery, and <?= money(RIDER_EXTRA_SHOP) ?> more for each extra shop in the same order.
            </p>

            <?php if (!$weeks): ?>
                <p class="empty">No deliveries yet.</p>
            <?php endif; ?>

            <?php foreach ($weeks as $row): ?>
                <div class="statement">
                    <div>
                        <strong><?= weekLabel($row['week_start']) ?></strong>
                        <span class="muted"><?= $row['deliveries'] ?> <?= $row['deliveries'] == 1 ? 'delivery' : 'deliveries' ?> · earned <?= money($row['earnings']) ?> · cash <?= money($row['cash']) ?></span>
                    </div>
                    <div class="statement-right">
                        <span><?= handInText($row['cash'], $row['earnings']) ?></span>
                        <?php if ($row['settled_at']): ?>
                            <span class="status status-green">Settled <?= date('j M', strtotime($row['settled_at'])) ?></span>
                        <?php elseif ($row['week_start'] === $thisWeek): ?>
                            <span class="status status-grey">This week</span>
                        <?php else: ?>
                            <span class="status status-yellow">Waiting</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    </main>

    <?= riderTabs('earnings.php') ?>
    <script src="<?= asset('js/charts.js') ?>"></script>
</body>
</html>
