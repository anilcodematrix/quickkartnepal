<?php
// Admin console, in tabs: Overview, Orders, Users, Shops, Riders and Payouts.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';
require_once __DIR__ . '/../includes/avatar.php';

$user = requireRole($conn, 'admin');

// Keep job offers moving (an offer that ran out goes to the next rider)
sendOffers($conn);

// Payouts: every week (Sunday to Saturday) QuickKart pays each shop for its delivered orders, minus commission.
// Only finished weeks can be paid, so no new order can still come into a paid week.
$thisWeek = weekStart('today');
$week = weekStartSql('o.delivered_at');
$payoutFrom = "FROM order_shops os
               JOIN orders o ON o.order_id = os.order_id
               JOIN shops s ON s.shop_id = os.shop_id
               LEFT JOIN users u ON u.user_id = s.user_id
               LEFT JOIN payouts p ON p.shop_id = os.shop_id AND p.week_start = $week
               WHERE os.status = 'ready' AND o.status = 'delivered' AND p.payout_id IS NULL AND $week < ?";

// ---------- Mark a shop's week as paid ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'paid') {
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    $weekStart = $_POST['week_start'] ?? '';
    $validWeek = preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) && weekStart($weekStart) === $weekStart;

    // Work out the amount again here, so the page can't send a wrong number
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(os.subtotal - os.commission), 0) $payoutFrom AND os.shop_id = ? AND $week = ?");
    mysqli_stmt_bind_param($stmt, 'sis', $thisWeek, $shopId, $weekStart);
    mysqli_stmt_execute($stmt);
    $amount = (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$validWeek || $amount <= 0) {
        flash('There is nothing to pay for that week. It may be paid already.', 'error');
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO payouts (shop_id, week_start, amount) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isi', $shopId, $weekStart, $amount);
        mysqli_stmt_execute($stmt);
        flash('Marked as paid: ' . money($amount) . ' for ' . weekLabel($weekStart) . '.');
    }

    header('Location: index.php?tab=payouts');
    exit;
}

// ---------- Give a shop to a vendor ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'owner') {
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    $ownerId = (int) ($_POST['user_id'] ?? 0);

    // The new owner must be a vendor with no other shop
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE user_id = ? AND role = 'vendor'
                                   AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL AND shop_id != ?)");
    mysqli_stmt_bind_param($stmt, 'ii', $ownerId, $shopId);
    mysqli_stmt_execute($stmt);
    $vendor = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif ($ownerId !== 0 && !$vendor) {
        flash('Please choose a vendor who has no other shop.', 'error');
    } else {
        $owner = $ownerId === 0 ? null : $ownerId;
        $stmt = mysqli_prepare($conn, 'UPDATE shops SET user_id = ? WHERE shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $owner, $shopId);
        mysqli_stmt_execute($stmt);

        flash($vendor ? 'The shop now belongs to ' . $vendor['name'] . '.' : 'The shop has no owner now.');
    }

    header('Location: index.php?tab=shops');
    exit;
}

