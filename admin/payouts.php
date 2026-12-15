<?php
// Admin: weekly payments to shops. Every week (Sunday to Saturday) QuickKart pays each shop for its delivered orders,
// minus the commission. Only finished weeks can be paid, so no new order can still come into a paid week.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');
$thisWeek = weekStart('today');

// ---------- Mark a shop's week as paid ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'paid') {
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    $weekStart = $_POST['week_start'] ?? '';

    // Work out the amount again here, so the page can't send a wrong number
    $row = null;
    foreach (unpaidShopWeeks($conn) as $week) {
        if ($week['shop_id'] === $shopId && $week['week_start'] === $weekStart) {
            $row = $week;
        }
    }

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$row || $row['net'] <= 0) {
        flash('There is nothing to pay for that week. It may be paid already.', 'error');
    } else {
        $amount = (int) $row['net'];
        $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO payouts (shop_id, week_start, amount) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isi', $shopId, $weekStart, $amount);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'shop paid', $row['shop'] . ', ' . weekLabel($weekStart) . ': ' . money($amount));
        flash('Marked as paid: ' . money($amount) . ' to ' . $row['shop'] . ' for ' . weekLabel($weekStart) . '.');
    }

    header('Location: payouts.php');
    exit;
}

$unpaidWeeks = unpaidShopWeeks($conn);
$toPay = array_sum(array_column($unpaidWeeks, 'net'));
$paid = mysqli_fetch_all(mysqli_query($conn, 'SELECT p.*, s.name AS shop FROM payouts p JOIN shops s ON s.shop_id = p.shop_id
                                              ORDER BY p.paid_at DESC LIMIT 20'), MYSQLI_ASSOC);

$page = 'admin/payouts.php';
$title = 'Payouts';
$subtitle = 'Weekly payments to shops for their delivered orders.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <section class="box table-box">
            <div class="box-head">
                <h2>Waiting for payment</h2>
                <?php if ($unpaidWeeks): ?>
                    <strong><?= money($toPay) ?> in all</strong>
                <?php endif; ?>
            </div>
            <p class="note payout-note">
                Riders collect cash from customers. Each finished week (Sunday to Saturday), pay every shop its delivered orders
                minus the <?= COMMISSION_PERCENT ?>% commission, then press "Mark as paid". The current week (<?= weekLabel($thisWeek) ?>) can be paid after Saturday.
                Riders' cash is settled on <a href="riders.php">Riders</a>.
            </p>
            <?php if (!$unpaidWeeks): ?>
                <p class="empty">Nothing to pay. Every finished week is paid.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Shop</th><th>Week</th><th>Orders</th><th>Sales</th><th>Commission</th><th>Pay the shop</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unpaidWeeks as $row): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($row['shop']) ?></strong>
                                    <small><?= $row['owner'] ? htmlspecialchars($row['owner']) : 'No owner' ?></small>
                                </td>
                                <td><?= weekLabel($row['week_start']) ?></td>
                                <td><?= $row['orders'] ?></td>
                                <td><?= money($row['gross']) ?></td>
                                <td>− <?= money($row['commission']) ?></td>
                                <td><strong><?= money($row['net']) ?></strong></td>
                                <td>
                                    <form method="post" action="payouts.php">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="shop_id" value="<?= $row['shop_id'] ?>">
                                        <input type="hidden" name="week_start" value="<?= $row['week_start'] ?>">
                                        <button type="submit" name="action" value="paid" class="btn btn-green"
                                                onclick="return confirm('Mark <?= money($row['net']) ?> to <?= htmlspecialchars(addslashes($row['shop'])) ?> as paid?')">Mark as paid</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="box table-box" id="paid">
            <h2>Paid recently</h2>
            <?php if (!$paid): ?>
                <p class="empty">No payouts yet.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Shop</th><th>Week</th><th>Amount</th><th>Paid on</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paid as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['shop']) ?></strong></td>
                                <td><?= weekLabel($row['week_start']) ?></td>
                                <td><?= money($row['amount']) ?></td>
                                <td><span class="status status-green">Paid <?= date('j M Y', strtotime($row['paid_at'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
