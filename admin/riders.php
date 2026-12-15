<?php
// Admin: every rider (approved, waiting, stopped), who is online or on a delivery, their rating,
// and the weekly cash: riders keep their earnings from the cash they collect and hand in the rest once a week.
// New riders are approved on admin/approvals.php.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');
sendOffers($conn);

// ---------- Settle a rider's week ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'settle') {
    $riderId = (int) ($_POST['user_id'] ?? 0);
    $weekStart = $_POST['week_start'] ?? '';
    $validWeek = preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) && weekStart($weekStart) === $weekStart;

    // Work out the numbers again here, so the page can't send wrong ones
    $week = $validWeek ? (unsettledRiderWeeks($conn, $riderId, $weekStart)[0] ?? null) : null;

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$week) {
        flash('There is nothing to settle for that week. It may be settled already.', 'error');
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO rider_payouts (user_id, week_start, deliveries, earnings, cash) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isiii', $riderId, $weekStart, $week['deliveries'], $week['earnings'], $week['cash']);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'rider week settled', $week['name'] . ', ' . weekLabel($weekStart) . ': ' . handInText($week['cash'], $week['earnings']));
        flash('Settled ' . weekLabel($weekStart) . ': ' . handInText($week['cash'], $week['earnings']) . '.');
    }

    header('Location: riders.php');
    exit;
}

// Every rider has a row in riders (accounts from before get one here, not approved)
mysqli_query($conn, "INSERT IGNORE INTO riders (user_id) SELECT user_id FROM users WHERE role = 'rider'");

