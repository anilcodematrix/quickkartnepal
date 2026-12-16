<?php
// All shops: search by name, show only the open ones, the ones that deliver to me, or my favourites,
// and sort by distance, stars or name. The heart saves a shop to the favourites (favourite.php).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

[$lat, $lng, $hasSpot] = customerSpot($user);
$distance = distanceSql($lat, $lng);

$search = trim($_GET['q'] ?? '');

// The filters, and the SQL each one adds
$filters = [
    'all'        => ['All shops', ''],
    'open'       => ['Open now', ' AND ' . OPEN_NOW_SQL],
    'near'       => ['Delivers to me', " AND $distance <= s.delivery_km"],
    'favourites' => ['Favourites', ' AND f.shop_id IS NOT NULL'],
];
$show = isset($filters[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';

$sorts = [
    'near'   => ['Nearest', "$distance"],
    'rating' => ['Best rated', "stars IS NULL, stars DESC, $distance"],
    'name'   => ['Name', 's.name'],
];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'near';

// Each shop with its stars (reviews the admin hid don't count), its number of products,
// and f.shop_id when the customer saved it
$sql = "SELECT s.*, f.shop_id AS favourite,
               (SELECT AVG(rv.shop_stars) FROM reviews rv JOIN order_shops os ON os.order_id = rv.order_id AND os.status != 'rejected'
                WHERE os.shop_id = s.shop_id AND rv.hidden_at IS NULL) AS stars,
               (SELECT COUNT(*) FROM reviews rv JOIN order_shops os ON os.order_id = rv.order_id AND os.status != 'rejected'
                WHERE os.shop_id = s.shop_id AND rv.hidden_at IS NULL) AS star_count,
               (SELECT COUNT(*) FROM products p WHERE p.shop_id = s.shop_id) AS products
        FROM shops s
        LEFT JOIN favourite_shops f ON f.shop_id = s.shop_id AND f.user_id = ?
        WHERE " . SHOP_LIVE_SQL . $filters[$show][1];
$types = 'i';
$params = [$user['user_id']];

if ($search !== '') {
    $sql .= ' AND (s.name LIKE ? OR s.name_np LIKE ? OR s.address LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY ' . $sorts[$sort][1];

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$shops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

foreach ($shops as $i => $shop) {
    $shops[$i] = addShopInfo($shop, $lat, $lng);
}

// The links keep the other choices: shopsLink(['sort' => 'name']) keeps the filter and the search
function shopsLink($change)
{
    global $show, $sort, $search;
    $query = array_merge(['show' => $show, 'sort' => $sort, 'q' => $search], $change);

    // Leave out the choices that are the same as when the page first opens
    if ($query['show'] === 'all') {
        unset($query['show']);
    }
    if ($query['sort'] === 'near') {
        unset($query['sort']);
    }
    if ($query['q'] === '') {
        unset($query['q']);
    }

    return 'shops.php' . ($query ? '?' . http_build_query($query) : '');
}

$back = shopsLink([]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All shops - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <h1 class="page-title">Kirana shops</h1>
        <p class="page-sub">
            Distances are from <?= $hasSpot ? 'your delivery spot' : DEFAULT_PLACE ?>.
            <a href="location.php?back=shops.php"><?= $hasSpot ? 'Change' : 'Set your spot' ?></a>
        </p>

        <?= showFlash() ?>

        <form method="get" action="shops.php" class="search shops-search">
            <input type="hidden" name="show" value="<?= $show ?>">
            <input type="hidden" name="sort" value="<?= $sort ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search a shop by name or place">
            <button type="submit" class="btn btn-green">Search</button>
        </form>

        <div class="shops-tools">
            <nav class="chips">
                <?php foreach ($filters as $key => [$label]): ?>
                    <a href="<?= htmlspecialchars(shopsLink(['show' => $key])) ?>" class="chip <?= $show === $key ? 'active' : '' ?>">
                        <?= $key === 'favourites' ? '♥ ' : '' ?><?= $label ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <p class="sort-links">
                Sort:
                <?php foreach ($sorts as $key => [$label]): ?>
                    <a href="<?= htmlspecialchars(shopsLink(['sort' => $key])) ?>" class="<?= $sort === $key ? 'on' : '' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </p>
        </div>

        <?php if ($search !== ''): ?>
            <p class="note">
                <?= count($shops) ?> <?= count($shops) === 1 ? 'shop' : 'shops' ?> for "<?= htmlspecialchars($search) ?>".
                <a href="<?= htmlspecialchars(shopsLink(['q' => ''])) ?>">Clear</a>
            </p>
        <?php endif; ?>

        <?php if (!$shops): ?>
            <div class="box empty-cart">
                <?php if ($show === 'favourites' && $search === ''): ?>
                    <p>No favourite shops yet. Tap the ♡ on a shop to save it here.</p>
                    <a href="shops.php" class="btn btn-green">See all shops</a>
                <?php else: ?>
                    <p>No shops found.</p>
                    <a href="shops.php" class="btn btn-green">See all shops</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="shops">
                <?php foreach ($shops as $i => $shop): ?>
                    <div class="shop-wrap" id="shop-<?= $shop['shop_id'] ?>">
                        <?php include __DIR__ . '/../includes/shop-card.php'; ?>

                        <form method="post" action="favourite.php" class="heart-form">
                            <?= tokenField() ?>
                            <input type="hidden" name="shop_id" value="<?= $shop['shop_id'] ?>">
                            <input type="hidden" name="back" value="<?= htmlspecialchars($back . '#shop-' . $shop['shop_id']) ?>">
                            <button type="submit" class="heart <?= $shop['favourite'] ? 'on' : '' ?>"
                                    title="<?= $shop['favourite'] ? 'Take off favourites' : 'Save to favourites' ?>"
                                    aria-label="<?= $shop['favourite'] ? 'Take off favourites' : 'Save to favourites' ?>"><?= $shop['favourite'] ? '♥' : '♡' ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php $navTab = 'shops'; include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
