<?php
// My orders: every order of the customer, newest first, in tabs (all, on the way, delivered, cancelled).
// Each order can be opened. A delivered order can be rated, and "Order again" puts its items back in the cart.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

// ---------- Order again ----------
// Puts every item of an old order back in the cart, as much as the shop still has.
// Items are left out when the product was removed, the shop is closed or too far, or it ran out.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder') {
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if (!tokenOk()) {
        flash('Please try again.', 'error');
        header('Location: orders.php');
        exit;
    }

    // The items, with the product and its shop as they are now (a removed product gives NULLs)
    $stmt = mysqli_prepare($conn, 'SELECT i.product_id, i.name, i.grams, i.quantity,
                                          p.stock, p.by_weight, s.name AS shop_name, s.status, s.latitude, s.longitude,
                                          s.delivery_km, s.is_open, s.open_time, s.close_time
                                   FROM order_items i
                                   JOIN orders o ON o.order_id = i.order_id
                                   LEFT JOIN products p ON p.product_id = i.product_id
                                   LEFT JOIN shops s ON s.shop_id = p.shop_id
                                   WHERE i.order_id = ? AND o.user_id = ?
                                   ORDER BY i.name');
    mysqli_stmt_bind_param($stmt, 'ii', $orderId, $user['user_id']);
    mysqli_stmt_execute($stmt);
    $items = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    if (!$items) {
        flash('That order was not found.', 'error');
        header('Location: orders.php');
        exit;
    }

    [$lat, $lng] = customerSpot($user);
    $added = 0;
    $notAdded = [];

    foreach ($items as $item) {
        // The weight of the line: 500 for "Tomato 500 g", 0 for products sold by piece
        $grams = (int) $item['grams'];

        if ($item['stock'] === null || !shopLive($item)) {
            $notAdded[] = $item['name'] . ' (no longer sold)';
            continue;
        }
        if ($item['by_weight'] ? !in_array($grams, WEIGHTS) : $grams !== 0) {
            $notAdded[] = $item['name'] . ' (now sold another way)';
            continue;
        }
        if (!shopOpenNow($item)) {
            $notAdded[] = $item['name'] . ' (' . $item['shop_name'] . ' is closed now)';
            continue;
        }
        if (distanceKm($lat, $lng, $item['latitude'], $item['longitude']) > $item['delivery_km']) {
            $notAdded[] = $item['name'] . ' (' . $item['shop_name'] . ' does not deliver to your spot)';
            continue;
        }

        // As many as the stock allows, with what is in the cart already
        $each = $item['by_weight'] ? $grams : 1;
        $fits = min($item['quantity'], intdiv(max($item['stock'] - cartAmount($item['product_id']), 0), $each));

        if ($fits <= 0) {
            $notAdded[] = $item['name'] . ' (out of stock)';
            continue;
        }
        if ($fits < $item['quantity']) {
            $notAdded[] = $item['name'] . ' (only ' . $fits . ' of ' . $item['quantity'] . ' left)';
        }

        $key = cartKey($item['product_id'], $grams);
        $_SESSION['cart'][$key] = ($_SESSION['cart'][$key] ?? 0) + $fits;
        $added += $fits;
    }

    $message = $added > 0 ? 'Added ' . $added . ' ' . ($added === 1 ? 'item' : 'items') . ' from order #' . $orderId . ' to your cart.' : 'Nothing from order #' . $orderId . ' could be added.';
    if ($notAdded) {
        $message .= ' Not added: ' . implode(', ', $notAdded) . '.';
    }
    flash($message, $added > 0 ? 'success' : 'error');

    header('Location: ' . ($added > 0 ? 'cart.php' : 'orders.php'));
    exit;
}

// ---------- The list ----------

