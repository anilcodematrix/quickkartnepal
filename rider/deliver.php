<?php
// Confirm the delivery: the rider is at the customer's door, takes the cash and types the
// 4 digit code the customer sees on their order page. After 5 wrong codes the rider waits 10 minutes
// (counted on the order, so logging in again does not help someone who is guessing).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';
require_once __DIR__ . '/../includes/avatar.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];
$job = activeJob($conn, $riderId);

// Only for an order the rider has collected
if (!$job || $job['status'] !== 'picked_up') {
    header('Location: index.php');
    exit;
}

$orderId = $job['order_id'];

// Wrong codes are counted on the order. They count while the last wrong one was less than 10 minutes ago.
$recent = $job['code_tried_at'] !== null && strtotime($job['code_tried_at']) > time() - 600;
$tries = $recent ? $job['code_tries'] : 0;
$locked = $tries >= CODE_TRIES;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif ($locked) {
        $error = 'Too many wrong codes. Wait 10 minutes, or call the customer to check the code.';
    } elseif (!hash_equals($job['delivery_code'], $code)) {
        $tries++;
        $stmt = mysqli_prepare($conn, 'UPDATE orders SET code_tries = ?, code_tried_at = NOW() WHERE order_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $tries, $orderId);
        mysqli_stmt_execute($stmt);

        $locked = $tries >= CODE_TRIES;
        $left = CODE_TRIES - $tries;
        $error = $locked
            ? 'Too many wrong codes. Wait 10 minutes, or call the customer to check the code.'
            : 'That code is wrong. Ask the customer for the code of order #' . $orderId . ' (each order has its own code). ' . $left . ($left === 1 ? ' try' : ' tries') . ' left.';
    } else {
        // Delivered. The rider's live location is not needed any more, so it is wiped from the order.
        $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'delivered', delivered_at = NOW(), rider_latitude = NULL, rider_longitude = NULL, rider_seen_at = NULL
                                       WHERE order_id = ? AND rider_id = ? AND status = 'picked_up'");
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $riderId);
        mysqli_stmt_execute($stmt);
        notifyCustomer($conn, $orderId, 'Order #' . $orderId . ' was delivered. How was it? Tap to rate it.', '#review');

        // The rider is at the customer's spot now: the next job is offered from here (only while they are online)
        if ($job['latitude'] !== null) {
            $stmt = mysqli_prepare($conn, 'UPDATE riders SET latitude = ?, longitude = ? WHERE user_id = ? AND is_online = 1');
            mysqli_stmt_bind_param($stmt, 'ddi', $job['latitude'], $job['longitude'], $riderId);
            mysqli_stmt_execute($stmt);
        }

        flash('Delivered! You earned ' . money($job['rider_earning']) . '. Keep ' . money($job['total']) . ' cash safe for the weekly settlement.');
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirm delivery - Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="rider-body">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <a href="index.php" class="back-link">← Back to the job</a>
        <h1 class="rider-title">Confirm delivery</h1>

        <section class="box customer-card">
            <?php showAvatar($job['customer'], $job['customer_photo']); ?>
            <div>
                <strong><?= htmlspecialchars($job['customer']) ?></strong>
                <span class="muted"><?= htmlspecialchars($job['address']) ?></span>
                <?php if ($job['note']): ?>
                    <span class="muted">Note: <?= htmlspecialchars($job['note']) ?></span>
                <?php endif; ?>
            </div>
            <a href="tel:<?= htmlspecialchars($job['phone']) ?>" class="btn btn-outline">Call</a>
        </section>

        <section class="box">
            <p class="collect">Collect in cash <strong><?= money($job['total']) ?></strong></p>

            <form method="post" action="deliver.php" class="code-form">
                <?= tokenField() ?>
                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>
                <label for="code" class="code-label">Code for order #<?= $orderId ?></label>
                <input type="text" name="code" id="code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="••••"
                       autocomplete="off" required autofocus <?= $locked ? 'disabled' : '' ?>>

                <?php if (!$locked): ?>
                    <!-- js/code-pad.js shows these 4 boxes and the number pad instead of the box above -->
                    <div class="code-boxes" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                    <div class="keypad" hidden>
                        <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', 'clear', '0', 'back'] as $key): ?>
                            <button type="button" data-key="<?= $key ?>" class="<?= ctype_digit($key) ? '' : 'key-small' ?>">
                                <?= $key === 'back' ? '⌫' : ($key === 'clear' ? 'Clear' : $key) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <p class="note">The customer finds it on their order #<?= $orderId ?> page. If they have more than one order, make sure they read the code of order #<?= $orderId ?>. Only hand over the bags after the code is right.</p>
                <button type="submit" class="btn btn-green btn-full" <?= $locked ? 'disabled' : '' ?>>Mark as delivered</button>
            </form>
        </section>
    </main>

    <?= riderTabs('index.php') ?>
    <script src="<?= asset('js/code-pad.js') ?>"></script>
</body>
</html>