// ---------- Approve or stop a rider ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'rider_status') {
    $riderId = (int) ($_POST['user_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note = trim($_POST['note'] ?? '');

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif ($decision === 'approve') {
        $stmt = mysqli_prepare($conn, "UPDATE riders SET status = 'approved', approved_at = NOW(), admin_note = NULL WHERE user_id = ? AND status = 'waiting'");
        mysqli_stmt_bind_param($stmt, 'i', $riderId);
        mysqli_stmt_execute($stmt);
        flash(mysqli_stmt_affected_rows($stmt) === 1 ? 'The rider is approved. They can go online now.' : 'That rider has changed. Please look again.',
              mysqli_stmt_affected_rows($stmt) === 1 ? 'success' : 'error');
    } elseif ($decision === 'reject') {
        if ($note === '' || mb_strlen($note) > 255) {
            flash('Please write why (up to 255 letters), so the rider knows what to fix.', 'error');
        } else {
            // A stopped rider goes offline. A job they already have stays with them so the customer still gets it.
            $stmt = mysqli_prepare($conn, "UPDATE riders SET status = 'rejected', admin_note = ?, is_online = 0, latitude = NULL, longitude = NULL
                                           WHERE user_id = ? AND status IN ('waiting', 'approved')");
            mysqli_stmt_bind_param($stmt, 'si', $note, $riderId);
            mysqli_stmt_execute($stmt);
            flash('Done. The rider sees your note and can send their documents again.');
        }
    }

    header('Location: index.php?tab=riders');
    exit;
}

// ---------- Give a waiting order to a rider by hand ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $riderId = (int) ($_POST['user_id'] ?? 0);

    // The rider must be approved and not on another delivery
    $stmt = mysqli_prepare($conn, "SELECT u.name FROM riders r JOIN users u ON u.user_id = r.user_id
                                   WHERE r.user_id = ? AND r.status = 'approved'
                                     AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = r.user_id AND o." . ACTIVE_JOB_SQL . ")");
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);
    $rider = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$rider) {
        flash('Please choose an approved rider who is not on another delivery.', 'error');
    } elseif (giveJob($conn, $orderId, $riderId)) {
        sendOffers($conn);   // an offer that was waiting for this order is closed
        flash('Order #' . $orderId . ' is now ' . $rider['name'] . "'s job. It shows on their Jobs page.");
    } else {
        flash('That order does not need a rider any more.', 'error');
    }

    header('Location: index.php');
    exit;
}

// ---------- Settle a rider's week ----------
// Riders keep their earnings from the cash they collect and hand in the rest once a week.
$riderWeekFrom = "FROM orders o
                  JOIN users u ON u.user_id = o.rider_id
                  LEFT JOIN riders rd ON rd.user_id = o.rider_id
                  LEFT JOIN rider_payouts rp ON rp.user_id = o.rider_id AND rp.week_start = $week
                  WHERE o.status = 'delivered' AND rp.rider_payout_id IS NULL AND $week < ?";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'settle') {
    $riderId = (int) ($_POST['user_id'] ?? 0);
    $weekStart = $_POST['week_start'] ?? '';
    $validWeek = preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) && weekStart($weekStart) === $weekStart;

    // Work out the numbers again here, so the page can't send wrong ones
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS deliveries, COALESCE(SUM(o.rider_earning), 0) AS earnings, COALESCE(SUM(o.total), 0) AS cash
                                   $riderWeekFrom AND o.rider_id = ? AND $week = ?");
    mysqli_stmt_bind_param($stmt, 'sis', $thisWeek, $riderId, $weekStart);
    mysqli_stmt_execute($stmt);
    $sums = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$validWeek || $sums['deliveries'] == 0) {
        flash('There is nothing to settle for that week. It may be settled already.', 'error');
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO rider_payouts (user_id, week_start, deliveries, earnings, cash) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isiii', $riderId, $weekStart, $sums['deliveries'], $sums['earnings'], $sums['cash']);
        mysqli_stmt_execute($stmt);
        flash('Settled ' . weekLabel($weekStart) . ': ' . handInText($sums['cash'], $sums['earnings']) . '.');
    }

    header('Location: index.php?tab=riders');
    exit;
}

