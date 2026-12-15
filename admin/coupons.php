<?php
// Admin: discount coupons. Customers type the code in their cart (customer/cart.php).
// A coupon is a % off (with an optional top limit) or NPR off, for items worth at least min_order,
// between two dates, for a number of orders in all. Each customer can use a coupon once.
// QuickKart pays the discount, so shops still get their full share. Coupons are turned off, never deleted,
// because old orders point to them.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

$values = ['code' => '', 'kind' => 'percent', 'value' => '', 'min_order' => '0', 'max_discount' => '', 'starts_on' => date('Y-m-d'),
           'ends_on' => date('Y-m-d', strtotime('+30 days')), 'max_uses' => ''];
$errors = [];

// ---------- Add a coupon ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    foreach ($values as $key => $value) {
        $values[$key] = trim($_POST[$key] ?? '');
    }
    $values['code'] = strtoupper($values['code']);
    $dateOk = fn($date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false;

    if (!tokenOk()) {
        $errors[] = 'Please try again.';
    }
    if (!preg_match('/^[A-Z0-9]{3,20}$/', $values['code'])) {
        $errors[] = 'The code must be 3 to 20 letters or numbers, like DASHAIN10.';
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM coupons WHERE code = ?');
        mysqli_stmt_bind_param($stmt, 's', $values['code']);
        mysqli_stmt_execute($stmt);
        if (mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] > 0) {
            $errors[] = 'There is already a coupon called ' . $values['code'] . '.';
        }
    }
    if (!in_array($values['kind'], ['percent', 'amount'])) {
        $errors[] = 'Please choose % off or NPR off.';
    } elseif ($values['kind'] === 'percent' && (!ctype_digit($values['value']) || $values['value'] < 1 || $values['value'] > 90)) {
        $errors[] = 'The % off must be from 1 to 90.';
    } elseif ($values['kind'] === 'amount' && (!ctype_digit($values['value']) || $values['value'] < 1 || $values['value'] > 5000)) {
        $errors[] = 'The NPR off must be from 1 to 5,000.';
    }
    if (!ctype_digit($values['min_order']) || $values['min_order'] > 100000) {
        $errors[] = 'The minimum order must be a number of rupees (0 for none).';
    }
    if ($values['max_discount'] !== '' && (!ctype_digit($values['max_discount']) || $values['max_discount'] < 1)) {
        $errors[] = 'The top limit must be a number of rupees, or empty.';
    }
    if ($values['max_uses'] !== '' && (!ctype_digit($values['max_uses']) || $values['max_uses'] < 1)) {
        $errors[] = 'The number of uses must be 1 or more, or empty for no limit.';
    }
    if (!$dateOk($values['starts_on']) || !$dateOk($values['ends_on']) || $values['ends_on'] < $values['starts_on']) {
        $errors[] = 'Please choose a start date and an end date on or after it.';
    }

    if (!$errors) {
        $value = (int) $values['value'];
        $minOrder = (int) $values['min_order'];
        $maxDiscount = $values['kind'] === 'percent' && $values['max_discount'] !== '' ? (int) $values['max_discount'] : null;
        $maxUses = $values['max_uses'] === '' ? null : (int) $values['max_uses'];

        $stmt = mysqli_prepare($conn, 'INSERT INTO coupons (code, kind, value, min_order, max_discount, starts_on, ends_on, max_uses) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssiiissi', $values['code'], $values['kind'], $value, $minOrder, $maxDiscount, $values['starts_on'], $values['ends_on'], $maxUses);
        mysqli_stmt_execute($stmt);

        $coupon = ['kind' => $values['kind'], 'value' => $value, 'max_discount' => $maxDiscount, 'min_order' => $minOrder];
        auditLog($conn, $user['user_id'], 'coupon added', $values['code'] . ': ' . couponText($coupon));
        flash('Coupon ' . $values['code'] . ' added. Customers can type it in their cart.');
        header('Location: coupons.php');
        exit;
    }
}

// ---------- Turn on / off ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['on', 'off'])) {
    $couponId = (int) ($_POST['coupon_id'] ?? 0);
    $on = $_POST['action'] === 'on' ? 1 : 0;

    if (tokenOk()) {
        $stmt = mysqli_prepare($conn, 'UPDATE coupons SET is_active = ? WHERE coupon_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $on, $couponId);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], $on ? 'coupon turned on' : 'coupon turned off', 'Coupon #' . $couponId);
        flash($on ? 'The coupon works again.' : 'The coupon is turned off. Customers can\'t use it now.');
    } else {
        flash('Please try again.', 'error');
    }

    header('Location: coupons.php');
    exit;
}