$thisWeek = weekStart('today');
$stmt = mysqli_prepare($conn, "SELECT u.user_id, u.name, u.email, u.phone, u.photo, u.blocked_at, r.*,
                                      (SELECT o.order_id FROM orders o WHERE o.rider_id = u.user_id AND o." . ACTIVE_JOB_SQL . " LIMIT 1) AS job_id,
                                      (SELECT COUNT(*) FROM orders o WHERE o.rider_id = u.user_id AND o.status = 'delivered'
                                         AND " . weekStartSql('o.delivered_at') . " = ?) AS week_trips,
                                      (SELECT AVG(rv.rider_stars) FROM reviews rv JOIN orders o ON o.order_id = rv.order_id WHERE o.rider_id = u.user_id AND rv.hidden_at IS NULL) AS stars,
                                      (SELECT COUNT(*) FROM reviews rv JOIN orders o ON o.order_id = rv.order_id WHERE o.rider_id = u.user_id AND rv.hidden_at IS NULL) AS reviews
                               FROM users u JOIN riders r ON r.user_id = u.user_id
                               WHERE u.role = 'rider'
                               ORDER BY r.status = 'approved' DESC, r.is_online DESC, u.name");
mysqli_stmt_bind_param($stmt, 's', $thisWeek);
mysqli_stmt_execute($stmt);
$riders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
$waiting = count(array_filter($riders, fn($r) => $r['status'] === 'waiting'));

$unsettled = unsettledRiderWeeks($conn);
$settled = mysqli_fetch_all(mysqli_query($conn, 'SELECT rp.*, u.name FROM rider_payouts rp JOIN users u ON u.user_id = rp.user_id
                                                 ORDER BY rp.settled_at DESC LIMIT 20'), MYSQLI_ASSOC);

// Online riders who have a saved spot, on a map
$mapPoints = [];
foreach ($riders as $row) {
    if ($row['is_online'] && $row['latitude'] !== null) {
        $mapPoints[] = mapPoint($row['latitude'], $row['longitude'], 'R', $row['name'] . ($row['job_id'] ? ' · on order #' . $row['job_id'] : ' · free'));
    }
}

$page = 'admin/riders.php';
$title = 'Riders';
$subtitle = 'Who is online, ratings, and the cash riders collect.';
$hasMap = (bool) $mapPoints;
include __DIR__ . '/../includes/admin-top.php';
?>
        <?php if ($waiting): ?>
            <a href="approvals.php?tab=riders" class="box need-banner"><?= $waiting ?> <?= $waiting == 1 ? 'rider waits' : 'riders wait' ?> for approval <span>Check now →</span></a>
        <?php endif; ?>

        <?php if ($mapPoints): ?>
            <section class="box">
                <div class="box-head">
                    <h2>Online riders</h2>
                    <span class="muted">Where they went online or last delivered</span>
                </div>
                <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
            </section>
        <?php endif; ?>

        <section class="box table-box">
            <h2>All riders</h2>
            <?php if (!$riders): ?>
                <p class="empty">No riders yet. People can sign up as a rider on the sign up page.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Rider</th><th>Vehicle</th><th>Status</th><th>Now</th><th>This week</th><th>Rating</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riders as $row): ?>
                            <tr>
                                <td>
                                    <div class="who-cell">
                                        <?php showAvatar($row['name'], $row['photo']); ?>
                                        <span>
                                            <strong><?= htmlspecialchars($row['name']) ?></strong>
                                            <small><?= htmlspecialchars($row['phone'] ?? 'No mobile number') ?></small>
                                        </span>
                                    </div>
                                </td>
                                <td><?= $row['vehicle_number'] || $row['status'] !== 'new' ? htmlspecialchars(vehicleText($row)) : '<span class="muted">—</span>' ?></td>
                                <td>
                                    <?php if ($row['blocked_at']): ?>
                                        <span class="status status-red">Blocked</span>
                                    <?php elseif ($row['status'] === 'approved'): ?>
                                        <span class="status status-green">Approved</span>
                                    <?php elseif ($row['status'] === 'waiting'): ?>
                                        <a href="approvals.php?tab=riders&amp;type=rider&amp;id=<?= $row['user_id'] ?>" class="status status-yellow">Check documents</a>
                                    <?php elseif ($row['status'] === 'rejected'): ?>
                                        <span class="status status-red" title="<?= htmlspecialchars($row['admin_note'] ?? '') ?>">Not approved</span>
                                    <?php else: ?>
                                        <span class="status status-grey">No documents yet</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['job_id']): ?>
                                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $row['job_id'] ?>">On order #<?= $row['job_id'] ?></a>
                                    <?php elseif ($row['is_online']): ?>
                                        <span class="online-dot">Online</span>
                                    <?php else: ?>
                                        <span class="muted">Offline</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['week_trips'] ?> <?= $row['week_trips'] == 1 ? 'delivery' : 'deliveries' ?></td>
                                <td><?= ratingText([$row['stars'] === null ? null : round($row['stars'], 1), $row['reviews']]) ?></td>
                                <td>
                                    <?php if ($row['status'] === 'approved'): ?>
                                        <details class="stop-rider">
                                            <summary>Stop</summary>
                                            <form method="post" action="approvals.php">
                                                <?= tokenField() ?>
                                                <input type="hidden" name="id" value="<?= $row['user_id'] ?>">
                                                <input type="hidden" name="back" value="riders.php">
                                                <input type="text" name="note" maxlength="255" placeholder="Why?" required>
                                                <button type="submit" name="action" value="reject_rider" class="btn btn-outline danger">Stop rider</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="box table-box">
            <h2>Weekly cash to settle</h2>
            <p class="note payout-note">
                Riders collect cash from customers and keep what they earned. Each finished week (Sunday to Saturday), take the rest from the rider
                (or pay them if they earned more than they collected), then press "Settled". The current week (<?= weekLabel($thisWeek) ?>) can be settled after Saturday.
            </p>
            <?php if (!$unsettled): ?>
                <p class="empty">Nothing to settle. Every finished week is settled.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Rider</th><th>Week</th><th>Deliveries</th><th>Cash collected</th><th>Rider earned</th><th>To settle</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unsettled as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                <td><?= weekLabel($row['week_start']) ?></td>
                                <td><?= $row['deliveries'] ?></td>
                                <td><?= money($row['cash']) ?></td>
                                <td>− <?= money($row['earnings']) ?></td>
                                <td>
                                    <strong><?= handInText($row['cash'], $row['earnings']) ?></strong>
                                    <?php if ($row['earnings'] > $row['cash']): ?>
                                        <small>Send to <?= htmlspecialchars(payoutText($row)) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="post" action="riders.php">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                                        <input type="hidden" name="week_start" value="<?= $row['week_start'] ?>">
                                        <button type="submit" name="action" value="settle" class="btn btn-green"
                                                onclick="return confirm('Mark <?= htmlspecialchars(addslashes($row['name'])) ?>\'s week <?= weekLabel($row['week_start']) ?> as settled?')">Settled</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="box table-box">
            <h2>Settled recently</h2>
            <?php if (!$settled): ?>
                <p class="empty">No weeks settled yet.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Rider</th><th>Week</th><th>Deliveries</th><th>Settled</th><th>On</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($settled as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                <td><?= weekLabel($row['week_start']) ?></td>
                                <td><?= $row['deliveries'] ?></td>
                                <td><?= handInText($row['cash'], $row['earnings']) ?></td>
                                <td><span class="status status-green"><?= date('j M Y', strtotime($row['settled_at'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
