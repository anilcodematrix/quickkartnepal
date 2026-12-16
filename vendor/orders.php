<?php
// The vendor's orders, in tabs: New / Preparing / Ready / Completed / Cancelled.
// Click an order to see its items, a map of where it goes (and the rider coming), and accept, reject or mark it as packed.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

if (!$shop) {
    header('Location: shop.php');
    exit;
}

$shopId = $shop['shop_id'];

// ---------- Accept / reject / packed ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $back = backTo($_POST['back'] ?? '', 'orders.php?id=' . $orderId);

    // What each button changes: from which status, to which status
    $from = ['accept' => 'new', 'reject' => 'new,accepted', 'ready' => 'accepted'];
    $to = ['accept' => 'accepted', 'reject' => 'rejected', 'ready' => 'ready'];

    if (!tokenOk() || !isset($to[$action])) {
        flash('Please try again.', 'error');
        header('Location: ' . $back);
        exit;
    }

    mysqli_begin_transaction($conn);

    // Only changes it if the part is still in the right status and the rider has not picked the order up
    $stmt = mysqli_prepare($conn, "UPDATE order_shops os JOIN orders o ON o.order_id = os.order_id
                                   SET os.status = ?
                                   WHERE os.order_id = ? AND os.shop_id = ? AND FIND_IN_SET(os.status, ?)
                                   AND o.status IN ('placed', 'preparing', 'ready')");
    mysqli_stmt_bind_param($stmt, 'siis', $to[$action], $orderId, $shopId, $from[$action]);
    mysqli_stmt_execute($stmt);

    if (mysqli_stmt_affected_rows($stmt) === 1) {
        if ($action === 'reject') {
            returnStock($conn, $orderId, $shopId);
        }

        // Remember when the shop accepted and packed it (for "average accept time" on Sales & payouts)
        if ($action === 'accept' || $action === 'ready') {
            $stmt = mysqli_prepare($conn, 'UPDATE order_shops SET accepted_at = COALESCE(accepted_at, NOW()),
                                           ready_at = IF(status = \'ready\', NOW(), ready_at)
                                           WHERE order_id = ? AND shop_id = ?');
            mysqli_stmt_bind_param($stmt, 'ii', $orderId, $shopId);
            mysqli_stmt_execute($stmt);
        }

        updateOrderStatus($conn, $orderId);

        // Tell the customer (the bell on their pages)
        $stmt = mysqli_prepare($conn, 'SELECT status FROM orders WHERE order_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $orderId);
        mysqli_stmt_execute($stmt);
        $orderNow = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
        if ($action === 'accept') {
            notifyCustomer($conn, $orderId, $shop['name'] . ' accepted your order #' . $orderId . ' and is packing it.');
        } elseif ($action === 'reject' && $orderNow === 'cancelled') {
            notifyCustomer($conn, $orderId, 'Order #' . $orderId . ' was cancelled: the shop can\'t give the items. You pay nothing.');
        } elseif ($action === 'reject') {
            notifyCustomer($conn, $orderId, $shop['name'] . ' can\'t give its items for order #' . $orderId . '. You won\'t pay for them; the rest is still coming.');
        } elseif ($action === 'ready' && $orderNow === 'ready') {
            notifyCustomer($conn, $orderId, 'Every shop has packed order #' . $orderId . '. A rider will bring it soon.');
        }

        $messages = [
            'accept' => 'Order #' . $orderId . ' accepted. Pack the items, then press "Packed".',
            'reject' => 'You said no to order #' . $orderId . '. Its items are back in your stock.',
            'ready' => 'Order #' . $orderId . ' is packed. A rider will come to collect it.',
        ];
        flash($messages[$action]);
    } else {
        flash('This order has changed. Please look at it again.', 'error');
    }

    mysqli_commit($conn);

    // Once every shop has accepted, the order needs a rider: offer it to the nearest one
    sendOffers($conn);

    header('Location: ' . $back);
    exit;
}

// ---------- The list ----------
$tabs = [
    'new' => ['New', "os.status = 'new' AND o.status != 'cancelled'"],
    'preparing' => ['Preparing', "os.status = 'accepted' AND o.status != 'cancelled'"],
    'ready' => ['Ready', "os.status = 'ready' AND os.picked_up_at IS NULL AND o.status IN ('placed', 'preparing', 'ready')"],
    'completed' => ['Completed', "os.status = 'ready' AND (os.picked_up_at IS NOT NULL OR o.status IN ('picked_up', 'delivered')) AND o.status != 'cancelled'"],
    'cancelled' => ['Cancelled', "(os.status = 'rejected' OR o.status = 'cancelled')"],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'new';

// How many orders are in each tab (the WHERE parts come from the list above, not from the user)
$counts = [];
foreach ($tabs as $key => [$label, $where]) {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM order_shops os JOIN orders o ON o.order_id = os.order_id WHERE os.shop_id = ? AND $where");
    mysqli_stmt_bind_param($stmt, 'i', $shopId);
    mysqli_stmt_execute($stmt);
    $counts[$key] = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
}

$stmt = mysqli_prepare($conn, "SELECT o.order_id, o.status AS order_status, o.address, o.latitude, o.longitude, o.created_at, os.status, os.subtotal, os.picked_up_at, u.name AS customer,
                                      (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = o.order_id AND i.shop_id = os.shop_id) AS items
                               FROM order_shops os
                               JOIN orders o ON o.order_id = os.order_id
                               JOIN users u ON u.user_id = o.user_id
                               WHERE os.shop_id = ? AND {$tabs[$tab][1]}
                               ORDER BY o.order_id " . ($tab === 'new' || $tab === 'preparing' ? 'ASC' : 'DESC') . ' LIMIT 50');
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// ---------- One order (right side) ----------
$selected = null;
if (isset($_GET['id'])) {
    $stmt = mysqli_prepare($conn, 'SELECT o.*, os.status AS part_status, os.subtotal AS part_subtotal, os.commission, os.picked_up_at AS part_picked_up_at, u.name AS customer, r.name AS rider
                                   FROM order_shops os
                                   JOIN orders o ON o.order_id = os.order_id
                                   JOIN users u ON u.user_id = o.user_id
                                   LEFT JOIN users r ON r.user_id = o.rider_id
                                   WHERE os.order_id = ? AND os.shop_id = ?');
    $selectedId = (int) $_GET['id'];
    mysqli_stmt_bind_param($stmt, 'ii', $selectedId, $shopId);
    mysqli_stmt_execute($stmt);
    $selected = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($selected) {
        $stmt = mysqli_prepare($conn, 'SELECT name, unit, price, quantity FROM order_items WHERE order_id = ? AND shop_id = ? ORDER BY name');
        mysqli_stmt_bind_param($stmt, 'ii', $selectedId, $shopId);
        mysqli_stmt_execute($stmt);
        $selectedItems = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    }
}

// The map of the open order: this shop, the delivery spot, and the rider while they share their location
$mapPoints = [];
$riderKm = null;
if ($selected && $selected['latitude'] !== null && $shop['latitude'] !== null) {
    $mapPoints[] = mapPoint($shop['latitude'], $shop['longitude'], 'S', 'Your shop');
    $mapPoints[] = mapPoint($selected['latitude'], $selected['longitude'], 'H', 'Delivery spot');

    if (in_array($selected['status'], ['placed', 'preparing', 'ready', 'picked_up']) && riderSpotFresh($selected)) {
        $mapPoints[] = mapPoint($selected['rider_latitude'], $selected['rider_longitude'], 'R', 'Rider');
        $riderKm = distanceKm($selected['rider_latitude'], $selected['rider_longitude'], $shop['latitude'], $shop['longitude']);
    }
}

// "1.2 km" from the shop to an order's delivery spot (old orders have no spot)
function orderKm($order, $shop)
{
    if ($order['latitude'] === null || $shop['latitude'] === null) {
        return '';
    }

    return kmText(distanceKm($shop['latitude'], $shop['longitude'], $order['latitude'], $order['longitude']));
}

// How a part shows in the list: once the rider has it, show the order's status
function partLabel($order)
{
    if (in_array($order['order_status'], ['picked_up', 'delivered', 'cancelled'])) {
        return orderStatus($order['order_status']);
    }

    // The rider has collected this shop's part and is going to the other shops
    if ($order['picked_up_at']) {
        return '<span class="status status-green">Collected</span>';
    }

    return shopPartStatus($order['status']);
}

$page = 'vendor/orders.php';
$roleLabel = 'Vendor · ' . $shop['name'];
$menu = vendorMenu($conn, $shop);
$canChange = $selected && in_array($selected['status'], ['placed', 'preparing', 'ready']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($tab === 'new' && !$selected): ?>
        <!-- Load the list again every minute, to show new orders -->
        <meta http-equiv="refresh" content="60">
    <?php endif; ?>
    <title>Orders - QuickKart Nepal</title>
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
                <h1>Orders</h1>
                <p>Accept new orders, pack them, and a rider collects them from your shop.</p>
            </div>
        </header>

        <?= showFlash() ?>

        <nav class="tabs">
            <?php foreach ($tabs as $key => [$label, $where]): ?>
                <a href="orders.php?tab=<?= $key ?>" class="<?= $key === $tab ? 'active' : '' ?>">
                    <?= $label ?> <span><?= $counts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="panel-grid <?= $selected ? '' : 'one' ?>">
            <section class="box table-box">
                <?php if (!$orders): ?>
                    <p class="empty">No orders here.</p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Order</th><th>Customer and address</th><th>Items</th><th>Your part</th><th>Payment</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr class="<?= $selected && $selected['order_id'] === $order['order_id'] ? 'picked' : '' ?>">
                                    <td>
                                        <a href="orders.php?tab=<?= $tab ?>&id=<?= $order['order_id'] ?>"><strong>#<?= $order['order_id'] ?></strong></a>
                                        <small><?= date('j M, g:i a', strtotime($order['created_at'])) ?></small>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($order['customer']) ?>
                                        <small><?= htmlspecialchars($order['address']) ?><?= orderKm($order, $shop) ? ' · ' . orderKm($order, $shop) . ' away' : '' ?></small>
                                    </td>
                                    <td><?= $order['items'] ?></td>
                                    <td><?= money($order['subtotal']) ?></td>
                                    <td><span class="status status-blue">Cash</span></td>
                                    <td><?= partLabel($order) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <?php if ($selected): ?>
                <aside class="box order-panel">
                    <div class="box-head">
                        <h2>Order #<?= $selected['order_id'] ?></h2>
                        <?= partLabel(['order_status' => $selected['status'], 'status' => $selected['part_status'], 'picked_up_at' => $selected['part_picked_up_at']]) ?>
                    </div>

                    <p class="muted">
                        <?= htmlspecialchars($selected['customer']) ?> · <?= htmlspecialchars($selected['address']) ?><br>
                        <?= date('j M Y, g:i a', strtotime($selected['created_at'])) ?> · Cash on delivery
                    </p>

                    <?php foreach ($selectedItems as $item): ?>
                        <p class="bill-line">
                            <span><?= $item['quantity'] ?> × <?= htmlspecialchars($item['name']) ?> <span class="muted">(<?= htmlspecialchars($item['unit']) ?>)</span></span>
                            <span><?= money($item['price'] * $item['quantity']) ?></span>
                        </p>
                    <?php endforeach; ?>

                    <p class="bill-line bill-total"><span>Order value</span> <span><?= money($selected['part_subtotal']) ?></span></p>
                    <p class="bill-line"><span>QuickKart commission (<?= COMMISSION_PERCENT ?>%)</span> <span>− <?= money($selected['commission']) ?></span></p>
                    <p class="bill-line receive"><span>You receive</span> <span><?= money($selected['part_subtotal'] - $selected['commission']) ?></span></p>

                    <?php if ($mapPoints): ?>
                        <div class="map map-show small order-map" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
                        <p class="map-key">
                            <span>Your shop</span><span class="key-home">Delivery spot · <?= orderKm($selected, $shop) ?> away</span>
                            <?php if ($riderKm !== null): ?><span class="key-rider">Rider</span><?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($selected['rider']): ?>
                        <p class="note">
                            Rider: <?= htmlspecialchars($selected['rider']) ?>
                            <?php if ($riderKm !== null && $selected['status'] !== 'picked_up'): ?>
                                · <?= $riderKm < 0.1 ? 'at your shop now' : kmText($riderKm) . ' from your shop' ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($canChange && in_array($selected['part_status'], ['new', 'accepted'])): ?>
                        <form method="post" action="orders.php" class="order-actions">
                            <?= tokenField() ?>
                            <input type="hidden" name="order_id" value="<?= $selected['order_id'] ?>">
                            <button type="submit" name="action" value="reject" class="btn btn-outline danger" onclick="return confirm('Say no to this order? The customer will not get your items.')">Reject</button>
                            <?php if ($selected['part_status'] === 'new'): ?>
                                <button type="submit" name="action" value="accept" class="btn btn-green">Accept order</button>
                            <?php else: ?>
                                <button type="submit" name="action" value="ready" class="btn btn-green">Packed</button>
                            <?php endif; ?>
                        </form>
                    <?php elseif ($canChange && $selected['part_status'] === 'ready'): ?>
                        <?php if ($selected['part_picked_up_at']): ?>
                            <p class="note">The rider collected it at <?= date('g:i a', strtotime($selected['part_picked_up_at'])) ?>.</p>
                        <?php else: ?>
                            <p class="note">Packed. Keep it ready for the rider.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </aside>
            <?php endif; ?>
        </div>
    </main>

</div>
<?php if ($mapPoints): ?>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
<?php endif; ?>
</body>
</html>
