<?php
// One shop's page: its details and all its products, grouped by category.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

$shopId = (int) ($_GET['id'] ?? 0);
$stmt = mysqli_prepare($conn, 'SELECT * FROM shops WHERE shop_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$shop = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$shop) {
    flash('That shop was not found.', 'error');
    header('Location: index.php');
    exit;
}

// Products of this shop, grouped by category in the order of CATEGORIES
$stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE shop_id = ? ORDER BY name');
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$groups = array_fill_keys(CATEGORIES, []);
while ($product = mysqli_fetch_assoc($result)) {
    $product['is_open'] = $shop['is_open'];
    $groups[$product['category']][] = $product;
}
$groups = array_filter($groups);

$back = 'shop.php?id=' . $shopId;
$minutes = round(15 + $shop['distance_km'] * 6);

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
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="index.php" class="back-link">← All shops</a>

        <?= showFlash() ?>

        <section class="shop-head">
            <?php if ($shop['photo'] && file_exists(dirname(__DIR__) . '/' . $shop['photo'])): ?>
                <img src="<?= BASE_URL . htmlspecialchars($shop['photo']) ?>" alt="" class="shop-head-photo">
            <?php else: ?>
                <span class="shop-head-photo initials"><?= htmlspecialchars($initials) ?></span>
            <?php endif; ?>

            <div>
                <h1><?= htmlspecialchars($shop['name']) ?></h1>
                <p class="np"><?= htmlspecialchars($shop['name_np'] ?? '') ?></p>
                <p class="shop-meta">
                    <?php if ($shop['is_open']): ?>
                        <span class="meta-time">● Open now</span>
                    <?php else: ?>
                        <span class="meta-closed">Closed now</span>
                    <?php endif; ?>
                    <?php if ($shop['distance_km'] !== null): ?>
                        <span class="meta-km"><?= $shop['distance_km'] ?> km away</span>
                        <span class="meta-km">About <?= $minutes ?> min</span>
                    <?php endif; ?>
                    <?php if ($shop['address']): ?>
                        <span class="meta-km"><?= htmlspecialchars($shop['address']) ?></span>
                    <?php endif; ?>
                </p>
            </div>
        </section>

        <?php if (!$shop['is_open']): ?>
            <p class="msg error">This shop is closed right now. You can look at the products, but you can't order until it opens.</p>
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

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= BASE_URL ?>js/weight.js"></script>
</body>
</html>
