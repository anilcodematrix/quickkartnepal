<?php
// One product: a big photo, price, stock, the Add button, the shop that sells it,
// products people bought with it, and the same product in other shops (cheapest first).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

$productId = (int) ($_GET['id'] ?? 0);
$stmt = mysqli_prepare($conn, 'SELECT p.*, s.name AS shop_name, s.name_np AS shop_name_np, s.address AS shop_address, s.photo AS shop_photo,
                                      s.status, s.latitude, s.longitude, s.delivery_km, s.is_open, s.open_time, s.close_time
                               FROM products p JOIN shops s ON s.shop_id = p.shop_id
                               WHERE p.product_id = ? AND ' . SHOP_LIVE_SQL);
mysqli_stmt_bind_param($stmt, 'i', $productId);
mysqli_stmt_execute($stmt);
$product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$product) {
    flash('That product was not found.', 'error');
    header('Location: index.php');
    exit;
}

// The shop: how far, whether it delivers here, and whether it is open (the Add button needs open_now and too_far)
[$lat, $lng, $hasSpot] = customerSpot($user);
$product = addShopInfo($product, $lat, $lng);
$shopStars = shopRating($conn, $product['shop_id']);
$back = 'product.php?id=' . $productId;
$distance = distanceSql($lat, $lng);

// Other products, from shops that deliver to the customer, for the two lists below
$productSql = 'SELECT p.*, s.name AS shop_name, ' . OPEN_NOW_SQL . " AS open_now FROM products p JOIN shops s ON s.shop_id = p.shop_id
               WHERE " . SHOP_LIVE_SQL . " AND $distance <= s.delivery_km AND p.product_id != ?";

// "Often bought together": products that were in the same orders as this one, the most common first
$stmt = mysqli_prepare($conn, "$productSql AND p.product_id IN (
                                   SELECT other.product_id FROM order_items mine
                                   JOIN order_items other ON other.order_id = mine.order_id AND other.product_id != mine.product_id
                                   WHERE mine.product_id = ?)
                               ORDER BY (SELECT COUNT(*) FROM order_items mine
                                         JOIN order_items other ON other.order_id = mine.order_id
                                         WHERE mine.product_id = ? AND other.product_id = p.product_id) DESC, p.name
                               LIMIT 4");
mysqli_stmt_bind_param($stmt, 'iii', $productId, $productId, $productId);
mysqli_stmt_execute($stmt);
$together = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
$togetherTitle = 'Often bought together';

