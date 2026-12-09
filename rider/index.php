<?php
// Rider page, made for a phone screen.
// The rider takes one job at a time: collect from each shop, then bring it to the customer.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];

// The job the rider is doing now (if any)
function currentJob($conn, $riderId)
{
    $stmt = mysqli_prepare($conn, "SELECT o.*, u.name AS customer FROM orders o JOIN users u ON u.user_id = o.user_id
                                   WHERE o.rider_id = ? AND o.status IN ('placed', 'preparing', 'ready', 'picked_up')
                                   ORDER BY o.order_id LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$job = currentJob($conn, $riderId);

// ---------- Buttons ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if (!tokenOk()) {
        flash('Please try again.', 'error');

    // Take a job. Only works if no other rider took it first.
    } elseif ($action === 'take') {
        if ($job) {
            flash('Finish your current delivery first.', 'error');
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE orders SET rider_id = ? WHERE order_id = ? AND rider_id IS NULL AND status IN ('preparing', 'ready')");
            mysqli_stmt_bind_param($stmt, 'ii', $riderId, $orderId);
            mysqli_stmt_execute($stmt);

            if (mysqli_stmt_affected_rows($stmt) === 1) {
                flash('Job taken! Go to the shops to collect the order.');
            } else {
                flash('Sorry, another rider took that job.', 'error');
            }
        }

    // Collected everything from the shops
    } elseif ($action === 'picked_up' && $job && $job['order_id'] === $orderId) {
        $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'picked_up' WHERE order_id = ? AND rider_id = ? AND status = 'ready'");
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $riderId);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) === 1) {
            flash('Picked up. Now take it to the customer.');
        } else {
            flash('Wait until every shop has packed its part.', 'error');
        }

    // Handed over: the customer gives the 4 digit code
    } elseif ($action === 'delivered' && $job && $job['order_id'] === $orderId) {
        if (trim($_POST['code'] ?? '') !== $job['delivery_code']) {
            flash('That code is wrong. Ask the customer for the 4 digit code on their order page.', 'error');
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'delivered', delivered_at = NOW() WHERE order_id = ? AND rider_id = ? AND status = 'picked_up'");
            mysqli_stmt_bind_param($stmt, 'ii', $orderId, $riderId);
            mysqli_stmt_execute($stmt);

            flash('Delivered! You earned ' . money(RIDER_EARNING) . '.');
        }
    }

    header('Location: index.php');
    exit;
}

// ---------- Today ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS trips, COALESCE(SUM(total), 0) AS cash FROM orders
                               WHERE rider_id = ? AND status = 'delivered' AND DATE(delivered_at) = CURDATE()");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$today = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// ---------- Stops of the current job ----------
