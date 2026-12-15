<?php
// Admin: every order, in tabs. "Live" shows the orders that are not finished and loads again every minute.
// Search by order number, customer name or phone. Click an order to see it (and cancel it, before the rider collects).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');
sendOffers($conn);

$tabs = [
    'live'      => ['Live', "o.status IN ('placed', 'preparing', 'ready', 'picked_up')"],
    'no_rider'  => ['Waiting for a rider', "o.rider_id IS NULL AND o.status IN ('preparing', 'ready')"],
    'delivered' => ['Delivered', "o.status = 'delivered'"],
    'cancelled' => ['Cancelled', "o.status = 'cancelled'"],
    'all'       => ['All', '1 = 1'],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'live';
$search = trim($_GET['q'] ?? '');

// How many orders are in each tab (the WHERE parts come from the list above, not from the user)
$counts = [];
foreach ($tabs as $key => [$label, $where]) {
    $counts[$key] = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM orders o WHERE $where"))[0];
}

$sql = "SELECT o.order_id, o.status, o.total, o.discount, o.created_at, o.delivered_at, u.name AS customer, u.phone AS customer_phone, r.name AS rider,
               (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                WHERE os.order_id = o.order_id AND os.status != 'rejected') AS shops
        FROM orders o JOIN users u ON u.user_id = o.user_id LEFT JOIN users r ON r.user_id = o.rider_id
        WHERE {$tabs[$tab][1]}";

if ($search !== '') {
    // "#245" or "245" finds that order; other words look in the customer's name and phone
    $number = (int) ltrim($search, '#');
    $like = '%' . $search . '%';
    $stmt = mysqli_prepare($conn, "$sql AND (o.order_id = ? OR u.name LIKE ? OR u.phone LIKE ? OR o.phone LIKE ?) ORDER BY o.order_id DESC LIMIT 100");
    mysqli_stmt_bind_param($stmt, 'isss', $number, $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
} else {
    $orders = mysqli_fetch_all(mysqli_query($conn, "$sql ORDER BY o.order_id DESC LIMIT 100"), MYSQLI_ASSOC);
}

$page = 'admin/orders.php';
$title = 'Live orders';
$subtitle = 'Every order on QuickKart. Click one to see it, its map and its chat.';
$refresh = $tab === 'live' || $tab === 'no_rider' ? 60 : 0;
include __DIR__ . '/../includes/admin-top.php';
?>
        <nav class="tabs">
            <?php foreach ($tabs as $key => [$label]): ?>
                <a href="orders.php?tab=<?= $key ?>" class="<?= $tab === $key ? 'active' : '' ?>"><?= $label ?> <span><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </nav>

        <form method="get" action="orders.php" class="filter-bar">
            <input type="hidden" name="tab" value="<?= $tab ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Order number, customer name or phone">
            <button type="submit" class="btn btn-green">Search</button>
            <?php if ($search !== ''): ?>
                <a href="orders.php?tab=<?= $tab ?>" class="btn btn-outline">Clear</a>
            <?php endif; ?>
        </form>

        <?php if ($refresh): ?>
            <p class="note">This page loads again every minute.<?php if ($tab === 'no_rider'): ?> To give an order to a rider, use <a href="index.php">Give job on the Overview</a>.<?php endif; ?></p>
        <?php endif; ?>

        <section class="box table-box">
            <?php if (!$orders): ?>
                <p class="empty"><?= $search !== '' ? 'No orders found for "' . htmlspecialchars($search) . '".' : 'No orders here.' ?></p>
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
                                <td>
                                    <?= htmlspecialchars($order['customer']) ?>
                                    <small><?= htmlspecialchars($order['customer_phone'] ?? '') ?></small>
                                </td>
                                <td><?= htmlspecialchars($order['shops'] ?? '—') ?></td>
                                <td><?= $order['rider'] ? htmlspecialchars($order['rider']) : '<span class="muted">None yet</span>' ?></td>
                                <td>
                                    <?= money($order['total']) ?>
                                    <?php if ($order['discount'] > 0): ?><small>Coupon − <?= money($order['discount']) ?></small><?php endif; ?>
                                </td>
                                <td><?= orderStatus($order['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
