<?php
// The "Add" button for a product, or "− 2 +" when it is already in the cart.
// Used for products sold by piece, and for each line on the cart page (e.g. Tomato 500 g).
// Needs $product (with stock and open_now; a cart line also has grams) and $back (the page to come back to).
// When $product['too_far'] is true, the shop does not deliver to the customer's spot.
$grams = $product['grams'] ?? 0;
$inCart = $_SESSION['cart'][cartKey($product['product_id'], $grams)] ?? 0;

// Is there stock for one more? For a weight line, one more is $grams more grams.
$each = $product['by_weight'] ? $grams : 1;
$canAddMore = cartAmount($product['product_id']) + $each <= $product['stock'];

// After the button, come back to this product (or this line of the cart)
$anchor = isset($product['grams']) ? '#p' . $product['product_id'] . '-' . $grams : '#p' . $product['product_id'];
?>
<?php if (!$inCart && !inStock($product)): ?>
    <span class="sold-out">Out of stock</span>
<?php elseif (!$product['open_now']): ?>
    <span class="sold-out">Shop closed</span>
<?php elseif (!$inCart && !empty($product['too_far'])): ?>
    <span class="sold-out">Too far</span>
<?php else: ?>
    <form method="post" action="<?= BASE_URL ?>customer/cart.php" class="<?= $inCart ? 'stepper' : 'add-form' ?>">
        <?= tokenField() ?>
        <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
        <input type="hidden" name="grams" value="<?= $grams ?>">
        <input type="hidden" name="back" value="<?= htmlspecialchars($back . $anchor) ?>">

        <?php if ($inCart): ?>
            <button type="submit" name="action" value="minus" aria-label="One less">−</button>
            <span><?= $inCart ?></span>
            <button type="submit" name="action" value="plus" aria-label="One more" <?= $canAddMore ? '' : 'disabled' ?>>+</button>
        <?php else: ?>
            <button type="submit" name="action" value="add" class="add-btn">Add</button>
        <?php endif; ?>
    </form>
<?php endif; ?>
