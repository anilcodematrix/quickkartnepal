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

    // A coupon code: checked now and again at checkout
    if ($action === 'coupon') {
        $cart = loadCart($conn);
        [$coupon, $error] = findCoupon($conn, $_POST['code'] ?? '', $user['user_id'], $cart['subtotal']);
        if ($coupon) {
            $_SESSION['coupon'] = $coupon['code'];
            flash('Coupon ' . $coupon['code'] . ' added: ' . couponText($coupon) . '.');
        } else {
            flash($error, 'error');
        }
    } elseif ($action === 'coupon_remove') {
        unset($_SESSION['coupon']);
    } elseif ($action === 'remove') {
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
        $stmt = mysqli_prepare($conn, 'SELECT p.name, p.stock, p.by_weight, s.name AS shop_name, s.is_open, s.open_time, s.close_time, s.latitude, s.longitude, s.delivery_km, s.status
                                       FROM products p JOIN shops s ON s.shop_id = p.shop_id WHERE p.product_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $productId);
        mysqli_stmt_execute($stmt);
        $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        // How much one more of this line takes from the stock
        $each = $product && $product['by_weight'] ? $grams : 1;
        // Does the shop deliver to the customer's spot?
        [$lat, $lng] = customerSpot($user);
        $tooFar = $product && $product['latitude'] !== null && distanceKm($lat, $lng, $product['latitude'], $product['longitude']) > $product['delivery_km'];

        if (!$product || !shopLive($product)) {
            flash('That product is no longer sold.', 'error');
        } elseif (!shopOpenNow($product)) {
            flash($product['shop_name'] . ' is closed now (' . closedText($product) . ').', 'error');
        } elseif ($tooFar) {
            flash($product['shop_name'] . ' does not deliver to your spot. It delivers up to ' . (float) $product['delivery_km'] . ' km away.', 'error');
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

// Closed shops, and shops that don't deliver to the customer's spot, stop the order
[$lat, $lng, $hasSpot] = customerSpot($user);
$problems = cartProblems($cart, $lat, $lng);

// The coupon, if the customer added one (it may have stopped working, e.g. the items now cost less)
[$coupon, $discount, $couponError] = cartCoupon($conn, $cart, $user['user_id']);

$back = 'cart.php';
$leftForFree = FREE_DELIVERY_FROM - $cart['subtotal'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My cart - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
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
                                <?php if (!$shop['open_now']): ?>
                                    <span class="status status-red"><?= closedText($shop) ?></span>
                                <?php elseif ($shop['latitude'] !== null): ?>
                                    <?php $km = distanceKm($lat, $lng, $shop['latitude'], $shop['longitude']); ?>
                                    <span class="status <?= $km > $shop['delivery_km'] ? 'status-red' : 'status-grey' ?>"><?= kmText($km) ?> away</span>
                                <?php endif; ?>
                            </div>

                            <?php foreach ($shop['items'] as $product): ?>
                                <div class="product-row" id="p<?= $product['product_id'] ?>-<?= $product['grams'] ?>">
                                    <?= productImage($product) ?>
                                    <div class="product-info">
                                        <h3><a href="product.php?id=<?= $product['product_id'] ?>"><?= htmlspecialchars($product['name']) ?></a></h3>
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
                    <?php if ($coupon): ?>
                        <p class="bill-line discount-line"><span>Coupon <?= htmlspecialchars($coupon['code']) ?></span> <span>− <?= money($discount) ?></span></p>
                    <?php endif; ?>
                    <p class="bill-line bill-total"><span>Total</span> <span><?= money($cart['total'] - $discount) ?></span></p>

                    <?php if ($coupon): ?>
                        <form method="post" action="cart.php" class="coupon-form">
                            <?= tokenField() ?>
                            <span class="coupon-on"><?= htmlspecialchars($coupon['code']) ?> · <?= htmlspecialchars(couponText($coupon)) ?></span>
                            <button type="submit" name="action" value="coupon_remove" class="link-btn">Remove</button>
                        </form>
                    <?php else: ?>
                        <?php if ($couponError): ?>
                            <p class="msg error"><?= htmlspecialchars($couponError) ?></p>
                        <?php endif; ?>
                        <form method="post" action="cart.php" class="coupon-form">
                            <?= tokenField() ?>
                            <input type="text" name="code" placeholder="Coupon code" maxlength="20" aria-label="Coupon code" required>
                            <button type="submit" name="action" value="coupon" class="btn btn-outline">Apply</button>
                        </form>
                    <?php endif; ?>

                    <p class="deliver-spot">
                        Delivering to <strong><?= $hasSpot ? htmlspecialchars($user['address'] ?: 'your pin on the map') : 'no spot yet' ?></strong>
                        <a href="location.php?back=cart.php">Change</a>
                    </p>

                    <?php if (!$hasSpot): ?>
                        <p class="msg error">Put your delivery spot on the map first, so we know which shops can deliver to you.</p>
                        <a href="location.php?back=cart.php" class="btn btn-green btn-full">Set delivery spot</a>
                    <?php elseif ($problems): ?>
                        <?php foreach ($problems as $problem): ?>
                            <p class="msg error"><?= htmlspecialchars($problem) ?></p>
                        <?php endforeach; ?>
                        <p class="note">Remove those items, or change your delivery spot, to place the order.</p>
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
