<?php
// Customer dashboard: search, categories, the current order, buy again and nearby shops.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$firstName = explode(' ', $user['name'])[0];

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

// The latest order that is not finished yet
$stmt = mysqli_prepare($conn, "SELECT order_id, status, total FROM orders
                               WHERE user_id = ? AND status NOT IN ('delivered', 'cancelled')
                               ORDER BY order_id DESC LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$currentOrder = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// Products and shops to show
$products = [];
$productSql = 'SELECT p.*, s.name AS shop_name, s.is_open FROM products p JOIN shops s ON s.shop_id = p.shop_id';

if ($search !== '') {
    $like = '%' . $search . '%';

    $stmt = mysqli_prepare($conn, "$productSql WHERE p.name LIKE ? OR p.name_np LIKE ? ORDER BY " . OUT_OF_STOCK_SQL . ", s.distance_km, p.name LIMIT 24");
    mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
    mysqli_stmt_execute($stmt);
    $products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    $stmt = mysqli_prepare($conn, 'SELECT * FROM shops WHERE name LIKE ? OR name_np LIKE ? ORDER BY distance_km');
    mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
    mysqli_stmt_execute($stmt);
    $shops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
} else {
    if ($category !== '') {
        $stmt = mysqli_prepare($conn, "$productSql WHERE p.category = ? ORDER BY " . OUT_OF_STOCK_SQL . ", s.distance_km, p.name");
        mysqli_stmt_bind_param($stmt, 's', $category);
        mysqli_stmt_execute($stmt);
        $products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    }

    $shops = mysqli_fetch_all(mysqli_query($conn, 'SELECT * FROM shops ORDER BY distance_km'), MYSQLI_ASSOC);
}

// "Buy again": products from orders that were delivered to this customer
$stmt = mysqli_prepare($conn, "$productSql WHERE p.product_id IN (
                                   SELECT i.product_id FROM order_items i JOIN orders o ON o.order_id = i.order_id
                                   WHERE o.user_id = ? AND o.status = 'delivered')
                               ORDER BY p.name LIMIT 8");
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$buyAgain = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Fresh vegetables and fruits (sold by weight) from open shops, nearest shop first
$fresh = [];
if ($search === '' && $category === '') {
    $fresh = mysqli_fetch_all(mysqli_query($conn, "$productSql WHERE p.by_weight = 1 AND s.is_open = 1 AND NOT (" . OUT_OF_STOCK_SQL . ")
                                                   ORDER BY s.distance_km, p.name LIMIT 8"), MYSQLI_ASSOC);
}

$cart = loadCart($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shops - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <section class="welcome">
        <div class="container">
            <p class="deliver-to">Delivering to <strong><?= htmlspecialchars($user['address'] ?: 'Tokha-8, Kathmandu') ?></strong></p>
            <h1>Namaste, <?= htmlspecialchars($firstName) ?></h1>
            <p class="nepali">आज के चाहियो?</p>

            <form method="get" action="index.php" class="search">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search for rice, milk, eggs or a shop">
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

        <?php if ($currentOrder): ?>
            <a href="order.php?id=<?= $currentOrder['order_id'] ?>" class="order-banner">
                <span>
                    <strong>Order #<?= $currentOrder['order_id'] ?></strong>
                    <?= orderStatus($currentOrder['status']) ?>
                    <span class="muted"><?= money($currentOrder['total']) ?></span>
                </span>
                <span>Track order →</span>
            </a>
        <?php endif; ?>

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
                <h2><?= $search !== '' ? 'Shops' : 'Kirana shops near Tokha' ?></h2>
                <?php if (!$shops): ?>
                    <div class="box empty">No shops on QuickKart yet. Please check again soon.</div>
                <?php else: ?>
                    <div class="shops">
                        <?php foreach ($shops as $i => $shop): ?>
                            <?php include __DIR__ . '/../includes/shop-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../includes/cart-bar.php'; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= BASE_URL ?>js/weight.js"></script>
</body>
</html>
