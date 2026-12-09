<?php
// The vendor's products: a table of everything they sell, and a form to add or change a product.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

if (!$shop) {
    header('Location: shop.php');
    exit;
}

$shopId = $shop['shop_id'];
$error = '';

// The product being changed (?edit=5), or an empty form for a new one
$product = ['product_id' => 0, 'name' => '', 'name_np' => '', 'category' => '', 'price' => '', 'unit' => '', 'by_weight' => 0, 'stock' => '',
            'reorder_point' => null, 'expiry_date' => null, 'photo' => null];

$editId = (int) ($_POST['product_id'] ?? $_GET['edit'] ?? 0);
if ($editId) {
    $stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE product_id = ? AND shop_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $editId, $shopId);
    mysqli_stmt_execute($stmt);
    $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$product) {
        flash('That product was not found.', 'error');
        header('Location: products.php');
        exit;
    }
}

// What the stock box shows: kg for products sold by weight (the database keeps grams)
$stockInput = $product['by_weight'] ? round($product['stock'] / 1000, 2) : $product['stock'];
// The same for "Reorder when stock is at" (empty = the normal rule)
$reorderInput = $product['reorder_point'] === null ? '' : ($product['by_weight'] ? round($product['reorder_point'] / 1000, 2) : $product['reorder_point']);
$expiryInput = $product['expiry_date'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!tokenOk()) {
        $error = 'Please try again.';

    } elseif ($action === 'delete' && $product['product_id']) {
        $stmt = mysqli_prepare($conn, 'DELETE FROM products WHERE product_id = ? AND shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $product['product_id'], $shopId);
        mysqli_stmt_execute($stmt);
        deleteUpload($product['photo']);

        flash($product['name'] . ' was deleted.');
        header('Location: products.php');
        exit;

    } elseif ($action === 'save') {
        $product['name'] = trim($_POST['name'] ?? '');
        $product['name_np'] = trim($_POST['name_np'] ?? '');
        $product['category'] = $_POST['category'] ?? '';
        $product['price'] = trim($_POST['price'] ?? '');
        $product['by_weight'] = ($_POST['sold_by'] ?? '') === 'weight' ? 1 : 0;
        $product['unit'] = $product['by_weight'] ? '1 kg' : trim($_POST['unit'] ?? '');
        $stockInput = trim($_POST['stock'] ?? '');
        $reorderInput = trim($_POST['reorder_point'] ?? '');
        $expiryInput = trim($_POST['expiry_date'] ?? '');
        $expiryParts = explode('-', $expiryInput);

        // Another product of this shop with the same name?
        $stmt = mysqli_prepare($conn, 'SELECT product_id FROM products WHERE shop_id = ? AND name = ? AND product_id != ?');
        mysqli_stmt_bind_param($stmt, 'isi', $shopId, $product['name'], $product['product_id']);
        mysqli_stmt_execute($stmt);
        $sameName = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($product['name'] === '' || $product['unit'] === '') {
            $error = 'Name and unit are required.';
        } elseif (mb_strlen($product['name']) > 100 || mb_strlen($product['name_np']) > 100 || mb_strlen($product['unit']) > 20) {
            $error = 'The name or unit is too long.';
        } elseif ($sameName) {
            $error = 'You already have a product called "' . $product['name'] . '". Change that one instead.';
        } elseif (!in_array($product['category'], CATEGORIES)) {
            $error = 'Please choose a category.';
        } elseif (!ctype_digit($product['price']) || $product['price'] < 1 || $product['price'] > 100000) {
            $error = 'Price must be a whole number of rupees, like 120.';
        } elseif ($product['by_weight'] && (!is_numeric($stockInput) || $stockInput < 0 || $stockInput > 10000)) {
            $error = 'Stock must be a number of kg, like 12.5 (0 means out of stock).';
        } elseif (!$product['by_weight'] && (!ctype_digit($stockInput) || $stockInput > 10000)) {
            $error = 'Stock must be a whole number, like 25 (0 means out of stock).';
        } elseif ($reorderInput !== '' && $product['by_weight'] && (!is_numeric($reorderInput) || $reorderInput < 0 || $reorderInput > 10000)) {
            $error = '"Reorder when stock is at" must be a number of kg, like 3, or empty.';
        } elseif ($reorderInput !== '' && !$product['by_weight'] && (!ctype_digit($reorderInput) || $reorderInput > 10000)) {
            $error = '"Reorder when stock is at" must be a whole number, like 10, or empty.';
        } elseif ($expiryInput !== '' && (count($expiryParts) !== 3 || !checkdate((int) $expiryParts[1], (int) $expiryParts[2], (int) $expiryParts[0]))) {
            $error = 'Please choose a real expiry date, or leave it empty.';
        } else {
            [$photo, $error] = savePhoto($_FILES['photo'] ?? null, 'products', 'product_' . $shopId);
        }

        if ($error === '') {
            $nameNp = $product['name_np'] === '' ? null : $product['name_np'];
            $price = (int) $product['price'];
            // Sold by weight: 12.5 kg is saved as 12500 grams
            $stock = $product['by_weight'] ? (int) round($stockInput * 1000) : (int) $stockInput;
            $reorder = $reorderInput === '' ? null : ($product['by_weight'] ? (int) round($reorderInput * 1000) : (int) $reorderInput);
            $expiry = $expiryInput === '' ? null : $expiryInput;

            if ($product['product_id']) {
                $stmt = mysqli_prepare($conn, 'UPDATE products SET name = ?, name_np = ?, category = ?, price = ?, unit = ?, by_weight = ?, stock = ?,
                                               reorder_point = ?, expiry_date = ? WHERE product_id = ? AND shop_id = ?');
                mysqli_stmt_bind_param($stmt, 'sssisiiisii', $product['name'], $nameNp, $product['category'], $price, $product['unit'], $product['by_weight'], $stock,
                                       $reorder, $expiry, $product['product_id'], $shopId);
                mysqli_stmt_execute($stmt);

                // A new photo, or "remove photo" ticked
                if ($photo || isset($_POST['remove_photo'])) {
                    deleteUpload($product['photo']);
                    $stmt = mysqli_prepare($conn, 'UPDATE products SET photo = ? WHERE product_id = ?');
                    mysqli_stmt_bind_param($stmt, 'si', $photo, $product['product_id']);
                    mysqli_stmt_execute($stmt);
                }

                flash($product['name'] . ' was saved.');
            } else {
                $stmt = mysqli_prepare($conn, 'INSERT INTO products (shop_id, name, name_np, category, price, unit, by_weight, stock, reorder_point, expiry_date, photo)
                                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'isssisiiiss', $shopId, $product['name'], $nameNp, $product['category'], $price, $product['unit'], $product['by_weight'], $stock,
                                       $reorder, $expiry, $photo);
                mysqli_stmt_execute($stmt);

                flash($product['name'] . ' was added. Customers can see it now.');
            }

            header('Location: products.php');
            exit;
        }
    }
}

// ---------- The table ----------
$filters = [
    'all' => ['All', ''],
    'low' => ['Reorder', ' AND ' . LOW_STOCK_SQL . ' AND NOT (' . OUT_OF_STOCK_SQL . ')'],
    'out' => ['Out of stock', ' AND ' . OUT_OF_STOCK_SQL],
    'expiry' => ['Near expiry', ' AND ' . NEAR_EXPIRY_SQL],
];
$show = isset($filters[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';

$counts = [];
foreach ($filters as $key => [$label, $where]) {
    $counts[$key] = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM products WHERE shop_id = ' . (int) $shopId . $where))[0];
}

$products = mysqli_fetch_all(mysqli_query($conn, 'SELECT * FROM products WHERE shop_id = ' . (int) $shopId . $filters[$show][1] . ' ORDER BY category, name'), MYSQLI_ASSOC);

$page = 'vendor/products.php';
$roleLabel = 'Vendor · ' . $shop['name'];
$menu = vendorMenu($conn, $shop);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Products - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/panel.css">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1>Products</h1>
                <p>What you sell, its price and how many you have.</p>
            </div>
            <?php if ($product['product_id']): ?>
                <a href="products.php#product-form" class="btn btn-green">+ Add product</a>
            <?php endif; ?>
        </header>

        <?= showFlash() ?>

        <nav class="tabs">
            <?php foreach ($filters as $key => [$label, $where]): ?>
                <a href="products.php?show=<?= $key ?>" class="<?= $key === $show ? 'active' : '' ?>">
                    <?= $label ?> <span><?= $counts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="panel-grid">
            <section class="box table-box">
                <?php if (!$products): ?>
                    <p class="empty"><?= $show === 'all' ? 'No products yet. Add your first one with the form.' : 'No products here.' ?></p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Expiry</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $row): ?>
                                <tr class="<?= $row['product_id'] === $product['product_id'] ? 'picked' : '' ?>">
                                    <td>
                                        <div class="table-product">
                                            <?= productImage($row, 'product-img small') ?>
                                            <span>
                                                <strong><?= htmlspecialchars($row['name']) ?></strong>
                                                <small><?= htmlspecialchars($row['name_np'] ?? '') ?></small>
                                            </span>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($row['category']) ?></td>
                                    <td>
                                        <?= money($row['price']) ?> <small>per <?= $row['by_weight'] ? 'kg' : htmlspecialchars($row['unit']) ?></small>
                                        <?php if ($row['by_weight']): ?>
                                            <small class="weight-note">250 g · 500 g · 1 kg</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!inStock($row)): ?>
                                            <span class="status status-red">Out of stock</span>
                                        <?php elseif (isLowStock($row)): ?>
                                            <span class="status status-yellow"><?= stockText($row) ?> · Reorder</span>
                                        <?php else: ?>
                                            <span class="status status-green"><?= stockText($row) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= expiryLabel($row) ?: '<small>—</small>' ?></td>
                                    <td><a href="products.php?show=<?= $show ?>&edit=<?= $row['product_id'] ?>#product-form">Edit</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <aside class="box" id="product-form">
                <h2><?= $product['product_id'] ? 'Edit ' . htmlspecialchars($product['name']) : 'Add a product' ?></h2>

                <form method="post" action="products.php<?= $product['product_id'] ? '?edit=' . $product['product_id'] : '' ?>" enctype="multipart/form-data" class="form product-form <?= $product['by_weight'] ? 'is-weight' : '' ?>">
                    <?= tokenField() ?>
                    <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">

                    <?php if ($error): ?>
                        <p class="msg error"><?= htmlspecialchars($error) ?></p>
                    <?php endif; ?>

                    <label for="name">Name</label>
                    <input type="text" name="name" id="name" value="<?= htmlspecialchars($product['name']) ?>" placeholder="Masoor Dal" maxlength="100" required>

                    <label for="name_np">Name in Nepali <span class="optional">(optional)</span></label>
                    <input type="text" name="name_np" id="name_np" value="<?= htmlspecialchars($product['name_np'] ?? '') ?>" placeholder="मसुरो दाल" maxlength="100">

                    <label for="category">Category</label>
                    <select name="category" id="category" required>
                        <option value="">Choose…</option>
                        <?php foreach (CATEGORIES as $category): ?>
                            <option <?= $product['category'] === $category ? 'selected' : '' ?>><?= htmlspecialchars($category) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label>How is it sold?</label>
                    <div class="sold-by">
                        <label class="pay-option">
                            <input type="radio" name="sold_by" value="piece" <?= $product['by_weight'] ? '' : 'checked' ?>>
                            <span>
                                <strong>By piece or packet</strong>
                                <small>Like a packet of noodles or 12 eggs</small>
                            </span>
                        </label>
                        <label class="pay-option">
                            <input type="radio" name="sold_by" value="weight" <?= $product['by_weight'] ? 'checked' : '' ?>>
                            <span>
                                <strong>By weight</strong>
                                <small>Vegetables, fruits. Customers choose 250 g, 500 g or 1 kg</small>
                            </span>
                        </label>
                    </div>

                    <div class="two-fields">
                        <div>
                            <label for="price"><span class="for-piece">Price (NPR)</span><span class="for-weight">Price for 1 kg (NPR)</span></label>
                            <input type="number" name="price" id="price" value="<?= htmlspecialchars($product['price']) ?>" min="1" max="100000" placeholder="190" required>
                        </div>
                        <div class="for-piece">
                            <label for="unit">Unit</label>
                            <input type="text" name="unit" id="unit" value="<?= $product['by_weight'] ? '' : htmlspecialchars($product['unit']) ?>" placeholder="1 packet" maxlength="20">
                        </div>
                    </div>

                    <label for="stock"><span class="for-piece">How many in stock</span><span class="for-weight">Stock in kg</span></label>
                    <input type="number" name="stock" id="stock" value="<?= htmlspecialchars($stockInput) ?>" min="0" max="10000" step="any" placeholder="25" required>
                    <p class="note for-weight">You can write part of a kg, like 12.5. Customers can't buy more than this.</p>

                    <div class="two-fields">
                        <div>
                            <label for="reorder_point">Reorder when stock is at <span class="optional">(optional)</span></label>
                            <input type="number" name="reorder_point" id="reorder_point" value="<?= htmlspecialchars($reorderInput) ?>" min="0" max="10000" step="any"
                                   placeholder="<?= $product['by_weight'] ? round(LOW_STOCK_GRAMS / 1000) : LOW_STOCK ?>">
                        </div>
                        <div>
                            <label for="expiry_date">Expiry date <span class="optional">(optional)</span></label>
                            <input type="date" name="expiry_date" id="expiry_date" value="<?= htmlspecialchars($expiryInput) ?>">
                        </div>
                    </div>
                    <p class="note">
                        <span class="for-piece">Empty means <?= LOW_STOCK ?> pieces.</span><span class="for-weight">In kg. Empty means <?= round(LOW_STOCK_GRAMS / 1000) ?> kg.</span>
                        The product shows "Reorder" at this level, and "Near expiry" <?= NEAR_EXPIRY_DAYS ?> days before the expiry date.
                    </p>

                    <label for="photo">Photo <span class="optional">(optional, up to 2 MB)</span></label>
                    <?php if ($product['photo'] && file_exists(dirname(__DIR__) . '/' . $product['photo'])): ?>
                        <div class="photo-now">
                            <?= productImage($product) ?>
                            <?php if (strpos($product['photo'], 'uploads/') === 0): ?>
                                <label class="check"><input type="checkbox" name="remove_photo"> Remove photo</label>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">

                    <div class="form-buttons">
                        <button type="submit" name="action" value="save" class="btn btn-green"><?= $product['product_id'] ? 'Save changes' : 'Add product' ?></button>
                        <?php if ($product['product_id']): ?>
                            <a href="products.php" class="btn btn-outline">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($product['product_id']): ?>
                    <form method="post" action="products.php" class="delete-form">
                        <?= tokenField() ?>
                        <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
                        <button type="submit" name="action" value="delete" class="link-btn" onclick="return confirm('Delete this product? Customers will not see it any more.')">Delete this product</button>
                    </form>
                <?php endif; ?>
            </aside>
        </div>
    </main>

</div>

<script>
    // Show "Price for 1 kg" and "Stock in kg" when "By weight" is chosen.
    // A new vegetable or fruit is set to "By weight" by itself.
    var form = document.querySelector('.product-form');
    var isNew = <?= $product['product_id'] ? 'false' : 'true' ?>;

    form.addEventListener('change', function (event) {
        if (event.target.name === 'category' && isNew) {
            var weight = event.target.value === 'Vegetables' || event.target.value === 'Fruits';
            form.querySelector('input[name="sold_by"][value="' + (weight ? 'weight' : 'piece') + '"]').checked = true;
        }
        var byWeight = form.querySelector('input[name="sold_by"]:checked').value === 'weight';
        form.classList.toggle('is-weight', byWeight);
        form.querySelector('#unit').required = !byWeight;
    });
    form.querySelector('#unit').required = !form.classList.contains('is-weight');
</script>
</body>
</html>
