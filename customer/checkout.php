<?php
// Checkout: delivery address, phone, payment, then the order is placed.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$cart = loadCart($conn);

if ($cart['count'] === 0) {
    header('Location: cart.php');
    exit;
}

foreach ($cart['shops'] as $shop) {
    if (!$shop['is_open']) {
        flash($shop['name'] . ' is closed now. Remove its items to place the order.', 'error');
        header('Location: cart.php');
        exit;
    }
}

// The amounts were lowered because a shop has less stock: show the cart again first
if ($cart['changed']) {
    header('Location: cart.php');
    exit;
}

$error = '';
$address = $user['address'] ?? '';
$phone = $user['phone'] ?? '';
$note = '';
$saveAddress = !$user['address'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $note = trim($_POST['note'] ?? '');
    $saveAddress = isset($_POST['save_address']);

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif (mb_strlen($address) < 5) {
        $error = 'Please write your full delivery address, like "Tokha-8, near Gaurighat temple".';
    } elseif (mb_strlen($address) > 255 || mb_strlen($note) > 255) {
        $error = 'The address and note can be at most 255 letters.';
    } elseif (!preg_match('/^9\d{9}$/', $phone)) {
        $error = 'Please enter a 10 digit mobile number, like 98XXXXXXXX.';
    } elseif (($_POST['payment'] ?? '') !== 'cash') {
        $error = 'Only cash on delivery can be used for now.';
    } else {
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
                }
            }

            if ($outOfStock !== '') {
                mysqli_rollback($conn);
                flash('Sorry, ' . $outOfStock . ' just ran out. Please check your cart again.', 'error');
                header('Location: cart.php');
                exit;
            }

            // The order
            $stmt = mysqli_prepare($conn, 'INSERT INTO orders (user_id, address, phone, note, payment, subtotal, delivery_fee, total, delivery_code)
                                           VALUES (?, ?, ?, ?, \'cash\', ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'isssiiis', $user['user_id'], $address, $phone, $noteOrNull,
                                   $cart['subtotal'], $cart['delivery_fee'], $cart['total'], $code);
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
                $stmt = mysqli_prepare($conn, 'UPDATE users SET address = ?, phone = ? WHERE user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssi', $address, $phone, $user['user_id']);
                mysqli_stmt_execute($stmt);
            }

            mysqli_commit($conn);
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            $error = 'Something went wrong and the order was not placed. Please try again.';
        }

        if ($error === '') {
            $_SESSION['cart'] = [];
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
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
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

                    <label for="address">Delivery address</label>
                    <input type="text" name="address" id="address" value="<?= htmlspecialchars($address) ?>" placeholder="Tokha-8, near Gaurighat temple" maxlength="255" required>

                    <label for="phone">Mobile number</label>
                    <input type="tel" name="phone" id="phone" value="<?= htmlspecialchars($phone) ?>" placeholder="98XXXXXXXX" maxlength="10" pattern="9[0-9]{9}" title="10 digit mobile number, like 98XXXXXXXX" required>

                    <label for="note">Note for the rider <span class="optional">(optional)</span></label>
                    <input type="text" name="note" id="note" value="<?= htmlspecialchars($note) ?>" placeholder="Blue gate, call when you reach" maxlength="255">

                    <label class="check">
                        <input type="checkbox" name="save_address" <?= $saveAddress ? 'checked' : '' ?>>
                        Save this address and number to my profile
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
                    <p class="summary-shop"><?= htmlspecialchars($shop['name']) ?></p>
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
                <p class="bill-line bill-total"><span>Total</span> <span><?= money($cart['total']) ?></span></p>

                <button type="submit" class="btn btn-green btn-full">Place order · <?= money($cart['total']) ?></button>
                <p class="note center">If a shop can't give an item, you won't pay for it.</p>
            </aside>
        </form>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
