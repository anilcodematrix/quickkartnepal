<?php
// The cart. A form sends add / plus / minus / remove here,
// and opening the page shows what is in the cart, grouped by shop.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

// ---------- Changing the cart ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = backTo($_POST['back'] ?? '', 'cart.php');

    if (!tokenOk()) {
        flash('Please try again.', 'error');
        header('Location: ' . $back);
        exit;
    }

    $action = $_POST['action'] ?? '';
    $productId = (int) ($_POST['product_id'] ?? 0);
    $grams = (int) ($_POST['grams'] ?? 0);     // 250, 500 or 1000 for products sold by weight, 0 for the others
    $key = cartKey($productId, $grams);
    $inCart = $_SESSION['cart'][$key] ?? 0;

    if ($action === 'remove') {
        unset($_SESSION['cart'][$key]);
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
    } elseif ($action === 'minus') {
        if ($inCart > 1) {
            $_SESSION['cart'][$key] = $inCart - 1;
        } else {
            unset($_SESSION['cart'][$key]);
        }
    } elseif ($action === 'add' || $action === 'plus') {
        $stmt = mysqli_prepare($conn, 'SELECT p.name, p.stock, p.by_weight, s.is_open FROM products p JOIN shops s ON s.shop_id = p.shop_id WHERE p.product_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $productId);
        mysqli_stmt_execute($stmt);
        $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        // How much one more of this line takes from the stock
        $each = $product && $product['by_weight'] ? $grams : 1;

        if (!$product) {
            flash('That product is no longer sold.', 'error');
        } elseif (!$product['is_open']) {
            flash('That shop is closed right now.', 'error');
        } elseif ($product['by_weight'] ? !in_array($grams, WEIGHTS) : $grams !== 0) {
            flash('Please choose a weight.', 'error');
        } elseif (cartAmount($productId) + $each > $product['stock']) {
            flash('Sorry, the shop has only ' . stockText($product) . ' of ' . $product['name'] . '.', 'error');
        } else {
            $_SESSION['cart'][$key] = $inCart + 1;
        }
    }

    header('Location: ' . $back);
    exit;
}

// ---------- Showing the cart ----------
$cart = loadCart($conn);

$closedShops = [];
foreach ($cart['shops'] as $shop) {
    if (!$shop['is_open']) {
        $closedShops[] = $shop['name'];
    }
}

$back = 'cart.php';
$leftForFree = FREE_DELIVERY_FROM - $cart['subtotal'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My cart - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="index.php" class="back-link">← Keep shopping</a>
        <h1 class="page-title">My cart</h1>
        <p class="page-sub">
            <?php if ($cart['count'] > 0): ?>
                <?= $cart['count'] ?> <?= $cart['count'] === 1 ? 'item' : 'items' ?> from <?= count($cart['shops']) ?> <?= count($cart['shops']) === 1 ? 'shop' : 'shops' ?>.
                One rider brings everything together.
            <?php else: ?>
                Your cart is empty.
            <?php endif; ?>
        </p>

        <?= showFlash() ?>

        <?php if ($cart['changed']): ?>
            <p class="msg error">Some amounts changed because a shop has less stock now, or a product was removed.</p>
        <?php endif; ?>

        <?php if ($cart['count'] === 0): ?>
            <div class="box empty-cart">
                <p>Nothing here yet. Pick a kirana shop and add what you need.</p>
                <a href="index.php" class="btn btn-green">Browse shops</a>
            </div>
        <?php else: ?>
            <div class="cart-grid">
                <div>
                    <?php foreach ($cart['shops'] as $shopId => $shop): ?>
                        <section class="box cart-shop">
                            <div class="cart-shop-head">
                                <div>
                                    <h2><a href="shop.php?id=<?= $shopId ?>"><?= htmlspecialchars($shop['name']) ?></a></h2>
                                    <p class="np"><?= htmlspecialchars($shop['name_np'] ?? '') ?></p>
                                </div>
                                <?php if (!$shop['is_open']): ?>
                                    <span class="status status-red">Closed now</span>
                                <?php endif; ?>
                            </div>

                            <?php foreach ($shop['items'] as $product): ?>
                                <div class="product-row" id="p<?= $product['product_id'] ?>-<?= $product['grams'] ?>">
                                    <?= productImage($product) ?>
                                    <div class="product-info">
                                        <h3><?= htmlspecialchars($product['name']) ?></h3>
                                        <p class="product-meta">
                                            <?php if ($product['by_weight']): ?>
                                                <span class="weight-tag"><?= $product['unit'] ?></span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($product['unit']) ?> ·
                                            <?php endif; ?>
                                            <?= money($product['price']) ?> each
                                        </p>
                                        <form method="post" action="cart.php" class="remove-form">
                                            <?= tokenField() ?>
                                            <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
                                            <input type="hidden" name="grams" value="<?= $product['grams'] ?>">
                                            <button type="submit" name="action" value="remove" class="link-btn">Remove</button>
                                        </form>
                                    </div>
                                    <strong class="product-price"><?= money($product['line_total']) ?></strong>
                                    <?php include __DIR__ . '/../includes/cart-buttons.php'; ?>
                                </div>
                            <?php endforeach; ?>

                            <p class="cart-shop-total">Shop total <strong><?= money($shop['subtotal']) ?></strong></p>
                        </section>
                    <?php endforeach; ?>
                </div>

                <aside class="box summary">
                    <h2>Bill</h2>

                    <?php if ($leftForFree > 0): ?>
                        <p class="free-note">Add <?= money($leftForFree) ?> more for free delivery.</p>
                        <div class="progress"><span style="width: <?= round($cart['subtotal'] * 100 / FREE_DELIVERY_FROM) ?>%"></span></div>
                    <?php else: ?>
                        <p class="free-note done">You get free delivery!</p>
                    <?php endif; ?>

                    <p class="bill-line"><span>Items</span> <span><?= money($cart['subtotal']) ?></span></p>
                    <p class="bill-line"><span>Delivery</span> <span><?= $cart['delivery_fee'] ? money($cart['delivery_fee']) : 'Free' ?></span></p>
                    <p class="bill-line bill-total"><span>Total</span> <span><?= money($cart['total']) ?></span></p>

                    <?php if ($closedShops): ?>
                        <p class="msg error">
                            <?= htmlspecialchars(implode(', ', $closedShops)) ?> <?= count($closedShops) === 1 ? 'is' : 'are' ?> closed now.
                            Remove those items to place the order.
                        </p>
                        <span class="btn btn-green btn-full disabled">Go to checkout</span>
                    <?php else: ?>
                        <a href="checkout.php" class="btn btn-green btn-full">Go to checkout</a>
                    <?php endif; ?>

                    <form method="post" action="cart.php" class="clear-form">
                        <?= tokenField() ?>
                        <button type="submit" name="action" value="clear" class="link-btn" onclick="return confirm('Remove everything from the cart?')">Empty the cart</button>
                    </form>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