$stops = [];
if ($job) {
    $stmt = mysqli_prepare($conn, "SELECT os.status, s.name, s.address, s.phone,
                                          (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = os.order_id AND i.shop_id = os.shop_id) AS items
                                   FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                   WHERE os.order_id = ? AND os.status != 'rejected' ORDER BY s.distance_km");
    mysqli_stmt_bind_param($stmt, 'i', $job['order_id']);
    mysqli_stmt_execute($stmt);
    $stops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// ---------- Jobs waiting for a rider ----------
$jobs = [];
if (!$job) {
    $jobs = mysqli_fetch_all(mysqli_query($conn, "SELECT o.order_id, o.address, o.total, o.status, o.created_at,
                                                         GROUP_CONCAT(s.name ORDER BY s.distance_km SEPARATOR ', ') AS shops,
                                                         COUNT(*) AS shop_count
                                                  FROM orders o
                                                  JOIN order_shops os ON os.order_id = o.order_id AND os.status != 'rejected'
                                                  JOIN shops s ON s.shop_id = os.shop_id
                                                  WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready')
                                                  GROUP BY o.order_id ORDER BY o.order_id"), MYSQLI_ASSOC);
}

// ---------- Last deliveries ----------
$stmt = mysqli_prepare($conn, "SELECT order_id, address, total, delivered_at FROM orders
                               WHERE rider_id = ? AND status = 'delivered' ORDER BY delivered_at DESC LIMIT 10");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$history = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Load the page again every 30 seconds, for new jobs and packed orders -->
    <meta http-equiv="refresh" content="30">
    <title>Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/panel.css">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <?= showFlash() ?>

        <section class="earn-card">
            <span>Today's earnings</span>
            <strong><?= money($today['trips'] * RIDER_EARNING) ?></strong>
            <div class="earn-row">
                <span><?= $today['trips'] ?> <?= $today['trips'] == 1 ? 'delivery' : 'deliveries' ?></span>
                <span>Cash collected <?= money($today['cash']) ?></span>
            </div>
        </section>

        <?php if ($job): ?>
            <section class="box job">
                <div class="box-head">
                    <h2>Order #<?= $job['order_id'] ?></h2>
                    <?= orderStatus($job['status']) ?>
                </div>

                <ol class="stops">
                    <?php foreach ($stops as $stop): ?>
                        <li class="<?= $job['status'] === 'picked_up' ? 'done' : '' ?>">
                            <span class="stop-tag">Pickup</span>
                            <strong><?= htmlspecialchars($stop['name']) ?></strong>
                            <span class="muted"><?= htmlspecialchars($stop['address'] ?? '') ?> · <?= $stop['items'] ?> <?= $stop['items'] == 1 ? 'item' : 'items' ?></span>
                            <span>
                                <?= shopPartStatus($stop['status']) ?>
                                <?php if ($stop['phone']): ?>
                                    <a href="tel:<?= htmlspecialchars($stop['phone']) ?>">Call shop</a>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>

                    <li class="drop">
                        <span class="stop-tag">Drop</span>
                        <strong><?= htmlspecialchars($job['customer']) ?></strong>
                        <span class="muted"><?= htmlspecialchars($job['address']) ?></span>
                        <?php if ($job['note']): ?>
                            <span class="muted">Note: <?= htmlspecialchars($job['note']) ?></span>
                        <?php endif; ?>
                        <span><a href="tel:<?= htmlspecialchars($job['phone']) ?>">Call <?= htmlspecialchars($job['phone']) ?></a></span>
                    </li>
                </ol>

                <p class="collect">Collect in cash <strong><?= money($job['total']) ?></strong></p>

                <?php if ($job['status'] === 'ready'): ?>
                    <form method="post" action="index.php">
                        <?= tokenField() ?>
                        <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                        <button type="submit" name="action" value="picked_up" class="btn btn-green btn-full">I have picked up everything</button>
                    </form>
                <?php elseif ($job['status'] === 'picked_up'): ?>
                    <form method="post" action="index.php" class="code-form">
                        <?= tokenField() ?>
                        <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                        <label for="code">Delivery code from the customer</label>
                        <input type="text" name="code" id="code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="••••" autocomplete="off" required>
                        <button type="submit" name="action" value="delivered" class="btn btn-green btn-full">Mark as delivered</button>
                    </form>
                <?php else: ?>
                    <p class="note">The shops are still packing. Go to the shops; this page updates by itself.</p>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="box">
                <h2>Jobs near you</h2>

                <?php if (!$jobs): ?>
                    <p class="empty">No jobs right now. This page checks again every 30 seconds.</p>
                <?php endif; ?>

                <?php foreach ($jobs as $offer): ?>
                    <div class="offer">
                        <div>
                            <strong>Order #<?= $offer['order_id'] ?> · <?= $offer['shop_count'] == 1 ? '1 shop' : $offer['shop_count'] . ' shops' ?></strong>
                            <span class="muted">Pickup: <?= htmlspecialchars($offer['shops']) ?></span>
                            <span class="muted">Drop: <?= htmlspecialchars($offer['address']) ?></span>
                            <span>You earn <strong><?= money(RIDER_EARNING) ?></strong> · Collect <?= money($offer['total']) ?></span>
                        </div>
                        <form method="post" action="index.php">
                            <?= tokenField() ?>
                            <input type="hidden" name="order_id" value="<?= $offer['order_id'] ?>">
                            <button type="submit" name="action" value="take" class="btn btn-green">Accept job</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="box">
            <h2>Last deliveries</h2>

            <?php if (!$history): ?>
                <p class="empty">No deliveries yet.</p>
            <?php endif; ?>

            <?php foreach ($history as $trip): ?>
                <p class="bill-line">
                    <span>
                        #<?= $trip['order_id'] ?> · <?= htmlspecialchars($trip['address']) ?>
                        <small class="muted"><?= date('j M, g:i a', strtotime($trip['delivered_at'])) ?></small>
                    </span>
                    <span>+ <?= money(RIDER_EARNING) ?></span>
                </p>
            <?php endforeach; ?>
        </section>
    </main>

</body>
</html>
