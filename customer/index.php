<?php
// Customer dashboard: search, categories, the current order, buy again and nearby shops (with a map).
// Products come only from shops that deliver to the customer's spot.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$firstName = explode(' ', $user['name'])[0];

// The customer's delivery spot (Tokha-8 until they pick one), and the SQL for "km from the spot to the shop"
[$lat, $lng, $hasSpot] = customerSpot($user);
$distance = distanceSql($lat, $lng);

$search = trim($_GET['q'] ?? '');
$category = $_GET['category'] ?? '';
if (!in_array($category, CATEGORIES)) {
    $category = '';
}

// This page's address, to come back to after "Add"
$back = 'index.php';
if ($search !== '') {
    $back .= '?q=' . rawurlencode($search);
} elseif ($category !== '') {
    $back .= '?category=' . rawurlencode($category);
}

// Every order that is not finished yet (a customer can have more than one on the way,
// and each has its own delivery code, so each gets its own row)
$stmt = mysqli_prepare($conn, "SELECT order_id, status, total FROM orders
                               WHERE user_id = ? AND status NOT IN ('delivered', 'cancelled')
                               ORDER BY order_id DESC");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$currentOrders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Products and shops to show.
// $productSql gives products from shops that deliver to the customer's spot; each page part adds "AND ...".
$products = [];
$productSql = 'SELECT p.*, s.name AS shop_name, ' . OPEN_NOW_SQL . " AS open_now FROM products p JOIN shops s ON s.shop_id = p.shop_id
               WHERE " . SHOP_LIVE_SQL . " AND $distance <= s.delivery_km";
// Shops: those that deliver to the customer first, then the others, nearest first
$shopSql = 'SELECT s.* FROM shops s WHERE ' . SHOP_LIVE_SQL;
$shopOrder = " ORDER BY $distance > s.delivery_km, $distance";

if ($search !== '') {
    $like = '%' . $search . '%';

    // The name in English or Nepali, or the barcode number on the packet
    $stmt = mysqli_prepare($conn, "$productSql AND (p.name LIKE ? OR p.name_np LIKE ? OR p.barcode = ?) ORDER BY " . OUT_OF_STOCK_SQL . ", $distance, p.name LIMIT 24");
    mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $search);
    mysqli_stmt_execute($stmt);
    $products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    $stmt = mysqli_prepare($conn, "$shopSql AND (s.name LIKE ? OR s.name_np LIKE ?) $shopOrder");
    mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
    mysqli_stmt_execute($stmt);
    $shops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
} else {
    if ($category !== '') {
        $stmt = mysqli_prepare($conn, "$productSql AND p.category = ? ORDER BY " . OUT_OF_STOCK_SQL . ", $distance, p.name");
        mysqli_stmt_bind_param($stmt, 's', $category);
        mysqli_stmt_execute($stmt);
        $products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    }

    $shops = mysqli_fetch_all(mysqli_query($conn, $shopSql . $shopOrder), MYSQLI_ASSOC);
}

// Distance, "too far" and "open now" for each shop card
foreach ($shops as $i => $shop) {
    $shops[$i] = addShopInfo($shop, $lat, $lng);
}

// "Buy again": products from orders that were delivered to this customer
$stmt = mysqli_prepare($conn, "$productSql AND p.product_id IN (
                                   SELECT i.product_id FROM order_items i JOIN orders o ON o.order_id = i.order_id
                                   WHERE o.user_id = ? AND o.status = 'delivered')
                               ORDER BY p.name LIMIT 8");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$buyAgain = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Fresh vegetables and fruits (sold by weight) from shops that are open now, nearest shop first