// Nobody has bought it yet: show more from the same shop, the same category first
if (!$together) {
    $stmt = mysqli_prepare($conn, "$productSql AND p.shop_id = ? AND NOT (" . OUT_OF_STOCK_SQL . ")
                                   ORDER BY p.category = ? DESC, p.name LIMIT 4");
    mysqli_stmt_bind_param($stmt, 'iis', $productId, $product['shop_id'], $product['category']);
    mysqli_stmt_execute($stmt);
    $together = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    $togetherTitle = 'More from ' . $product['shop_name'];
}

// "Also sold at": the same product name in other shops, cheapest first
$stmt = mysqli_prepare($conn, "SELECT p.product_id, p.price, p.unit, p.by_weight, p.stock, s.shop_id, s.name AS shop_name, $distance AS distance,
                                      " . OPEN_NOW_SQL . " AS open_now, $distance <= s.delivery_km AS delivers
                               FROM products p JOIN shops s ON s.shop_id = p.shop_id
                               WHERE " . SHOP_LIVE_SQL . " AND p.name = ? AND p.shop_id != ?
                               ORDER BY delivers DESC, p.price, distance LIMIT 5");
mysqli_stmt_bind_param($stmt, 'si', $product['name'], $product['shop_id']);
mysqli_stmt_execute($stmt);
$otherShops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$cart = loadCart($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($product['name']) ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="shop.php?id=<?= $product['shop_id'] ?>" class="back-link">← <?= htmlspecialchars($product['shop_name']) ?></a>

        <?= showFlash() ?>

        <section class="product-page">
            <div class="product-big">
                <?= productImage($product, 'product-img big') ?>
            </div>

            <div class="product-about">
                <a href="index.php?category=<?= rawurlencode($product['category']) ?>" class="chip"><?= categoryIcon($product['category']) ?> <?= htmlspecialchars($product['category']) ?></a>
                <h1><?= htmlspecialchars($product['name']) ?></h1>
                <p class="np"><?= htmlspecialchars($product['name_np'] ?? '') ?></p>

                <p class="product-price-big">
                    <?= money($product['price']) ?>
                    <span><?= $product['by_weight'] ? 'per kg' : htmlspecialchars($product['unit']) ?></span>
                </p>

                <p class="shop-meta">
                    <?php if (!inStock($product)): ?>
                        <span class="meta-closed">Out of stock</span>
                    <?php elseif (isLowStock($product)): ?>
                        <span class="meta-few">Only <?= stockText($product) ?> left</span>
                    <?php else: ?>
                        <span class="meta-time">In stock</span>
                    <?php endif; ?>
                    <?php if ($product['by_weight']): ?>
                        <span class="meta-km">Sold by weight: 250 g, 500 g or 1 kg</span>
                    <?php endif; ?>
                </p>

                <!-- The Add button comes back here after adding (#p and the product id) -->
                <div class="buy-box" id="p<?= $productId ?>">
                    <?php if ($product['by_weight']): ?>
                        <?php include __DIR__ . '/../includes/weight-picker.php'; ?>
                    <?php else: ?>
                        <div class="product-bottom">
                            <?php include __DIR__ . '/../includes/cart-buttons.php'; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($product['too_far']): ?>
                    <p class="msg error">
                        <?= htmlspecialchars($product['shop_name']) ?> delivers up to <?= (float) $product['delivery_km'] ?> km away, and your spot is <?= kmText($product['distance']) ?> away.
                        <a href="location.php?back=<?= rawurlencode($back) ?>">Change your delivery spot</a>
                    </p>
                <?php elseif (!$product['open_now']): ?>
                    <p class="msg error"><?= htmlspecialchars($product['shop_name']) ?> is closed right now (<?= closedText($product) ?>).</p>
                <?php endif; ?>

                <!-- The shop that sells it -->
                <a href="shop.php?id=<?= $product['shop_id'] ?>" class="sold-by">
                    <span class="sold-by-label">Sold by</span>
                    <strong><?= htmlspecialchars($product['shop_name']) ?></strong>
                    <span class="shop-meta">
                        <?php if ($product['open_now']): ?>
                            <span class="meta-time">● Open now</span>
                        <?php else: ?>
                            <span class="meta-closed"><?= closedText($product) ?></span>
                        <?php endif; ?>
                        <span class="meta-km"><?= kmText($product['distance']) ?> away</span>
                        <?php if (!$product['too_far']): ?>
                            <span class="meta-km">About <?= deliveryMinutes($product['distance']) ?> min</span>
                        <?php endif; ?>
                        <?php if ($shopStars[0] !== null): ?>
                            <span class="meta-stars"><?= ratingText($shopStars) ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            </div>
        </section>

        <?php if ($otherShops): ?>
            <section class="block">
                <h2>Also sold at</h2>
                <div class="box other-shops">
                    <?php foreach ($otherShops as $other): ?>
                        <a href="product.php?id=<?= $other['product_id'] ?>" class="other-shop">
                            <span>
                                <strong><?= htmlspecialchars($other['shop_name']) ?></strong>
                                <span class="muted">
                                    <?= kmText($other['distance']) ?> away
                                    <?php if (!$other['delivers']): ?>· too far to deliver<?php elseif (!$other['open_now']): ?>· closed now<?php elseif (!inStock($other)): ?>· out of stock<?php endif; ?>
                                </span>
                            </span>
                            <strong><?= money($other['price']) ?> <span class="muted"><?= $other['by_weight'] ? 'per kg' : htmlspecialchars($other['unit']) ?></span></strong>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($together): ?>
            <section class="block">
                <h2><?= htmlspecialchars($togetherTitle) ?></h2>
                <div class="product-grid">
                    <?php foreach ($together as $product): ?>
                        <?php include __DIR__ . '/../includes/product-card.php'; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../includes/cart-bar.php'; ?>

    <?php $navTab = 'shops'; include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= asset('js/weight.js') ?>"></script>
</body>
</html>
