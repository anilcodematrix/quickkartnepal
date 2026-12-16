<?php
// Checkout: delivery spot on the map, address, phone, payment, then the order is placed.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$cart = loadCart($conn);

if ($cart['count'] === 0) {
    header('Location: cart.php');
    exit;
}

// The cart page shows what is wrong: amounts lowered because a shop has less stock,
// no delivery spot yet, or a shop that is closed or does not deliver to the spot
[$lat, $lng, $hasSpot] = customerSpot($user);
if ($cart['changed'] || !$hasSpot || cartProblems($cart, $lat, $lng)) {
    header('Location: cart.php');
    exit;
}

// The coupon from the cart, checked again now. QuickKart pays the discount, so the shops' parts don't change.
[$coupon, $discount] = cartCoupon($conn, $cart, $user['user_id']);
$couponId = $coupon ? $coupon['coupon_id'] : null;
$total = $cart['total'] - $discount;

$error = '';
$address = $user['address'] ?? '';
$phone = $user['phone'] ?? '';
$note = '';
$saveAddress = !$user['address'];
// The delivery spot starts at the saved one. The customer can move the pin (to deliver to the office, for example).
$pickLat = $lat;
$pickLng = $lng;

// Saved places (Home, Work…). Picking one above the map (checkout.php?place=3) moves the pin there and fills in the address.
$stmt = mysqli_prepare($conn, 'SELECT * FROM addresses WHERE user_id = ? ORDER BY label');
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$places = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

