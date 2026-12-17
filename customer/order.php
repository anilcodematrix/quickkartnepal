<?php
// One order: where it is now (with a map), the delivery code, the rider, and what was bought from each shop.
// The customer sees their own orders. The admin can see every order.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, ['customer', 'admin']);
$isAdmin = $user['role'] === 'admin';
$orderId = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, 'SELECT o.*, u.name AS customer_name FROM orders o JOIN users u ON u.user_id = o.user_id WHERE o.order_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$order || (!$isAdmin && $order['user_id'] !== $user['user_id'])) {
    flash('That order was not found.', 'error');
    header('Location: ' . BASE_URL . 'account/dashboard.php');
    exit;
}

// ---------- Cancel the order ----------
// The customer can cancel until a shop accepts it. The admin can cancel until the rider collects from a shop.
$stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM order_shops WHERE order_id = ? AND picked_up_at IS NOT NULL');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$collected = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] > 0;
$canCancel = $order['status'] === 'placed' || ($isAdmin && in_array($order['status'], ['preparing', 'ready']) && !$collected);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!tokenOk() || !$canCancel) {
        flash('This order can no longer be cancelled.', 'error');
    } else {
        mysqli_begin_transaction($conn);

        $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'cancelled', rider_latitude = NULL, rider_longitude = NULL, rider_seen_at = NULL
                                       WHERE order_id = ? AND status = ?");
        mysqli_stmt_bind_param($stmt, 'is', $orderId, $order['status']);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) === 1) {
            // Put the stock back. Shops that said no have already got theirs back.
            $stmt = mysqli_prepare($conn, "SELECT shop_id FROM order_shops WHERE order_id = ? AND status != 'rejected'");
            mysqli_stmt_bind_param($stmt, 'i', $orderId);
            mysqli_stmt_execute($stmt);
            foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $part) {
                returnStock($conn, $orderId, $part['shop_id']);
            }
            if ($isAdmin) {
                auditLog($conn, $user['user_id'], 'order cancelled', 'Order #' . $orderId . ' (was ' . $order['status'] . ')');
                notifyCustomer($conn, $orderId, 'QuickKart cancelled order #' . $orderId . '. You pay nothing.');
            }
            flash('The order was cancelled.');
        } else {
            flash('This order can no longer be cancelled.', 'error');
        }

        mysqli_commit($conn);
    }

    header('Location: order.php?id=' . $orderId);
    exit;
}

// ---------- Rate a delivered order (once) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    $riderStars = (int) ($_POST['rider_stars'] ?? 0);
    $shopStars = (int) ($_POST['shop_stars'] ?? 0);
    $tags = array_values(array_intersect(REVIEW_TAGS, (array) ($_POST['tags'] ?? [])));
    $comment = trim($_POST['comment'] ?? '');

    if (!tokenOk() || $isAdmin || $order['status'] !== 'delivered') {
        flash('Only the customer can rate a delivered order.', 'error');
    } elseif ($riderStars < 1 || $riderStars > 5 || $shopStars < 1 || $shopStars > 5) {
        flash('Please give stars to the rider and to the shop.', 'error');
    } elseif (mb_strlen($comment) > 300) {
        flash('Please keep the comment under 300 letters.', 'error');
    } else {
        $tagText = $tags ? implode(',', $tags) : null;
        $commentText = $comment === '' ? null : $comment;
        $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO reviews (order_id, rider_stars, shop_stars, tags, comment) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'iiiss', $orderId, $riderStars, $shopStars, $tagText, $commentText);
        mysqli_stmt_execute($stmt);
        flash(mysqli_stmt_affected_rows($stmt) === 1 ? 'Thank you for your review!' : 'You have rated this order already.');
    }

    header('Location: order.php?id=' . $orderId . '#review');
    exit;
}

// ---------- Details ----------
$stmt = mysqli_prepare($conn, 'SELECT os.*, s.name, s.name_np, s.phone AS shop_phone, s.latitude, s.longitude FROM order_shops os
                               JOIN shops s ON s.shop_id = os.shop_id WHERE os.order_id = ? ORDER BY s.name');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$parts = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$stmt = mysqli_prepare($conn, 'SELECT * FROM order_items WHERE order_id = ? ORDER BY name');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$items = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $item) {
    $items[$item['shop_id']][] = $item;
}