$fresh = [];
if ($search === '' && $category === '') {
    $fresh = mysqli_fetch_all(mysqli_query($conn, "$productSql AND p.by_weight = 1 AND " . OPEN_NOW_SQL . " AND NOT (" . OUT_OF_STOCK_SQL . ")
                                                   ORDER BY $distance, p.name LIMIT 8"), MYSQLI_ASSOC);
}

// The map next to the shop list (js/map.js, "shops near you"): the customer's spot, and each shop
// with what the map shows: open or closed, does it deliver here, how far, and how far it delivers
$mapYou = ['lat' => (float) $lat, 'lng' => (float) $lng, 'label' => $hasSpot ? 'Your delivery spot' : DEFAULT_PLACE . ' (set your spot)'];
$mapShops = [];
$deliverCount = 0;
$openCount = 0;
foreach ($shops as $i => $shop) {
    [$shops[$i]['stars'], $shops[$i]['star_count']] = shopRating($conn, $shop['shop_id']);

    $words = explode(' ', $shop['name']);
    $mapShops[] = [
        'id'       => (int) $shop['shop_id'],
        'name'     => $shop['name'],
        'initials' => mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1] ?? '', 0, 1)),
        'lat'      => (float) $shop['latitude'],
        'lng'      => (float) $shop['longitude'],
        'km'       => kmText($shop['distance']),
        'minutes'  => deliveryMinutes($shop['distance']),
        'radius'   => (float) $shop['delivery_km'],
        'open'     => (bool) $shop['open_now'],
        'delivers' => !$shop['too_far'],
        'link'     => 'shop.php?id=' . $shop['shop_id'],
    ];

    if (!$shop['too_far']) {
        $deliverCount++;
        if ($shop['open_now']) {
            $openCount++;
        }
    }
}

// The list next to the map shows the 6 nearest shops; the map shows all of them
const NEAR_LIST = 6;