foreach ($places as $place) {
    if ($place['address_id'] === (int) ($_GET['place'] ?? 0)) {
        $pickLat = (float) $place['latitude'];
        $pickLng = (float) $place['longitude'];
        $address = $place['address'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $note = trim($_POST['note'] ?? '');
    $saveAddress = isset($_POST['save_address']);
    $pickLat = trim($_POST['latitude'] ?? '');
    $pickLng = trim($_POST['longitude'] ?? '');
    $spotOk = validSpot($pickLat, $pickLng);
    $problems = $spotOk ? cartProblems($cart, $pickLat, $pickLng) : [];

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif (!$spotOk) {
        $error = 'Please put the pin on the map where we should deliver.';
    } elseif ($problems) {
        $error = $problems[0] . ' Move the pin closer, or remove that shop\'s items from your cart.';
    } elseif (mb_strlen($address) < 5) {
        $error = 'Please write your full delivery address, like "Tokha-8, near Gaurighat temple".';
    } elseif (mb_strlen($address) > 255 || mb_strlen($note) > 255) {
        $error = 'The address and note can be at most 255 letters.';
    } elseif (!preg_match('/^9\d{9}$/', $phone)) {
        $error = 'Please enter a 10 digit mobile number, like 98XXXXXXXX.';
    } elseif (($_POST['payment'] ?? '') !== 'cash') {
        $error = 'Only cash on delivery can be used for now.';
    } else {
        $spotLat = round($pickLat, 6);
        $spotLng = round($pickLng, 6);
        $code = str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $noteOrNull = $note === '' ? null : $note;
        $outOfStock = '';

        mysqli_begin_transaction($conn);

        try {
            // Take the items out of stock. "stock >= ?" stops two customers buying the last one.
            foreach ($cart['shops'] as $shop) {
                foreach ($shop['items'] as $item) {
                    // For products sold by weight the stock is in grams: 2 x 500 g takes 1000
                    $amount = $item['by_weight'] ? $item['quantity'] * $item['grams'] : $item['quantity'];

                    $stmt = mysqli_prepare($conn, 'UPDATE products SET stock = stock - ? WHERE product_id = ? AND stock >= ?');
                    mysqli_stmt_bind_param($stmt, 'iii', $amount, $item['product_id'], $amount);
                    mysqli_stmt_execute($stmt);

                    if (mysqli_stmt_affected_rows($stmt) !== 1) {
                        $outOfStock = $item['name'];
                        break 2;
                    }

                    // The same amount comes out of the batch that expires first
                    takeFromBatches($conn, $item['product_id'], $amount);
                }
            }

            if ($outOfStock !== '') {
                mysqli_rollback($conn);
                flash('Sorry, ' . $outOfStock . ' just ran out. Please check your cart again.', 'error');
                header('Location: cart.php');
                exit;
            }

            // The order
            $stmt = mysqli_prepare($conn, 'INSERT INTO orders (user_id, address, phone, note, payment, subtotal, delivery_fee, total, delivery_code, latitude, longitude, coupon_id, discount)
                                           VALUES (?, ?, ?, ?, \'cash\', ?, ?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'isssiiisddii', $user['user_id'], $address, $phone, $noteOrNull,
                                   $cart['subtotal'], $cart['delivery_fee'], $total, $code, $spotLat, $spotLng, $couponId, $discount);
            mysqli_stmt_execute($stmt);
            $orderId = mysqli_insert_id($conn);

            // Each shop's part, and the products in it
            foreach ($cart['shops'] as $shopId => $shop) {
                $commission = (int) round($shop['subtotal'] * COMMISSION_PERCENT / 100);

                $stmt = mysqli_prepare($conn, 'INSERT INTO order_shops (order_id, shop_id, subtotal, commission) VALUES (?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'iiii', $orderId, $shopId, $shop['subtotal'], $commission);
                mysqli_stmt_execute($stmt);

                foreach ($shop['items'] as $item) {
                    $grams = $item['by_weight'] ? $item['grams'] : null;

                    $stmt = mysqli_prepare($conn, 'INSERT INTO order_items (order_id, shop_id, product_id, name, unit, grams, price, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                    mysqli_stmt_bind_param($stmt, 'iiissiii', $orderId, $shopId, $item['product_id'], $item['name'], $item['unit'], $grams, $item['price'], $item['quantity']);
                    mysqli_stmt_execute($stmt);
                }
            }

            if ($saveAddress) {
                $stmt = mysqli_prepare($conn, 'UPDATE users SET address = ?, phone = ?, latitude = ?, longitude = ? WHERE user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssddi', $address, $phone, $spotLat, $spotLng, $user['user_id']);
                mysqli_stmt_execute($stmt);
            }

            mysqli_commit($conn);
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            $error = 'Something went wrong and the order was not placed. Please try again.';
        }

        if ($error === '') {
            $_SESSION['cart'] = [];
            unset($_SESSION['coupon']);
            flash('Order placed! The shops are getting it ready.');
            header('Location: order.php?id=' . $orderId);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body">
        <a href="cart.php" class="back-link">← Back to cart</a>
        <h1 class="page-title">Checkout</h1>
        <p class="page-sub">Check your address and place the order.</p>

        <form method="post" action="checkout.php" class="cart-grid">
            <?= tokenField() ?>

            <div>
                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <section class="box form">
                    <h2>Delivery details</h2>

                    <label>Delivery spot</label>
                    <?php if ($places): ?>
                        <p class="place-chips">
                            <?php foreach ($places as $place): ?>
                                <?php $here = is_numeric($pickLat) && is_numeric($pickLng) && abs($place['latitude'] - $pickLat) < 0.00001 && abs($place['longitude'] - $pickLng) < 0.00001; ?>
                                <a href="checkout.php?place=<?= $place['address_id'] ?>" class="chip <?= $here ? 'active' : '' ?>"><?= htmlspecialchars($place['label']) ?></a>
                            <?php endforeach; ?>
                            <a href="location.php?back=checkout.php#places" class="chip">+ Save a place</a>
                        </p>
                    <?php endif; ?>
                    <?php $pickLetter = 'H'; include __DIR__ . '/../includes/map-picker.php'; ?>

                    <label for="address">Delivery address</label>
                    <input type="text" name="address" id="address" value="<?= htmlspecialchars($address) ?>" placeholder="Tokha-8, near Gaurighat temple" maxlength="255" required>

                    <label for="phone">Mobile number</label>
                    <input type="tel" name="phone" id="phone" value="<?= htmlspecialchars($phone) ?>" placeholder="98XXXXXXXX" maxlength="10" pattern="9[0-9]{9}" title="10 digit mobile number, like 98XXXXXXXX" required>

                    <label for="note">Note for the rider <span class="optional">(optional)</span></label>
                    <input type="text" name="note" id="note" value="<?= htmlspecialchars($note) ?>" placeholder="Blue gate, call when you reach" maxlength="255">

                    <label class="check">
                        <input type="checkbox" name="save_address" <?= $saveAddress ? 'checked' : '' ?>>
                        Save this spot, address and number to my profile
                    </label>
                </section>

                <section class="box form payment">
                    <h2>Payment</h2>

                    <label class="pay-option">
                        <input type="radio" name="payment" value="cash" checked>
                        <span>
                            <strong>Cash on delivery</strong>
                            <small>Pay the rider when your order arrives.</small>
                        </span>
                    </label>

                    <label class="pay-option off">
                        <input type="radio" name="payment" value="khalti" disabled>
                        <span>
                            <strong>Khalti</strong>
                            <small>Coming soon</small>
                        </span>
                    </label>

                    <label class="pay-option off">
                        <input type="radio" name="payment" value="esewa" disabled>
                        <span>
                            <strong>eSewa</strong>
                            <small>Coming soon</small>
                        </span>
                    </label>
                </section>
            </div>

            <aside class="box summary">
                <h2>Your order</h2>

                <?php foreach ($cart['shops'] as $shop): ?>
                    <p class="summary-shop">
                        <?= htmlspecialchars($shop['name']) ?>
                        <span class="muted">· <?= kmText(distanceKm($lat, $lng, $shop['latitude'], $shop['longitude'])) ?> away</span>
                    </p>
                    <?php foreach ($shop['items'] as $item): ?>
                        <p class="bill-line small">
                            <span><?= $item['quantity'] ?> × <?= htmlspecialchars($item['name']) ?> <span class="muted">(<?= htmlspecialchars($item['unit']) ?>)</span></span>
                            <span><?= money($item['line_total']) ?></span>
                        </p>
                    <?php endforeach; ?>
                <?php endforeach; ?>

                <hr>
                <p class="bill-line"><span>Items</span> <span><?= money($cart['subtotal']) ?></span></p>
                <p class="bill-line"><span>Delivery</span> <span><?= $cart['delivery_fee'] ? money($cart['delivery_fee']) : 'Free' ?></span></p>
                <?php if ($coupon): ?>
                    <p class="bill-line discount-line"><span>Coupon <?= htmlspecialchars($coupon['code']) ?></span> <span>− <?= money($discount) ?></span></p>
                <?php endif; ?>
                <p class="bill-line bill-total"><span>Total</span> <span><?= money($total) ?></span></p>

                <button type="submit" class="btn btn-green btn-full">Place order · <?= money($total) ?></button>
                <p class="note center">If a shop can't give an item, you won't pay for it.</p>
            </aside>
        </form>
    </main>

    <?php $navTab = 'cart'; include __DIR__ . '/../includes/footer.php'; ?>

<?php include __DIR__ . '/../includes/map-scripts.php'; ?>
</body>
</html>