$coupons = mysqli_fetch_all(mysqli_query($conn, "SELECT c.*,
                                                        (SELECT COUNT(*) FROM orders o WHERE o.coupon_id = c.coupon_id AND o.status != 'cancelled') AS used,
                                                        (SELECT COALESCE(SUM(o.discount), 0) FROM orders o WHERE o.coupon_id = c.coupon_id AND o.status = 'delivered') AS given
                                                 FROM coupons c ORDER BY c.is_active DESC, c.ends_on DESC"), MYSQLI_ASSOC);
$today = date('Y-m-d');

$page = 'admin/coupons.php';
$title = 'Coupons';
$subtitle = 'Discount codes customers type in their cart. QuickKart pays the discount, not the shops.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <div class="panel-grid">
            <section class="box table-box">
                <?php if (!$coupons): ?>
                    <p class="empty">No coupons yet. Add the first one on the right.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Code</th><th>Discount</th><th>Valid</th><th>Used</th><th>Status</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($coupons as $coupon): ?>
                                <tr>
                                    <td><strong class="coupon-code"><?= htmlspecialchars($coupon['code']) ?></strong></td>
                                    <td><?= htmlspecialchars(couponText($coupon)) ?></td>
                                    <td><?= date('j M', strtotime($coupon['starts_on'])) ?> – <?= date('j M Y', strtotime($coupon['ends_on'])) ?></td>
                                    <td>
                                        <?= $coupon['used'] ?><?= $coupon['max_uses'] !== null ? ' / ' . $coupon['max_uses'] : '' ?>
                                        <small><?= money($coupon['given']) ?> given</small>
                                    </td>
                                    <td>
                                        <?php if (!$coupon['is_active']): ?>
                                            <span class="status status-grey">Off</span>
                                        <?php elseif ($today < $coupon['starts_on']): ?>
                                            <span class="status status-yellow">Starts <?= date('j M', strtotime($coupon['starts_on'])) ?></span>
                                        <?php elseif ($today > $coupon['ends_on']): ?>
                                            <span class="status status-grey">Ended</span>
                                        <?php elseif ($coupon['max_uses'] !== null && $coupon['used'] >= $coupon['max_uses']): ?>
                                            <span class="status status-grey">Used up</span>
                                        <?php else: ?>
                                            <span class="status status-green">Active</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="post" action="coupons.php">
                                            <?= tokenField() ?>
                                            <input type="hidden" name="coupon_id" value="<?= $coupon['coupon_id'] ?>">
                                            <?php if ($coupon['is_active']): ?>
                                                <button type="submit" name="action" value="off" class="link-btn danger-link">Turn off</button>
                                            <?php else: ?>
                                                <button type="submit" name="action" value="on" class="link-btn">Turn on</button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <aside>
                <form method="post" action="coupons.php" class="box form coupon-new">
                    <?= tokenField() ?>
                    <input type="hidden" name="action" value="add">
                    <h2>New coupon</h2>
                    <?php foreach ($errors as $error): ?>
                        <p class="msg error"><?= htmlspecialchars($error) ?></p>
                    <?php endforeach; ?>

                    <label for="code">Code</label>
                    <input type="text" name="code" id="code" value="<?= htmlspecialchars($values['code']) ?>" placeholder="DASHAIN10" maxlength="20" required>

                    <div class="two-fields">
                        <div>
                            <label for="kind">Type</label>
                            <select name="kind" id="kind">
                                <option value="percent" <?= $values['kind'] === 'percent' ? 'selected' : '' ?>>% off</option>
                                <option value="amount" <?= $values['kind'] === 'amount' ? 'selected' : '' ?>>NPR off</option>
                            </select>
                        </div>
                        <div>
                            <label for="value">How much</label>
                            <input type="number" name="value" id="value" value="<?= htmlspecialchars($values['value']) ?>" min="1" max="5000" required>
                        </div>
                    </div>

                    <div class="two-fields">
                        <div>
                            <label for="min_order">Items worth at least (NPR)</label>
                            <input type="number" name="min_order" id="min_order" value="<?= htmlspecialchars($values['min_order']) ?>" min="0">
                        </div>
                        <div>
                            <label for="max_discount">Top limit for % <span class="optional">(NPR)</span></label>
                            <input type="number" name="max_discount" id="max_discount" value="<?= htmlspecialchars($values['max_discount']) ?>" min="1" placeholder="No limit">
                        </div>
                    </div>

                    <div class="two-fields">
                        <div>
                            <label for="starts_on">From</label>
                            <input type="date" name="starts_on" id="starts_on" value="<?= htmlspecialchars($values['starts_on']) ?>" required>
                        </div>
                        <div>
                            <label for="ends_on">Until</label>
                            <input type="date" name="ends_on" id="ends_on" value="<?= htmlspecialchars($values['ends_on']) ?>" required>
                        </div>
                    </div>

                    <label for="max_uses">Orders that can use it <span class="optional">(empty = no limit)</span></label>
                    <input type="number" name="max_uses" id="max_uses" value="<?= htmlspecialchars($values['max_uses']) ?>" min="1" placeholder="No limit">

                    <p class="note">Each customer can use a coupon once. If a shop says no to part of the order, the discount is worked out again.</p>
                    <button type="submit" class="btn btn-green btn-full">Add coupon</button>
                </form>
            </aside>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