$tabs = ['overview' => 'Overview', 'orders' => 'Orders', 'users' => 'Users', 'shops' => 'Shops', 'riders' => 'Riders', 'payouts' => 'Payouts'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';

// Weeks that are finished but not paid yet, one row per shop and week (oldest first)
$stmt = mysqli_prepare($conn, "SELECT os.shop_id, s.name AS shop, u.name AS owner, $week AS week_start, COUNT(*) AS orders,
                                      SUM(os.subtotal) AS gross, SUM(os.commission) AS commission, SUM(os.subtotal - os.commission) AS net
                               $payoutFrom
                               GROUP BY os.shop_id, s.name, u.name, $week
                               ORDER BY week_start, s.name");
mysqli_stmt_bind_param($stmt, 's', $thisWeek);
mysqli_stmt_execute($stmt);
$unpaidWeeks = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Red numbers in the menu
$waitingForRider = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM orders WHERE rider_id IS NULL AND status IN ('preparing', 'ready')"))[0];
$shopsWithoutOwner = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops WHERE user_id IS NULL'))[0];

// Riders' finished weeks that are not settled yet, one row per rider and week (oldest first)
$stmt = mysqli_prepare($conn, "SELECT o.rider_id AS user_id, u.name, $week AS week_start, COUNT(*) AS deliveries,
                                      SUM(o.rider_earning) AS earnings, SUM(o.total) AS cash,
                                      MAX(rd.payout_method) AS payout_method, MAX(rd.payout_account) AS payout_account, MAX(rd.payout_name) AS payout_name
                               $riderWeekFrom
                               GROUP BY o.rider_id, u.name, $week
                               ORDER BY week_start, u.name");
mysqli_stmt_bind_param($stmt, 's', $thisWeek);
mysqli_stmt_execute($stmt);
$unsettledWeeks = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
$ridersWaiting = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM riders WHERE status = 'waiting'"))[0];

$menu = [
    ['admin/index.php?tab=overview', 'Overview', 0],
    ['admin/index.php?tab=orders', 'Orders', $waitingForRider],
    ['admin/index.php?tab=users', 'Users', 0],
    ['admin/index.php?tab=shops', 'Shops', $shopsWithoutOwner],
    ['admin/index.php?tab=riders', 'Riders', $ridersWaiting + count($unsettledWeeks)],
    ['admin/index.php?tab=payouts', 'Payouts', count($unpaidWeeks)],
];
$page = 'admin/index.php?tab=' . $tab;
$roleLabel = 'Admin console';

$orderSql = "SELECT o.order_id, o.status, o.total, o.created_at, u.name AS customer, r.name AS rider,
                    (SELECT COUNT(*) FROM order_shops os WHERE os.order_id = o.order_id) AS shops
             FROM orders o JOIN users u ON u.user_id = o.user_id LEFT JOIN users r ON r.user_id = o.rider_id";

// ---------- Overview ----------
if ($tab === 'overview') {
    $stats = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
        (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'delivered') AS sales,
        (SELECT COALESCE(SUM(os.commission), 0) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
         WHERE o.status = 'delivered' AND os.status = 'ready') AS commission,
        (SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()) AS orders_today,
        (SELECT COUNT(*) FROM orders WHERE status IN ('placed', 'preparing', 'ready', 'picked_up')) AS active,
        (SELECT COUNT(*) FROM users WHERE role = 'customer') AS customers,
        (SELECT COUNT(*) FROM users WHERE role = 'vendor') AS vendors,
        (SELECT COUNT(*) FROM users WHERE role = 'rider') AS riders,
        (SELECT COUNT(*) FROM riders WHERE is_online = 1 AND status = 'approved') AS riders_online,
        (SELECT COUNT(*) FROM shops) AS shop_count"));

    $noRider = mysqli_fetch_all(mysqli_query($conn, "$orderSql WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready') ORDER BY o.order_id"), MYSQLI_ASSOC);

    // Who each waiting order has been offered to
    $offerInfo = [];
    $rows = mysqli_query($conn, "SELECT jo.order_id, COUNT(*) AS tries, MAX(IF(jo.status = 'waiting', u.name, NULL)) AS asking
                                 FROM job_offers jo JOIN users u ON u.user_id = jo.user_id GROUP BY jo.order_id");
    foreach (mysqli_fetch_all($rows, MYSQLI_ASSOC) as $row) {
        $offerInfo[$row['order_id']] = $row;
    }

    // Riders the admin can give a job to: approved and not on a delivery (online ones first)
    $freeRiders = mysqli_fetch_all(mysqli_query($conn, "SELECT u.user_id, u.name, r.is_online FROM riders r JOIN users u ON u.user_id = r.user_id
                                                        WHERE r.status = 'approved'
                                                          AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = r.user_id AND o." . ACTIVE_JOB_SQL . ")
                                                        ORDER BY r.is_online DESC, u.name"), MYSQLI_ASSOC);
    $latest = mysqli_fetch_all(mysqli_query($conn, "$orderSql ORDER BY o.order_id DESC LIMIT 8"), MYSQLI_ASSOC);
}

// ---------- Orders ----------
$statuses = ['placed', 'preparing', 'ready', 'picked_up', 'delivered', 'cancelled'];
if ($tab === 'orders') {
    $status = in_array($_GET['status'] ?? '', $statuses) ? $_GET['status'] : '';

    if ($status) {
        $stmt = mysqli_prepare($conn, "$orderSql WHERE o.status = ? ORDER BY o.order_id DESC LIMIT 100");
        mysqli_stmt_bind_param($stmt, 's', $status);
        mysqli_stmt_execute($stmt);
        $orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    } else {
        $orders = mysqli_fetch_all(mysqli_query($conn, "$orderSql ORDER BY o.order_id DESC LIMIT 100"), MYSQLI_ASSOC);
    }
}

// ---------- Users ----------
$roles = ['customer', 'vendor', 'rider', 'admin'];
if ($tab === 'users') {
    $search = trim($_GET['q'] ?? '');
    $role = in_array($_GET['role'] ?? '', $roles) ? $_GET['role'] : '';
    $like = '%' . $search . '%';
    $roleFilter = $role === '' ? '%' : $role;

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, email, phone, role, google_id, created_at FROM users
                                   WHERE (name LIKE ? OR email LIKE ? OR phone LIKE ?) AND role LIKE ?
                                   ORDER BY user_id DESC LIMIT 200');
    mysqli_stmt_bind_param($stmt, 'ssss', $like, $like, $like, $roleFilter);
    mysqli_stmt_execute($stmt);
    $users = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// ---------- Shops ----------
if ($tab === 'shops') {
    $shops = mysqli_fetch_all(mysqli_query($conn, 'SELECT s.*, u.name AS owner,
                                                          (SELECT COUNT(*) FROM products p WHERE p.shop_id = s.shop_id) AS products,
                                                          (SELECT COUNT(*) FROM order_shops os WHERE os.shop_id = s.shop_id) AS orders
                                                   FROM shops s LEFT JOIN users u ON u.user_id = s.user_id ORDER BY s.name'), MYSQLI_ASSOC);

    // Vendors who don't have a shop yet
    $freeVendors = mysqli_fetch_all(mysqli_query($conn, "SELECT user_id, name, email FROM users
                                                         WHERE role = 'vendor' AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL)
                                                         ORDER BY name"), MYSQLI_ASSOC);
}

// ---------- Riders ----------
if ($tab === 'riders') {
    // Every rider has a row in riders (accounts from before get one here, not approved)
    mysqli_query($conn, "INSERT IGNORE INTO riders (user_id) SELECT user_id FROM users WHERE role = 'rider'");

    $stmt = mysqli_prepare($conn, "SELECT u.user_id, u.name, u.email, u.phone, u.photo, u.created_at, r.*,
                                          (SELECT o.order_id FROM orders o WHERE o.rider_id = u.user_id AND o." . ACTIVE_JOB_SQL . " LIMIT 1) AS job_id,
                                          (SELECT COUNT(*) FROM orders o WHERE o.rider_id = u.user_id AND o.status = 'delivered'
                                             AND " . weekStartSql('o.delivered_at') . " = ?) AS week_trips,
                                          (SELECT AVG(rv.rider_stars) FROM reviews rv JOIN orders o ON o.order_id = rv.order_id WHERE o.rider_id = u.user_id) AS stars,
                                          (SELECT COUNT(*) FROM reviews rv JOIN orders o ON o.order_id = rv.order_id WHERE o.rider_id = u.user_id) AS reviews
                                   FROM users u JOIN riders r ON r.user_id = u.user_id
                                   WHERE u.role = 'rider'
                                   ORDER BY r.status = 'waiting' DESC, r.is_online DESC, u.name");
    mysqli_stmt_bind_param($stmt, 's', $thisWeek);
    mysqli_stmt_execute($stmt);
    $riders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    $toApprove = array_filter($riders, fn($r) => $r['status'] === 'waiting');

    $settled = mysqli_fetch_all(mysqli_query($conn, 'SELECT rp.*, u.name FROM rider_payouts rp JOIN users u ON u.user_id = rp.user_id
                                                     ORDER BY rp.settled_at DESC LIMIT 20'), MYSQLI_ASSOC);
}

// ---------- Payouts ----------
if ($tab === 'payouts') {
    $toPay = array_sum(array_column($unpaidWeeks, 'net'));
    $paid = mysqli_fetch_all(mysqli_query($conn, 'SELECT p.*, s.name AS shop FROM payouts p JOIN shops s ON s.shop_id = p.shop_id
                                                  ORDER BY p.paid_at DESC LIMIT 20'), MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $tabs[$tab] ?> - Admin - QuickKart Nepal</title>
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
                <h1><?= $tabs[$tab] ?></h1>
                <p>
                    <?php if ($tab === 'overview'): ?>QuickKart Nepal at a glance · <?= date('l, j M Y') ?>
                    <?php elseif ($tab === 'orders'): ?>Every order on QuickKart. Click one to see it.
                    <?php elseif ($tab === 'users'): ?>Customers, vendors, riders and admins.
                    <?php elseif ($tab === 'shops'): ?>Kirana shops and who owns them.
                    <?php elseif ($tab === 'riders'): ?>Approve new riders, see who is online, and settle the cash riders collect.
                    <?php else: ?>Weekly payments to shops for their delivered orders.
                    <?php endif; ?>
                </p>
            </div>
        </header>

        <?= showFlash() ?>

        <?php if ($tab === 'overview'): ?>
            <div class="stat-grid">
                <div class="stat">
                    <span>Total sales</span>
                    <strong><?= money($stats['sales']) ?></strong>
                    <small>Delivered orders</small>
                </div>
                <div class="stat">
                    <span>QuickKart earnings</span>
                    <strong><?= money($stats['commission']) ?></strong>
                    <small><?= COMMISSION_PERCENT ?>% commission</small>
                </div>
                <div class="stat">
                    <span>Orders today</span>
                    <strong><?= $stats['orders_today'] ?></strong>
                    <small><?= $stats['active'] ?> active now</small>
                </div>
                <div class="stat">
                    <span>People</span>
                    <strong><?= $stats['customers'] ?></strong>
                    <small>customers · <?= $stats['vendors'] ?> vendors · <?= $stats['riders'] ?> riders (<?= $stats['riders_online'] ?> online)</small>
                </div>
            </div>

            <div class="panel-grid">
                <section class="box">
                    <div class="box-head">
                        <h2>Waiting for a rider</h2>
                        <a href="index.php?tab=orders">All orders →</a>
                    </div>
                    <?php if (!$noRider): ?>
                        <p class="empty">Every packed order has a rider.</p>
                    <?php endif; ?>
                    <?php foreach ($noRider as $order): ?>
                        <?php $info = $offerInfo[$order['order_id']] ?? ['tries' => 0, 'asking' => null]; ?>
                        <div class="waiting-order">
                            <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                                <span>
                                    <strong>Order #<?= $order['order_id'] ?></strong>
                                    <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= $order['shops'] ?> <?= $order['shops'] == 1 ? 'shop' : 'shops' ?> · <?= date('g:i a', strtotime($order['created_at'])) ?></span>
                                </span>
                                <?= orderStatus($order['status']) ?>
                                <strong><?= money($order['total']) ?></strong>
                            </a>
                            <p class="offer-info">
                                <?php if ($info['asking']): ?>
                                    Offered to <?= htmlspecialchars($info['asking']) ?> now (try <?= $info['tries'] ?> of <?= MAX_OFFERS ?>).
                                <?php elseif ($info['tries'] >= MAX_OFFERS): ?>
                                    <span class="too-far"><?= MAX_OFFERS ?> riders said no. Please give it to a rider.</span>
                                <?php elseif ($info['tries'] > 0): ?>
                                    <?= $info['tries'] ?> <?= $info['tries'] == 1 ? 'rider' : 'riders' ?> said no. Waiting for another rider to come online.
                                <?php else: ?>
                                    No rider online and free yet.
                                <?php endif; ?>
                            </p>
                            <?php if ($freeRiders): ?>
                                <form method="post" action="index.php" class="assign-form">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                    <select name="user_id" aria-label="Rider for order #<?= $order['order_id'] ?>">
                                        <?php foreach ($freeRiders as $free): ?>
                                            <option value="<?= $free['user_id'] ?>"><?= htmlspecialchars($free['name']) ?><?= $free['is_online'] ? ' (online)' : ' (offline)' ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="action" value="assign" class="btn btn-outline">Give job</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <h2 class="second-head">Latest orders</h2>
                    <?php if (!$latest): ?>
                        <p class="empty">No orders yet.</p>
                    <?php endif; ?>
                    <?php foreach ($latest as $order): ?>
                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                            <span>
                                <strong>Order #<?= $order['order_id'] ?></strong>
                                <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= date('j M, g:i a', strtotime($order['created_at'])) ?></span>
                            </span>
                            <?= orderStatus($order['status']) ?>
                            <strong><?= money($order['total']) ?></strong>
                        </a>
                    <?php endforeach; ?>
                </section>

                <section class="box">
                    <h2>Settings</h2>
                    <p class="bill-line"><span>Commission</span> <strong><?= COMMISSION_PERCENT ?>%</strong></p>
                    <p class="bill-line"><span>Delivery fee</span> <strong><?= money(DELIVERY_FEE) ?></strong></p>
                    <p class="bill-line"><span>Free delivery from</span> <strong><?= money(FREE_DELIVERY_FROM) ?></strong></p>
                    <p class="bill-line"><span>Rider earns per delivery</span> <strong><?= money(RIDER_EARNING) ?> + <?= money(RIDER_EXTRA_SHOP) ?> each extra shop</strong></p>
                    <p class="bill-line"><span>Job offer to a rider</span> <strong><?= OFFER_SECONDS ?> seconds, up to <?= MAX_OFFERS ?> riders</strong></p>
                    <p class="bill-line"><span>Low stock warning at</span> <strong><?= LOW_STOCK ?> or fewer · <?= weightLabel(LOW_STOCK_GRAMS) ?> by weight</strong></p>
                    <p class="bill-line"><span>Weights for vegetables and fruits</span> <strong><?= implode(', ', array_map('weightLabel', WEIGHTS)) ?></strong></p>
                    <p class="note">To change these, edit the numbers at the top of helpers.php and includes/riders.php.</p>
                </section>
            </div>

        <?php elseif ($tab === 'orders'): ?>
            <nav class="tabs">
                <a href="index.php?tab=orders" class="<?= $status === '' ? 'active' : '' ?>">All</a>
                <?php foreach ($statuses as $name): ?>
                    <a href="index.php?tab=orders&status=<?= $name ?>" class="<?= $status === $name ? 'active' : '' ?>"><?= ucfirst(str_replace('_', ' ', $name)) ?></a>
                <?php endforeach; ?>
            </nav>

            <section class="box table-box">
                <?php if (!$orders): ?>
                    <p class="empty">No orders here.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Order</th><th>Customer</th><th>Shops</th><th>Rider</th><th>Total</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>"><strong>#<?= $order['order_id'] ?></strong></a>
                                        <small><?= date('j M, g:i a', strtotime($order['created_at'])) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($order['customer']) ?></td>
                                    <td><?= $order['shops'] ?></td>
                                    <td><?= $order['rider'] ? htmlspecialchars($order['rider']) : '<span class="muted">None yet</span>' ?></td>
                                    <td><?= money($order['total']) ?></td>
                                    <td><?= orderStatus($order['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'users'): ?>
            <form method="get" action="index.php" class="filter-bar">
                <input type="hidden" name="tab" value="users">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, email or phone">
                <select name="role">
                    <option value="">All roles</option>
                    <?php foreach ($roles as $name): ?>
                        <option value="<?= $name ?>" <?= $role === $name ? 'selected' : '' ?>><?= ucfirst($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-green">Search</button>
            </form>

            <section class="box table-box">
                <?php if (!$users): ?>
                    <p class="empty">No users found.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Joined</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $row): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['email']) ?><?= $row['google_id'] ? ' <small>Google</small>' : '' ?></td>
                                    <td><?= htmlspecialchars($row['phone'] ?? '') ?></td>
                                    <td><span class="status status-grey"><?= ucfirst($row['role']) ?></span></td>
                                    <td><?= date('j M Y', strtotime($row['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'shops'): ?>
            <?php
            // Every shop that is on the map
            $mapPoints = [];
            foreach ($shops as $shop) {
                if ($shop['latitude'] !== null) {
                    $mapPoints[] = mapPoint($shop['latitude'], $shop['longitude'], 'S', $shop['name'] . ' · delivers up to ' . (float) $shop['delivery_km'] . ' km');
                }
            }
            ?>
            <?php if ($mapPoints): ?>
                <section class="box">
                    <div class="map map-show" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
                </section>
            <?php endif; ?>

            <section class="box table-box">
                <table class="table">
                    <thead>
                        <tr><th>Shop</th><th>Products</th><th>Orders</th><th>Status</th><th>Owner</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shops as $shop): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($shop['name']) ?></strong>
                                    <small><?= htmlspecialchars($shop['address'] ?? '') ?> · <?= shopHours($shop) ?></small>
                                </td>
                                <td><?= $shop['products'] ?></td>
                                <td><?= $shop['orders'] ?></td>
                                <td>
                                    <?php if ($shop['latitude'] === null): ?>
                                        <span class="status status-yellow">Not on the map</span>
                                    <?php elseif (shopOpenNow($shop)): ?>
                                        <span class="status status-green">Open</span>
                                    <?php else: ?>
                                        <span class="status status-red"><?= closedText($shop) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="post" action="index.php" class="owner-form">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="action" value="owner">
                                        <input type="hidden" name="shop_id" value="<?= $shop['shop_id'] ?>">
                                        <select name="user_id">
                                            <option value="0">No owner</option>
                                            <?php if ($shop['user_id']): ?>
                                                <option value="<?= $shop['user_id'] ?>" selected><?= htmlspecialchars($shop['owner']) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($freeVendors as $vendor): ?>
                                                <option value="<?= $vendor['user_id'] ?>"><?= htmlspecialchars($vendor['name'] . ' (' . $vendor['email'] . ')') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-outline">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <p class="note">A vendor can own one shop. Vendors who sign up can also make their own shop from their dashboard.</p>

        <?php elseif ($tab === 'riders'): ?>
            <?php foreach ($toApprove as $row): ?>
                <section class="box approve-card">
                    <div class="box-head">
                        <div class="approve-who">
                            <?php showAvatar($row['name'], $row['photo'], 'avatar avatar-big'); ?>
                            <h2><?= htmlspecialchars($row['name']) ?> wants to ride</h2>
                        </div>
                        <span class="status status-yellow">Check documents</span>
                    </div>
                    <p class="bill-line"><span>Mobile · email</span> <strong><?= htmlspecialchars(($row['phone'] ?? '—') . ' · ' . $row['email']) ?></strong></p>
                    <p class="bill-line"><span>Vehicle</span> <strong><?= htmlspecialchars(vehicleText($row)) ?></strong></p>
                    <p class="bill-line"><span>Licence number</span> <strong><?= htmlspecialchars($row['licence_number'] ?? '—') ?></strong></p>
                    <p class="bill-line"><span>Payouts</span> <strong><?= htmlspecialchars(payoutText($row)) ?></strong></p>
                    <div class="doc-grid">
                        <?php foreach (neededDocuments($row['vehicle']) as $column => $label): ?>
                            <a href="<?= BASE_URL ?>rider/document.php?doc=<?= $column ?>&amp;user=<?= $row['user_id'] ?>" target="_blank" rel="noopener" class="doc-box">
                                <span class="doc-label"><?= $label ?></span>
                                <?php if ($row[$column]): ?>
                                    <img src="<?= BASE_URL ?>rider/document.php?doc=<?= $column ?>&amp;user=<?= $row['user_id'] ?>" alt="<?= $label ?>">
                                <?php else: ?>
                                    <span class="doc-empty">Missing</span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <div class="approve-buttons">
                        <form method="post" action="index.php">
                            <?= tokenField() ?>
                            <input type="hidden" name="action" value="rider_status">
                            <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                            <button type="submit" name="decision" value="approve" class="btn btn-green">Approve rider</button>
                        </form>
                        <form method="post" action="index.php" class="reject-form">
                            <?= tokenField() ?>
                            <input type="hidden" name="action" value="rider_status">
                            <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                            <input type="text" name="note" maxlength="255" placeholder="Why not? e.g. The licence photo is blurry" required>
                            <button type="submit" name="decision" value="reject" class="btn btn-outline danger">Reject</button>
                        </form>
                    </div>
                </section>
            <?php endforeach; ?>

            <section class="box table-box">
                <h2>Riders</h2>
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
                                        <strong><?= htmlspecialchars($row['name']) ?></strong>
                                        <small><?= htmlspecialchars($row['phone'] ?? 'No mobile number') ?></small>
                                    </td>
                                    <td><?= $row['vehicle_number'] || $row['status'] !== 'new' ? htmlspecialchars(vehicleText($row)) : '<span class="muted">—</span>' ?></td>
                                    <td>
                                        <?php if ($row['status'] === 'approved'): ?>
                                            <span class="status status-green">Approved</span>
                                        <?php elseif ($row['status'] === 'waiting'): ?>
                                            <span class="status status-yellow">Check documents</span>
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
                                                <form method="post" action="index.php">
                                                    <?= tokenField() ?>
                                                    <input type="hidden" name="action" value="rider_status">
                                                    <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                                                    <input type="text" name="note" maxlength="255" placeholder="Why?" required>
                                                    <button type="submit" name="decision" value="reject" class="btn btn-outline danger">Stop rider</button>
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
                <?php if (!$unsettledWeeks): ?>
                    <p class="empty">Nothing to settle. Every finished week is settled.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Rider</th><th>Week</th><th>Deliveries</th><th>Cash collected</th><th>Rider earned</th><th>To settle</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unsettledWeeks as $row): ?>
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
                                        <form method="post" action="index.php">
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

        <?php else: ?>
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
                                        <form method="post" action="index.php">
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

            <section class="box table-box" id="payouts">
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
        <?php endif; ?>
    </main>

</div>
<?php if (!empty($mapPoints)): ?>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
<?php endif; ?>
</body>
</html>