// The tabs, and the SQL that picks the orders of each one
$tabs = [
    'all'       => ['All', '1 = 1'],
    'active'    => ['On the way', "o.status NOT IN ('delivered', 'cancelled')"],
    'delivered' => ['Delivered', "o.status = 'delivered'"],
    'cancelled' => ['Cancelled', "o.status = 'cancelled'"],
];
$show = isset($tabs[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';

// How many orders are in each tab
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS `all`,
                                      SUM(o.status NOT IN ('delivered', 'cancelled')) AS active,
                                      SUM(o.status = 'delivered') AS delivered,
                                      SUM(o.status = 'cancelled') AS cancelled
                               FROM orders o WHERE o.user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// The orders of the open tab: the shops in each (not the ones that said no) and whether it was rated
$stmt = mysqli_prepare($conn, "SELECT o.order_id, o.status, o.total, o.created_at, o.delivered_at,
                                      (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM order_shops os
                                       JOIN shops s ON s.shop_id = os.shop_id
                                       WHERE os.order_id = o.order_id AND (os.status != 'rejected' OR o.status = 'cancelled')) AS shops,
                                      (SELECT COUNT(*) FROM reviews rv WHERE rv.order_id = o.order_id) AS reviewed
                               FROM orders o
                               WHERE o.user_id = ? AND {$tabs[$show][1]}
                               ORDER BY o.order_id DESC LIMIT 50");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// The items of those orders, to show the first few on each card
$items = [];
if ($orders) {
    $ids = implode(',', array_map('intval', array_column($orders, 'order_id')));
    $result = mysqli_query($conn, "SELECT order_id, name, unit, quantity FROM order_items WHERE order_id IN ($ids) ORDER BY order_item_id");
    while ($item = mysqli_fetch_assoc($result)) {
        $items[$item['order_id']][] = $item;
    }
}

// "2 × Milk, Tomato 500 g and 3 more"
function itemsText($items)
{
    $names = [];
    foreach (array_slice($items, 0, 3) as $item) {
        $names[] = ($item['quantity'] > 1 ? $item['quantity'] . ' × ' : '') . $item['name'] . ' (' . $item['unit'] . ')';
    }
    $more = count($items) - 3;

    return implode(', ', $names) . ($more > 0 ? ' and ' . $more . ' more' : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My orders - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body narrow">
        <h1 class="page-title">My orders</h1>
        <p class="page-sub">Track an order, rate it after it comes, or order the same things again.</p>

        <?= showFlash() ?>

        <nav class="chips">
            <?php foreach ($tabs as $key => [$label]): ?>
                <a href="orders.php?show=<?= $key ?>" class="chip <?= $show === $key ? 'active' : '' ?>">
                    <?= $label ?> <span class="chip-count"><?= (int) $counts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$orders): ?>
            <div class="box empty-cart">
                <p><?= $counts['all'] ? 'No orders here.' : 'You have not ordered anything yet.' ?></p>
                <a href="index.php" class="btn btn-green">Start shopping</a>
            </div>
        <?php endif; ?>

        <div class="order-cards">
            <?php foreach ($orders as $order): ?>
                <?php $active = !in_array($order['status'], ['delivered', 'cancelled']); ?>
                <article class="box order-card <?= $active ? 'active' : '' ?>">
                    <div class="order-card-head">
                        <div>
                            <h2><a href="order.php?id=<?= $order['order_id'] ?>">Order #<?= $order['order_id'] ?></a></h2>
                            <p class="muted">
                                <?= date('j M Y, g:i a', strtotime($order['created_at'])) ?>
                                <?php if ($order['shops']): ?>
                                    · <?= htmlspecialchars($order['shops']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?= orderStatus($order['status']) ?>
                    </div>

                    <p class="order-card-items"><?= htmlspecialchars(itemsText($items[$order['order_id']] ?? [])) ?></p>

                    <div class="order-card-foot">
                        <strong><?= money($order['total']) ?></strong>

                        <div class="order-card-buttons">
                            <?php if ($order['status'] === 'delivered' && !$order['reviewed']): ?>
                                <a href="order.php?id=<?= $order['order_id'] ?>#review" class="btn btn-outline">★ Rate it</a>
                            <?php endif; ?>
                            <?php if (!$active): ?>
                                <form method="post" action="orders.php">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                    <button type="submit" name="action" value="reorder" class="btn btn-outline">Order again</button>
                                </form>
                            <?php endif; ?>
                            <a href="order.php?id=<?= $order['order_id'] ?>" class="btn btn-green"><?= $active ? 'Track order' : 'See order' ?></a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (count($orders) === 50): ?>
            <p class="note center">Showing your 50 newest orders.</p>
        <?php endif; ?>
    </main>

    <?php $navTab = 'orders'; include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
