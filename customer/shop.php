<?php
// One shop's page: its details, a small map, and all its products grouped by category.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

// A shop that is not on the map yet is not shown to customers
$shopId = (int) ($_GET['id'] ?? 0);
$stmt = mysqli_prepare($conn, 'SELECT s.* FROM shops s WHERE s.shop_id = ? AND ' . SHOP_LIVE_SQL);
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$shop = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$shop) {
    flash('That shop was not found.', 'error');
    header('Location: index.php');
    exit;
}

// How far it is from the customer's spot, and whether it delivers there
[$lat, $lng, $hasSpot] = customerSpot($user);
$shop = addShopInfo($shop, $lat, $lng);
$mapPoints = [
    mapPoint($shop['latitude'], $shop['longitude'], 'S', $shop['name']),
    mapPoint($lat, $lng, 'H', $hasSpot ? 'Your delivery spot' : DEFAULT_PLACE),
];

// Products of this shop, grouped by category in the order of CATEGORIES
$stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE shop_id = ? ORDER BY name');
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$groups = array_fill_keys(CATEGORIES, []);
while ($product = mysqli_fetch_assoc($result)) {
    $product['open_now'] = $shop['open_now'];
    $product['too_far'] = $shop['too_far'];
    $groups[$product['category']][] = $product;
}
$groups = array_filter($groups);

$back = 'shop.php?id=' . $shopId;

// Did the customer save this shop to their favourites? (the heart)
$stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM favourite_shops WHERE user_id = ? AND shop_id = ?');
mysqli_stmt_bind_param($stmt, 'ii', $user['user_id'], $shopId);
mysqli_stmt_execute($stmt);
$favourite = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] > 0;

// The shop's first letters, when it has no photo ("Shrestha Kirana" gives "SK")
$words = explode(' ', $shop['name']);
$initials = strtoupper(substr($words[0], 0, 1) . substr($words[1] ?? '', 0, 1));

// "Dairy & Eggs" gives "cat-dairy-eggs", for the links to each category
function categoryAnchor($name)
{
    return 'cat-' . trim(preg_replace('/[^a-z]+/', '-', strtolower($name)), '-');
}
$cart = loadCart($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($shop['name']) ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="shops.php" class="back-link">← All shops</a>

        <?= showFlash() ?>

        <section class="shop-head">
            <?php if ($shop['photo'] && file_exists(dirname(__DIR__) . '/' . $shop['photo'])): ?>
                <img src="<?= BASE_URL . htmlspecialchars($shop['photo']) ?>" alt="" class="shop-head-photo">
            <?php else: ?>
                <span class="shop-head-photo initials"><?= htmlspecialchars($initials) ?></span>
            <?php endif; ?>

            <div class="shop-head-info">
                <div class="shop-title">
                    <h1><?= htmlspecialchars($shop['name']) ?></h1>
                    <form method="post" action="favourite.php">
                        <?= tokenField() ?>
                        <input type="hidden" name="shop_id" value="<?= $shopId ?>">
                        <input type="hidden" name="back" value="<?= htmlspecialchars($back) ?>">
                        <button type="submit" class="heart-btn <?= $favourite ? 'on' : '' ?>">
                            <?= $favourite ? '♥ Saved' : '♡ Save shop' ?>
                        </button>
                    </form>
                </div>
                <p class="np"><?= htmlspecialchars($shop['name_np'] ?? '') ?></p>
                <p class="shop-meta">
                    <?php if ($shop['open_now']): ?>
                        <span class="meta-time">● Open now</span>
                    <?php else: ?>
                        <span class="meta-closed"><?= closedText($shop) ?></span>
                    <?php endif; ?>
                    <span class="meta-km">Open <?= shopHours($shop) ?></span>
                    <?php $shopStars = shopRating($conn, $shop['shop_id']); ?>
                    <?php if ($shopStars[0] !== null): ?>
                        <span class="meta-km"><?= ratingText($shopStars) ?></span>
                    <?php endif; ?>
                    <span class="meta-km"><?= kmText($shop['distance']) ?> away</span>
                    <?php if (!$shop['too_far']): ?>
                        <span class="meta-km">About <?= deliveryMinutes($shop['distance']) ?> min</span>
                    <?php endif; ?>
                    <?php if ($shop['address']): ?>
                        <span class="meta-km"><?= htmlspecialchars($shop['address']) ?></span>
                    <?php endif; ?>
                </p>
                <p class="note">Delivers up to <?= (float) $shop['delivery_km'] ?> km from the shop.</p>
            </div>

            <div class="map map-show small shop-head-map" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>" data-line="1"></div>
        </section>

        <?php if ($shop['too_far']): ?>
            <p class="msg error">
                This shop delivers up to <?= (float) $shop['delivery_km'] ?> km away, and your delivery spot is <?= kmText($shop['distance']) ?> away, so you can't order from it.
                <a href="location.php?back=<?= rawurlencode('shop.php?id=' . $shopId) ?>">Change your delivery spot</a>
            </p>
        <?php elseif (!$shop['open_now']): ?>
            <p class="msg error">This shop is closed right now (<?= closedText($shop) ?>). You can look at the products, but you can't order until it opens.</p>
        <?php endif; ?>

        <?php if (!$groups): ?>
            <div class="box empty">This shop has not added any products yet.</div>
        <?php else: ?>
            <nav class="chips">
                <?php foreach ($groups as $name => $products): ?>
                    <a href="#<?= categoryAnchor($name) ?>" class="chip">
                        <?= categoryIcon($name) ?> <?= htmlspecialchars($name) ?> <span class="chip-count"><?= count($products) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php foreach ($groups as $name => $products): ?>
                <section class="block" id="<?= categoryAnchor($name) ?>">
                    <h2><?= categoryIcon($name) ?> <?= htmlspecialchars($name) ?></h2>
                    <?php if ($name === 'Vegetables' || $name === 'Fruits'): ?>
                        <p class="block-note">Choose 250 g, 500 g or 1 kg. The price changes with the weight.</p>
                    <?php endif; ?>
                    <div class="product-grid">
                        <?php foreach ($products as $product): ?>
                            <?php include __DIR__ . '/../includes/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../includes/cart-bar.php'; ?>

    <?php $navTab = 'shops'; include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= asset('js/weight.js') ?>"></script>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