$rider = null;
if ($order['rider_id']) {
    $stmt = mysqli_prepare($conn, 'SELECT u.name, u.phone, u.photo, r.vehicle, r.vehicle_number FROM users u
                                   LEFT JOIN riders r ON r.user_id = u.user_id WHERE u.user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $order['rider_id']);
    mysqli_stmt_execute($stmt);
    $rider = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $riderRating = riderRating($conn, $order['rider_id']);
}

// The chat with the rider, and the review (once the order is delivered)
$stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM messages WHERE order_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$chatMessages = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
$unread = $isAdmin ? 0 : unreadMessages($conn, $orderId, $user['user_id']);

// Did a rider take the job and give it back? (Then a new rider is being found.)
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM job_offers WHERE order_id = ? AND status = 'cancelled'");
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$riderGaveBack = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] > 0;

// The customer is looking at this order now, so its news under the bell is not new any more
if (!$isAdmin) {
    $stmt = mysqli_prepare($conn, 'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND order_id = ? AND read_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'ii', $user['user_id'], $orderId);
    mysqli_stmt_execute($stmt);
}

$stmt = mysqli_prepare($conn, 'SELECT * FROM reviews WHERE order_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$review = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// The steps of the timeline, and how far the order has got
$steps = ['placed' => 'Order placed', 'preparing' => 'Shops packing', 'ready' => 'Ready for pickup', 'picked_up' => 'On the way', 'delivered' => 'Delivered'];
$reached = array_search($order['status'], array_keys($steps));
if ($order['status'] === 'delivered') {
    $reached = count($steps);   // every step has a tick
}
$active = !in_array($order['status'], ['delivered', 'cancelled']);

// The map: each shop, the delivery spot, and the rider (only while the rider shares their location).
// Orders placed before the map was added have no delivery spot, so they have no map.
$mapPoints = [];
$riderNear = null;   // km from the rider to the delivery spot
$arrivingIn = 0;     // minutes
if ($order['latitude'] !== null) {
    foreach ($parts as $part) {
        if ($part['status'] !== 'rejected' && $part['latitude'] !== null) {
            $mapPoints[] = mapPoint($part['latitude'], $part['longitude'], 'S', $part['name']);
        }
    }
    $mapPoints[] = mapPoint($order['latitude'], $order['longitude'], 'H', 'Delivery spot');

    if ($active && riderSpotFresh($order)) {
        $mapPoints[] = mapPoint($order['rider_latitude'], $order['rider_longitude'], 'R', 'Rider');
        // A bike in town goes about 20 km an hour: 3 minutes for each km, plus 2 minutes to park and come to the door
        $riderNear = distanceKm($order['rider_latitude'], $order['rider_longitude'], $order['latitude'], $order['longitude']);
        $arrivingIn = (int) round($riderNear * 3) + 2;
    }
}

require_once __DIR__ . '/../includes/avatar.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($active): ?>
        <!-- Load the page again every 30 seconds, to show the newest status -->
        <meta http-equiv="refresh" content="30">
    <?php endif; ?>
    <title>Order #<?= $orderId ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="<?= $isAdmin ? BASE_URL . 'admin/orders.php' : BASE_URL . 'customer/orders.php' ?>" class="back-link">← <?= $isAdmin ? 'All orders' : 'My orders' ?></a>

        <?= showFlash() ?>

        <div class="order-head">
            <div>
                <h1 class="page-title">Order #<?= $orderId ?></h1>
                <p class="page-sub">
                    Placed on <?= date('j M Y, g:i a', strtotime($order['created_at'])) ?>
                    <?php if ($isAdmin): ?>
                        by <?= htmlspecialchars($order['customer_name']) ?>
                    <?php endif; ?>
                </p>
            </div>
            <?= orderStatus($order['status']) ?>
        </div>

        <div class="cart-grid">
            <div>
                <section class="box">
                    <?php if ($order['status'] === 'cancelled'): ?>
                        <p class="msg error">This order was cancelled. You were not charged.</p>
                    <?php else: ?>
                        <ol class="timeline">
                            <?php foreach (array_values($steps) as $n => $label): ?>
                                <li class="<?= $n < $reached ? 'done' : ($n === $reached ? 'now' : '') ?>"><?= $label ?></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <?php if ($mapPoints): ?>
                        <?php if ($riderNear !== null && $order['status'] === 'picked_up'): ?>
                            <p class="arriving">Arriving in about <?= $arrivingIn ?> min <span class="muted">· the rider is <?= kmText($riderNear) ?> away</span></p>
                        <?php elseif ($riderNear !== null): ?>
                            <p class="arriving">The rider is on the way to the <?= count($parts) > 1 ? 'shops' : 'shop' ?></p>
                        <?php endif; ?>
                        <div class="map map-show order-map" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>" data-line="1"></div>
                        <p class="map-key">
                            <span>Shop</span><span class="key-home">Delivery spot</span>
                            <?php if ($riderNear !== null): ?><span class="key-rider">Rider (updates every 30 seconds)</span><?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($active && !$isAdmin): ?>
                        <div class="code-box">
                            <span>Delivery code for order #<?= $orderId ?></span>
                            <strong><?= htmlspecialchars($order['delivery_code']) ?></strong>
                            <small>Tell this code to the rider who brings order #<?= $orderId ?>. Each order has its own code.</small>
                        </div>
                    <?php endif; ?>

                    <?php if ($rider): ?>
                        <div class="rider-card">
                            <?php showAvatar($rider['name'], $rider['photo']); ?>
                            <div>
                                <strong><?= htmlspecialchars($rider['name']) ?></strong>
                                <span class="muted">Your rider<?= $rider['vehicle'] ? ' · ' . htmlspecialchars(vehicleText($rider)) : '' ?></span>
                                <span class="rider-rating"><?= ratingText($riderRating) ?></span>
                            </div>
                            <?php if (($active && !$isAdmin) || $chatMessages): ?>
                            <div class="contact-buttons">
                                <?php if ($rider['phone'] && $active && !$isAdmin): ?>
                                    <a href="tel:<?= htmlspecialchars($rider['phone']) ?>" class="btn btn-outline">Call</a>
                                <?php endif; ?>
                                <?php if (($active && !$isAdmin) || $chatMessages): ?>
                                    <a href="<?= BASE_URL ?>account/chat.php?order=<?= $orderId ?>" class="btn btn-outline">
                                        <?= $active && !$isAdmin ? 'Chat' : 'See chat' ?><?php if ($unread): ?> <span class="chat-count"><?= $unread ?></span><?php endif; ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($active && $riderGaveBack): ?>
                        <p class="note">Your rider had to give this order back. We are finding another rider for you now.</p>
                    <?php elseif ($active): ?>
                        <p class="note">A rider will be given this order soon.</p>
                    <?php endif; ?>
                </section>

                <?php if ($order['status'] === 'delivered' && ($review || !$isAdmin)): ?>
                    <section class="box review-box" id="review">
                        <?php if ($review): ?>
                            <h2><?= $isAdmin ? 'Customer review' : 'Your review' ?></h2>
                            <p class="bill-line"><span>Rider</span> <span class="stars-text"><?= str_repeat('★', $review['rider_stars']) . str_repeat('☆', 5 - $review['rider_stars']) ?></span></p>
                            <p class="bill-line"><span><?= count($parts) > 1 ? 'Shops' : 'Shop' ?></span> <span class="stars-text"><?= str_repeat('★', $review['shop_stars']) . str_repeat('☆', 5 - $review['shop_stars']) ?></span></p>
                            <?php if ($review['tags']): ?>
                                <div class="review-tags">
                                    <?php foreach (explode(',', $review['tags']) as $tag): ?>
                                        <span class="tag-chip on"><?= htmlspecialchars($tag) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($review['comment']): ?>
                                <p class="review-comment">"<?= htmlspecialchars($review['comment']) ?>"</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <h2>Rate your order</h2>
                            <form method="post" action="order.php?id=<?= $orderId ?>" class="review-form">
                                <?= tokenField() ?>
                                <input type="hidden" name="action" value="review">
                                <?php foreach (['rider_stars' => 'The rider' . ($rider ? ', ' . $rider['name'] : ''), 'shop_stars' => count($parts) > 1 ? 'The shops' : 'The shop'] as $field => $label): ?>
                                    <fieldset class="star-pick">
                                        <legend><?= htmlspecialchars($label) ?></legend>
                                        <?php for ($n = 5; $n >= 1; $n--): ?>
                                            <input type="radio" name="<?= $field ?>" value="<?= $n ?>" id="<?= $field . $n ?>" required>
                                            <label for="<?= $field . $n ?>" title="<?= $n ?> stars">★</label>
                                        <?php endfor; ?>
                                    </fieldset>
                                <?php endforeach; ?>
                                <div class="review-tags">
                                    <?php foreach (REVIEW_TAGS as $n => $tag): ?>
                                        <input type="checkbox" name="tags[]" value="<?= $tag ?>" id="tag<?= $n ?>">
                                        <label for="tag<?= $n ?>" class="tag-chip"><?= $tag ?></label>
                                    <?php endforeach; ?>
                                </div>
                                <textarea name="comment" maxlength="300" rows="3" placeholder="Anything else? (optional)"></textarea>
                                <button type="submit" class="btn btn-green">Send review</button>
                            </form>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php foreach ($parts as $part): ?>
                    <section class="box cart-shop <?= $part['status'] === 'rejected' ? 'rejected' : '' ?>">
                        <div class="cart-shop-head">
                            <div>
                                <h2><?= htmlspecialchars($part['name']) ?></h2>
                                <p class="np"><?= htmlspecialchars($part['name_np'] ?? '') ?></p>
                            </div>
                            <?php if ($part['picked_up_at'] && $part['status'] !== 'rejected'): ?>
                                <span class="status status-green">Collected by the rider</span>
                            <?php else: ?>
                                <?= shopPartStatus($part['status']) ?>
                            <?php endif; ?>
                        </div>

                        <?php foreach ($items[$part['shop_id']] ?? [] as $item): ?>
                            <p class="bill-line">
                                <span><?= $item['quantity'] ?> × <?= htmlspecialchars($item['name']) ?> <span class="muted">(<?= htmlspecialchars($item['unit']) ?>)</span></span>
                                <span><?= money($item['price'] * $item['quantity']) ?></span>
                            </p>
                        <?php endforeach; ?>

                        <?php if ($part['status'] === 'rejected'): ?>
                            <p class="note">This shop could not give these items, so they are not charged.</p>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>

            <aside>
                <section class="box summary">
                    <h2>Bill</h2>
                    <p class="bill-line"><span>Items</span> <span><?= money($order['subtotal']) ?></span></p>
                    <p class="bill-line"><span>Delivery</span> <span><?= $order['delivery_fee'] ? money($order['delivery_fee']) : 'Free' ?></span></p>
                    <?php if ($order['discount'] > 0): ?>
                        <p class="bill-line discount-line"><span>Coupon</span> <span>− <?= money($order['discount']) ?></span></p>
                    <?php endif; ?>
                    <p class="bill-line bill-total"><span>Total</span> <span><?= money($order['total']) ?></span></p>
                    <p class="note">Cash on delivery<?= $order['status'] === 'delivered' ? ' · Paid' : '' ?></p>
                </section>

                <section class="box summary">
                    <h2>Delivery to</h2>
                    <p class="address"><?= htmlspecialchars($order['address']) ?></p>
                    <p class="muted"><?= htmlspecialchars($order['phone']) ?></p>
                    <?php if ($order['note']): ?>
                        <p class="note">Note: <?= htmlspecialchars($order['note']) ?></p>
                    <?php endif; ?>
                    <?php if ($order['delivered_at']): ?>
                        <p class="note">Delivered on <?= date('j M Y, g:i a', strtotime($order['delivered_at'])) ?></p>
                    <?php endif; ?>
                </section>

                <?php if (!$isAdmin && !$active): ?>
                    <!-- The same items back in the cart (customer/orders.php does it) -->
                    <form method="post" action="orders.php" class="cancel-form">
                        <?= tokenField() ?>
                        <input type="hidden" name="order_id" value="<?= $orderId ?>">
                        <button type="submit" name="action" value="reorder" class="btn btn-green btn-full">Order again</button>
                    </form>
                <?php endif; ?>

                <?php if ($canCancel): ?>
                    <form method="post" action="order.php?id=<?= $orderId ?>" class="cancel-form">
                        <?= tokenField() ?>
                        <button type="submit" name="action" value="cancel" class="btn btn-outline btn-full danger" onclick="return confirm('Cancel this order?')">Cancel order</button>
                    </form>
                <?php endif; ?>
            </aside>
        </div>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

<?php if ($mapPoints): ?>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
<?php endif; ?>
</body>
</html>
