<?php
// The vendor's products: a table of everything they sell, a form to add or change a product,
// and "Add stock": scan or type a barcode (or choose a product), then save the new stock as a batch
// with its own expiry date. The batch that expires first is sold first (see product_batches in database.sql).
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

// A date from a form, like 2027-01-15. Empty is fine too (no date).
function dateOk($text)
{
    $parts = explode('-', $text);
    return $text === '' || (count($parts) === 3 && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]));
}

// An amount the vendor typed: kg for products sold by weight (saved as grams), pieces for the others.
// Gives back the amount, or null if it is not a good number.
function amountFromForm($text, $byWeight, $allowZero)
{
    $text = trim((string) $text);

    if ($byWeight) {
        if (!is_numeric($text) || $text < 0 || $text > 10000) {
            return null;
        }
        $amount = (int) round($text * 1000);
    } else {
        if (!ctype_digit($text) || $text > 10000) {
            return null;
        }
        $amount = (int) $text;
    }

    return $amount > 0 || $allowZero ? $amount : null;
}

// A barcode is 4 to 30 numbers or letters
function barcodeOk($code)
{
    return $code === '' || preg_match('/^[0-9A-Za-z-]{4,30}$/', $code);
}

// ---------- Add stock, change a batch's date, remove a batch ----------
$stockActions = ['add_stock', 'batch_date', 'remove_batch'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', $stockActions)) {
    $action = $_POST['action'];

    if ($action === 'add_stock') {
        $stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE product_id = ? AND shop_id = ?');
        $productId = (int) ($_POST['product_id'] ?? 0);
        mysqli_stmt_bind_param($stmt, 'ii', $productId, $shopId);
    } else {
        // The batch must belong to one of this shop's products
        $stmt = mysqli_prepare($conn, 'SELECT p.*, b.product_batch_id, b.quantity FROM product_batches b JOIN products p ON p.product_id = b.product_id
                                       WHERE b.product_batch_id = ? AND p.shop_id = ?');
        $batchId = (int) ($_POST['product_batch_id'] ?? 0);
        mysqli_stmt_bind_param($stmt, 'ii', $batchId, $shopId);
    }
    mysqli_stmt_execute($stmt);
    $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    $expiry = trim($_POST['expiry_date'] ?? '');

    if (!tokenOk() || !$target) {
        flash('Please try again.', 'error');
        header('Location: products.php');
        exit;
    }

    $back = 'products.php?stock=' . $target['product_id'] . '#add-stock';

    if ($action === 'add_stock') {
        $amount = amountFromForm($_POST['amount'] ?? '', $target['by_weight'], false);

        if ($amount === null) {
            flash($target['by_weight'] ? 'Please write how many kg came, like 25 or 12.5.' : 'Please write how many came, like 24.', 'error');
        } elseif (!dateOk($expiry) || ($expiry !== '' && $expiry < date('Y-m-d'))) {
            flash('Please choose an expiry date that has not passed yet, or leave it empty.', 'error');
        } else {
            addBatch($conn, $target['product_id'], $amount, $expiry === '' ? null : $expiry);
            flash('Added ' . ($target['by_weight'] ? weightLabel($amount) : $amount) . ' of ' . $target['name'] . ' to your stock.');
        }

    } elseif ($action === 'batch_date') {
        if (!dateOk($expiry)) {
            flash('Please choose a real date, or leave it empty.', 'error');
        } else {
            $date = $expiry === '' ? null : $expiry;
            $stmt = mysqli_prepare($conn, 'UPDATE product_batches SET expiry_date = ? WHERE product_batch_id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $date, $target['product_batch_id']);
            mysqli_stmt_execute($stmt);
            updateExpiry($conn, $target['product_id']);
            flash('Expiry date saved.');
        }

    } else {
        // Expired or damaged stock: take the batch out of the stock
        $stmt = mysqli_prepare($conn, 'UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE product_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $target['quantity'], $target['product_id']);
        mysqli_stmt_execute($stmt);

        $stmt = mysqli_prepare($conn, 'DELETE FROM product_batches WHERE product_batch_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $target['product_batch_id']);
        mysqli_stmt_execute($stmt);
        updateExpiry($conn, $target['product_id']);

        flash('Removed ' . ($target['by_weight'] ? weightLabel($target['quantity']) : $target['quantity']) . ' of ' . $target['name'] . ' from your stock.');
    }

    header('Location: ' . $back);
    exit;
}

// ---------- Add or change a product ----------

// A barcode the vendor scanned that no product has yet: the "Add a product" form starts with it
$newBarcode = trim($_GET['new_barcode'] ?? '');
if (!barcodeOk($newBarcode)) {
    $newBarcode = '';
}

// The product being changed (?edit=5), or an empty form for a new one
$product = ['product_id' => 0, 'name' => '', 'name_np' => '', 'barcode' => $newBarcode, 'category' => '', 'price' => '', 'unit' => '', 'by_weight' => 0,
            'stock' => '', 'reorder_point' => null, 'expiry_date' => null, 'photo' => null];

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
$stockInput = $product['by_weight'] ? round((int) $product['stock'] / 1000, 2) : $product['stock'];
// The same for "Reorder when stock is at" (empty = the normal rule)
$reorderInput = $product['reorder_point'] === null ? '' : ($product['by_weight'] ? round($product['reorder_point'] / 1000, 2) : $product['reorder_point']);
$expiryInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!tokenOk()) {
        $error = 'Please try again.';

    } elseif ($action === 'delete' && $product['product_id']) {
        // Its batches are deleted with it (ON DELETE CASCADE)
        $stmt = mysqli_prepare($conn, 'DELETE FROM products WHERE product_id = ? AND shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $product['product_id'], $shopId);
        mysqli_stmt_execute($stmt);
        deleteUpload($product['photo']);

        flash($product['name'] . ' was deleted.');
        header('Location: products.php');
        exit;

    } elseif ($action === 'save') {
        $wasByWeight = (int) $product['by_weight'];

        $product['name'] = trim($_POST['name'] ?? '');
        $product['name_np'] = trim($_POST['name_np'] ?? '');
        $product['barcode'] = trim($_POST['barcode'] ?? '');
        $product['category'] = $_POST['category'] ?? '';
        $product['price'] = trim($_POST['price'] ?? '');
        $product['by_weight'] = ($_POST['sold_by'] ?? '') === 'weight' ? 1 : 0;
        $product['unit'] = $product['by_weight'] ? '1 kg' : trim($_POST['unit'] ?? '');
        $stockInput = trim($_POST['stock'] ?? '');
        $reorderInput = trim($_POST['reorder_point'] ?? '');
        $expiryInput = trim($_POST['expiry_date'] ?? '');

        $stock = amountFromForm($stockInput, $product['by_weight'], true);
        $reorder = $reorderInput === '' ? null : amountFromForm($reorderInput, $product['by_weight'], true);

        // Another product of this shop with the same name, or the same barcode?
        $stmt = mysqli_prepare($conn, 'SELECT name, barcode FROM products WHERE shop_id = ? AND (name = ? OR barcode = ?) AND product_id != ?');
        mysqli_stmt_bind_param($stmt, 'issi', $shopId, $product['name'], $product['barcode'], $product['product_id']);
        mysqli_stmt_execute($stmt);
        $same = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($product['name'] === '' || $product['unit'] === '') {
            $error = 'Name and unit are required.';
        } elseif (mb_strlen($product['name']) > 100 || mb_strlen($product['name_np']) > 100 || mb_strlen($product['unit']) > 20) {
            $error = 'The name or unit is too long.';
        } elseif (!barcodeOk($product['barcode'])) {
            $error = 'A barcode is 4 to 30 numbers or letters. Leave it empty if the product has none.';
        } elseif ($same && $same['name'] === $product['name']) {
            $error = 'You already have a product called "' . $product['name'] . '". Change that one instead.';
        } elseif ($same) {
            $error = $same['name'] . ' already has this barcode.';
        } elseif (!in_array($product['category'], CATEGORIES)) {
            $error = 'Please choose a category.';
        } elseif (!ctype_digit($product['price']) || $product['price'] < 1 || $product['price'] > 100000) {
            $error = 'Price must be a whole number of rupees, like 120.';
        } elseif ($stock === null) {
            $error = $product['by_weight'] ? 'Stock must be a number of kg, like 12.5 (0 means out of stock).' : 'Stock must be a whole number, like 25 (0 means out of stock).';
        } elseif ($reorderInput !== '' && $reorder === null) {
            $error = $product['by_weight'] ? '"Reorder when stock is at" must be a number of kg, like 3, or empty.' : '"Reorder when stock is at" must be a whole number, like 10, or empty.';
        } elseif (!dateOk($expiryInput)) {
            $error = 'Please choose a real expiry date, or leave it empty.';
        } else {
            [$photo, $error] = savePhoto($_FILES['photo'] ?? null, 'products', 'product_' . $shopId);
        }

        if ($error === '') {
            $nameNp = $product['name_np'] === '' ? null : $product['name_np'];
            $barcode = $product['barcode'] === '' ? null : $product['barcode'];
            $price = (int) $product['price'];

            if ($product['product_id']) {
                $id = $product['product_id'];
                $stmt = mysqli_prepare($conn, 'UPDATE products SET name = ?, name_np = ?, barcode = ?, category = ?, price = ?, unit = ?, by_weight = ?, reorder_point = ?
                                               WHERE product_id = ? AND shop_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssisiiii', $product['name'], $nameNp, $barcode, $product['category'], $price, $product['unit'], $product['by_weight'],
                                       $reorder, $id, $shopId);
                mysqli_stmt_execute($stmt);

                if ($product['by_weight'] !== $wasByWeight) {
                    // Changed between pieces and kg: the old batches were in the other unit, so start again with the new count
                    $stmt = mysqli_prepare($conn, 'DELETE FROM product_batches WHERE product_id = ?');
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_query($conn, 'UPDATE products SET stock = 0 WHERE product_id = ' . (int) $id);
                    if ($stock > 0) {
                        addBatch($conn, $id, $stock, null);
                    }
                    updateExpiry($conn, $id);
                } else {
                    // The vendor counted the shelf and changed the number. Compare with the number the form showed,
                    // so orders placed while the form was open are not undone.
                    $was = amountFromForm($_POST['stock_was'] ?? '', $product['by_weight'], true) ?? (int) $product['stock'];
                    $change = $stock - $was;

                    if ($change > 0) {
                        addBatch($conn, $id, $change, null);
                    } elseif ($change < 0) {
                        $less = -$change;
                        $stmt = mysqli_prepare($conn, 'UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE product_id = ?');
                        mysqli_stmt_bind_param($stmt, 'ii', $less, $id);
                        mysqli_stmt_execute($stmt);
                        takeFromBatches($conn, $id, $less);
                    }
                }

                // A new photo, or "remove photo" ticked
                if ($photo || isset($_POST['remove_photo'])) {
                    deleteUpload($product['photo']);
                    $stmt = mysqli_prepare($conn, 'UPDATE products SET photo = ? WHERE product_id = ?');
                    mysqli_stmt_bind_param($stmt, 'si', $photo, $id);
                    mysqli_stmt_execute($stmt);
                }

                flash($product['name'] . ' was saved.');
            } else {
                // The product starts with no stock. The first stock is its first batch.
                $stmt = mysqli_prepare($conn, 'INSERT INTO products (shop_id, name, name_np, barcode, category, price, unit, by_weight, stock, reorder_point, photo)
                                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'issssisiis', $shopId, $product['name'], $nameNp, $barcode, $product['category'], $price, $product['unit'], $product['by_weight'],
                                       $reorder, $photo);
                mysqli_stmt_execute($stmt);

                if ($stock > 0) {
                    addBatch($conn, mysqli_insert_id($conn), $stock, $expiryInput === '' ? null : $expiryInput);
                }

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

$products = mysqli_fetch_all(mysqli_query($conn, 'SELECT products.*,
                                                      (SELECT COUNT(*) FROM product_batches b WHERE b.product_id = products.product_id AND b.quantity > 0) AS batches
                                                  FROM products WHERE shop_id = ' . (int) $shopId . $filters[$show][1] . ' ORDER BY category, name'), MYSQLI_ASSOC);

// ---------- "Add stock": the product found by its barcode, or chosen from the list ----------
$stockProduct = null;
$barcodeMissing = '';
$scan = trim($_GET['barcode'] ?? '');

if ($scan !== '') {
    $stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE shop_id = ? AND barcode = ?');
    mysqli_stmt_bind_param($stmt, 'is', $shopId, $scan);
    mysqli_stmt_execute($stmt);
    $stockProduct = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$stockProduct) {
        $barcodeMissing = $scan;
    }
} elseif (isset($_GET['stock'])) {
    $stmt = mysqli_prepare($conn, 'SELECT * FROM products WHERE shop_id = ? AND product_id = ?');
    $stockId = (int) $_GET['stock'];
    mysqli_stmt_bind_param($stmt, 'ii', $shopId, $stockId);
    mysqli_stmt_execute($stmt);
    $stockProduct = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$batches = $stockProduct ? productBatches($conn, $stockProduct['product_id']) : [];
$productNames = mysqli_fetch_all(mysqli_query($conn, 'SELECT product_id, name FROM products WHERE shop_id = ' . (int) $shopId . ' ORDER BY name'), MYSQLI_ASSOC);

// "12.5 kg" or "24"
function amountText($product, $amount)
{
    return $product['by_weight'] ? weightLabel($amount) : $amount . ' ' . ($amount == 1 ? 'piece' : 'pieces');
}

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
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1>Products</h1>
                <p>What you sell, its price and how much you have. New stock goes in with "Add stock".</p>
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
                                <tr class="<?= $row['product_id'] == $product['product_id'] || ($stockProduct && $row['product_id'] == $stockProduct['product_id']) ? 'picked' : '' ?>">
                                    <td>
                                        <div class="table-product">
                                            <?= productImage($row, 'product-img small') ?>
                                            <span>
                                                <strong><?= htmlspecialchars($row['name']) ?></strong>
                                                <small><?= htmlspecialchars($row['name_np'] ?? '') ?></small>
                                                <?php if ($row['barcode']): ?>
                                                    <small class="barcode"><?= htmlspecialchars($row['barcode']) ?></small>
                                                <?php endif; ?>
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
                                    <td>
                                        <?= expiryLabel($row) ?: '<small>—</small>' ?>
                                        <?php if ($row['batches'] > 1): ?>
                                            <small><?= $row['batches'] ?> batches</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="row-links">
                                        <a href="products.php?show=<?= $show ?>&stock=<?= $row['product_id'] ?>#add-stock">Stock</a>
                                        <a href="products.php?show=<?= $show ?>&edit=<?= $row['product_id'] ?>#product-form">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <aside>
                <section class="box stock-box" id="add-stock">
                    <h2>Add stock</h2>

                    <form method="get" action="products.php#add-stock" class="scan-form">
                        <label for="barcode-scan">Scan or type a barcode</label>
                        <div class="scan-row">
                            <input type="text" name="barcode" id="barcode-scan" value="<?= htmlspecialchars($scan) ?>" placeholder="e.g. 8901058851298" autocomplete="off">
                            <button type="submit" class="btn btn-outline">Find</button>
                        </div>
                        <p class="note">A USB barcode scanner types the number and presses Enter for you.</p>
                    </form>

                    <?php if ($productNames): ?>
                        <form method="get" action="products.php#add-stock" class="scan-form">
                            <label for="stock-pick">Or choose a product</label>
                            <div class="scan-row">
                                <select name="stock" id="stock-pick" onchange="this.form.submit()">
                                    <option value="">Choose…</option>
                                    <?php foreach ($productNames as $row): ?>
                                        <option value="<?= $row['product_id'] ?>" <?= $stockProduct && $stockProduct['product_id'] == $row['product_id'] ? 'selected' : '' ?>><?= htmlspecialchars($row['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <noscript><button type="submit" class="btn btn-outline">Show</button></noscript>
                            </div>
                        </form>
                    <?php endif; ?>

                    <?php if ($barcodeMissing !== ''): ?>
                        <p class="msg error">
                            No product has the barcode <?= htmlspecialchars($barcodeMissing) ?>.
                            <a href="products.php?new_barcode=<?= rawurlencode($barcodeMissing) ?>#product-form">Add it as a new product</a>
                        </p>
                    <?php endif; ?>

                    <?php if ($stockProduct): ?>
                        <div class="stock-product">
                            <?= productImage($stockProduct, 'product-img small') ?>
                            <span>
                                <strong><?= htmlspecialchars($stockProduct['name']) ?></strong>
                                <small>In stock: <?= $stockProduct['by_weight'] ? stockText($stockProduct) : amountText($stockProduct, $stockProduct['stock']) ?></small>
                            </span>
                        </div>

                        <h3 class="mini-head">Batches · the top one is sold first</h3>
                        <?php if (!$batches): ?>
                            <p class="note">No stock left. Add the new stock below.</p>
                        <?php endif; ?>

                        <?php foreach ($batches as $n => $batch): ?>
                            <div class="batch-row">
                                <div class="batch-info">
                                    <span class="batch-tag <?= $n === 0 ? 'first' : '' ?>"><?= $n === 0 ? 'Sell first' : ($n === 1 ? 'Next' : 'Later') ?></span>
                                    <strong><?= amountText($stockProduct, $batch['quantity']) ?></strong>
                                    <?= $batch['expiry_date'] ? expiryLabel($batch) : '<span class="muted">No expiry date</span>' ?>
                                </div>
                                <div class="batch-actions">
                                    <form method="post" action="products.php">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="product_batch_id" value="<?= $batch['product_batch_id'] ?>">
                                        <input type="date" name="expiry_date" value="<?= htmlspecialchars($batch['expiry_date'] ?? '') ?>" aria-label="Expiry date">
                                        <button type="submit" name="action" value="batch_date" class="link-btn">Save date</button>
                                    </form>
                                    <form method="post" action="products.php">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="product_batch_id" value="<?= $batch['product_batch_id'] ?>">
                                        <button type="submit" name="action" value="remove_batch" class="link-btn danger"
                                                onclick="return confirm('Take this batch out of your stock? Use this for stock that expired or got damaged.')">Remove</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <form method="post" action="products.php" class="form add-stock-form">
                            <?= tokenField() ?>
                            <input type="hidden" name="product_id" value="<?= $stockProduct['product_id'] ?>">
                            <div class="two-fields">
                                <div>
                                    <label for="amount"><?= $stockProduct['by_weight'] ? 'How many kg came' : 'How many came' ?></label>
                                    <input type="number" name="amount" id="amount" min="<?= $stockProduct['by_weight'] ? '0.25' : '1' ?>" max="10000" step="<?= $stockProduct['by_weight'] ? 'any' : '1' ?>"
                                           placeholder="<?= $stockProduct['by_weight'] ? '25' : '24' ?>" required>
                                </div>
                                <div>
                                    <label for="batch_expiry">Expiry date <span class="optional">(optional)</span></label>
                                    <input type="date" name="expiry_date" id="batch_expiry" min="<?= date('Y-m-d') ?>">
                                </div>
                            </div>
                            <button type="submit" name="action" value="add_stock" class="btn btn-green">Save batch</button>
                        </form>
                    <?php elseif ($barcodeMissing === ''): ?>
                        <p class="note">Find a product to see its batches and add the stock that came.</p>
                    <?php endif; ?>
                </section>

                <section class="box" id="product-form">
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

                        <label for="barcode">Barcode <span class="optional">(optional, the number under the bars)</span></label>
                        <input type="text" name="barcode" id="barcode" value="<?= htmlspecialchars($product['barcode'] ?? '') ?>" placeholder="8901058851298" maxlength="30" autocomplete="off">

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

                        <?php if ($product['product_id']): ?>
                            <label for="stock"><span class="for-piece">Stock count</span><span class="for-weight">Stock count in kg</span></label>
                            <input type="number" name="stock" id="stock" value="<?= htmlspecialchars($stockInput) ?>" min="0" max="10000" step="any" required>
                            <input type="hidden" name="stock_was" value="<?= htmlspecialchars($stockInput) ?>">
                            <p class="note">Change this only if you counted the shelf and it is different (for example after selling in the shop).
                                New stock with an expiry date goes in with <a href="products.php?stock=<?= $product['product_id'] ?>#add-stock">Add stock</a>.</p>
                        <?php else: ?>
                            <div class="two-fields">
                                <div>
                                    <label for="stock"><span class="for-piece">How many in stock</span><span class="for-weight">Stock in kg</span></label>
                                    <input type="number" name="stock" id="stock" value="<?= htmlspecialchars($stockInput) ?>" min="0" max="10000" step="any" placeholder="25" required>
                                </div>
                                <div>
                                    <label for="expiry_date">Expiry date <span class="optional">(optional)</span></label>
                                    <input type="date" name="expiry_date" id="expiry_date" value="<?= htmlspecialchars($expiryInput) ?>">
                                </div>
                            </div>
                            <p class="note for-weight">You can write part of a kg, like 12.5. Customers can't buy more than this.</p>
                        <?php endif; ?>

                        <label for="reorder_point">Reorder when stock is at <span class="optional">(optional)</span></label>
                        <input type="number" name="reorder_point" id="reorder_point" value="<?= htmlspecialchars($reorderInput) ?>" min="0" max="10000" step="any"
                               placeholder="<?= $product['by_weight'] ? round(LOW_STOCK_GRAMS / 1000) : LOW_STOCK ?>">
                        <p class="note">
                            <span class="for-piece">Empty means <?= LOW_STOCK ?> pieces.</span><span class="for-weight">In kg. Empty means <?= round(LOW_STOCK_GRAMS / 1000) ?> kg.</span>
                            The product shows "Reorder" at this level, and "Near expiry" <?= NEAR_EXPIRY_DAYS ?> days before its earliest expiry date.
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
                </section>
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

    // A barcode scanner presses Enter after the number: in the product form that would save the form, so stop it there
    form.querySelector('#barcode').addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
</script>
</body>
</html>