$cart = loadCart($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shops - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <section class="welcome">
        <div class="container">
            <p class="deliver-to">
                Delivering to <strong><?= $hasSpot ? htmlspecialchars($user['address'] ?: 'your pin on the map') : DEFAULT_PLACE ?></strong>
                <a href="location.php"><?= $hasSpot ? 'Change' : 'Set your spot' ?></a>
            </p>
            <h1>Namaste, <?= htmlspecialchars($firstName) ?></h1>
            <p class="nepali">आज के चाहियो?</p>

            <form method="get" action="index.php" class="search">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search items, shops or barcode">
                <button type="submit" class="btn btn-green">Search</button>
            </form>

            <div class="perks">
                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="5.5" cy="17" r="3.5"/><circle cx="18.5" cy="17" r="3.5"/><path d="M5.5 17L9 10h6l3.5 7"/><path d="M9 10l3 7"/><path d="M15 10l-1.5-4H16"/></svg>
                    Free delivery from <?= money(FREE_DELIVERY_FROM) ?>
                </span>
                <span>
                    <img src="<?= BASE_URL ?>images/groceries/carrot.webp" alt="">
                    Vegetables &amp; fruits by weight
                </span>
                <span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
                    Cash on delivery
                </span>
            </div>
        </div>
    </section>

    <main class="container page-body">
        <?= showFlash() ?>

        <?php if (!$hasSpot): ?>
            <p class="msg spot-msg">
                You see shops near <?= DEFAULT_PLACE ?> now.
                <a href="location.php">Put your home on the map</a> to see the shops that deliver to you.
            </p>
        <?php endif; ?>

        <?php foreach ($currentOrders as $currentOrder): ?>
            <a href="order.php?id=<?= $currentOrder['order_id'] ?>" class="order-banner">
                <span>
                    <strong>Order #<?= $currentOrder['order_id'] ?></strong>
                    <?= orderStatus($currentOrder['status']) ?>
                    <span class="muted"><?= money($currentOrder['total']) ?></span>
                </span>
                <span>Track order →</span>
            </a>
        <?php endforeach; ?>

        <!-- Categories -->
        <nav class="chips">
            <a href="index.php" class="chip <?= $category === '' && $search === '' ? 'active' : '' ?>">All</a>
            <?php foreach (CATEGORIES as $name): ?>
                <a href="index.php?category=<?= rawurlencode($name) ?>" class="chip <?= $category === $name ? 'active' : '' ?>"><?= categoryIcon($name) ?> <?= htmlspecialchars($name) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($search !== '' || $category !== ''): ?>
            <section class="block">
                <h2>
                    <?= $search !== '' ? 'Results for "' . htmlspecialchars($search) . '"' : htmlspecialchars($category) ?>
                    <a href="index.php" class="clear-link">Clear</a>
                </h2>

                <?php if (!$products): ?>
                    <div class="box empty">No products found. Try another word, like "rice" or "चामल".</div>
                <?php else: ?>
                    <div class="product-grid">
                        <?php foreach ($products as $product): ?>
                            <?php include __DIR__ . '/../includes/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <?php if ($buyAgain): ?>
                <section class="block">
                    <h2>Buy again</h2>
                    <div class="product-grid">
                        <?php foreach ($buyAgain as $product): ?>
                            <?php include __DIR__ . '/../includes/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($fresh): ?>
                <section class="block">
                    <h2>
                        <?= categoryIcon('Vegetables') ?> Fresh vegetables &amp; fruits
                        <a href="index.php?category=Vegetables" class="clear-link">See all</a>
                    </h2>
                    <p class="block-note">Buy just what you need: 250 g, 500 g or 1 kg. The price changes with the weight.</p>
                    <div class="product-grid">
                        <?php foreach ($fresh as $product): ?>
                            <?php include __DIR__ . '/../includes/product-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($category === '' && ($search === '' || $shops)): ?>
            <section class="block" id="shops">
                <?php if ($search !== ''): ?>
                    <!-- Shops whose name matches the search -->
                    <h2>Shops</h2>
                    <div class="shops">
                        <?php foreach ($shops as $i => $shop): ?>
                            <?php include __DIR__ . '/../includes/shop-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="near-head">
                        <div>
                            <h2>Kirana shops near you</h2>
                            <?php if ($shops): ?>
                                <p class="block-note">
                                    <?= $deliverCount ?> deliver<?= $deliverCount === 1 ? 's' : '' ?> to you · <?= $openCount ?> open now
                                </p>
                            <?php endif; ?>
                        </div>
                        <?php if ($shops): ?>
                            <a href="shops.php" class="clear-link">See all shops →</a>
                        <?php endif; ?>
                    </div>

                    <?php if (!$shops): ?>
                        <div class="box empty">No shops on QuickKart yet. Please check again soon.</div>
                    <?php else: ?>
                        <!-- The list on the left, the map on the right (the map comes first on a phone) -->
                        <div class="near">
                            <div class="near-list">
                                <?php foreach (array_slice($shops, 0, NEAR_LIST) as $i => $shop): ?>
                                    <?php include __DIR__ . '/../includes/shop-card.php'; ?>
                                <?php endforeach; ?>
                                <?php if (count($shops) > NEAR_LIST): ?>
                                    <a href="shops.php" class="btn btn-outline near-more">See all <?= count($shops) ?> shops</a>
                                <?php endif; ?>
                            </div>

                            <div class="near-map-wrap">
                                <div class="map map-near" data-you="<?= htmlspecialchars(json_encode($mapYou)) ?>" data-shops="<?= htmlspecialchars(json_encode($mapShops)) ?>"></div>
                                <p class="near-spot">
                                    <span><?= $hasSpot ? htmlspecialchars($user['address'] ?: 'Your pin on the map') : DEFAULT_PLACE ?></span>
                                    <a href="location.php"><?= $hasSpot ? 'Change' : 'Set your spot' ?></a>
                                </p>
                                <button type="button" class="near-all">Show all</button>
                                <p class="near-key">
                                    <span class="key-you">You</span>
                                    <span class="key-open">Open</span>
                                    <span class="key-closed">Closed</span>
                                    <span class="key-far">Too far</span>
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../includes/cart-bar.php'; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= asset('js/weight.js') ?>"></script>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
