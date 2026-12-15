<?php
// For a product sold by weight (vegetables, fruits): buttons 250 g / 500 g / 1 kg, the price, and Add.
// The price changes when you choose another weight (weight.js).
// Needs $product (with price for 1 kg, stock in grams, open_now) and $back. too_far: see cart-buttons.php.
$inCart = cartAmount($product['product_id']);
$left = $product['stock'] - $inCart;

// Choose 1 kg at first, or the biggest weight that is still in stock
$chosen = 0;
foreach (WEIGHTS as $grams) {
    if ($grams <= $left) {
        $chosen = $grams;
    }
}
?>
<?php if (!inStock($product)): ?>
    <div class="product-bottom"><span class="sold-out">Out of stock</span></div>
<?php elseif (!$product['open_now']): ?>
    <div class="product-bottom"><span class="sold-out">Shop closed</span></div>
<?php elseif (!empty($product['too_far'])): ?>
    <div class="product-bottom"><span class="sold-out">Too far</span></div>
<?php else: ?>
    <form method="post" action="<?= BASE_URL ?>customer/cart.php" class="weight-form">
        <?= tokenField() ?>
        <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
        <input type="hidden" name="back" value="<?= htmlspecialchars($back . '#p' . $product['product_id']) ?>">

        <div class="weights">
            <?php foreach (WEIGHTS as $grams): ?>
                <label class="weight">
                    <input type="radio" name="grams" value="<?= $grams ?>" data-price="<?= weightPrice($product['price'], $grams) ?>"
                        <?= $grams === $chosen ? 'checked' : '' ?> <?= $grams > $left ? 'disabled' : '' ?>>
                    <span><?= weightLabel($grams) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="product-bottom">
            <strong class="weight-price"><?= money(weightPrice($product['price'], $chosen ?: WEIGHTS[0])) ?></strong>
            <?php if ($chosen): ?>
                <button type="submit" name="action" value="add" class="add-btn">Add</button>
            <?php else: ?>
                <span class="sold-out">No more left</span>
            <?php endif; ?>
        </div>

        <?php if ($inCart > 0): ?>
            <a href="<?= BASE_URL ?>customer/cart.php" class="in-cart">✓ <?= weightLabel($inCart) ?> in your cart</a>
        <?php endif; ?>
    </form>
<?php endif; ?>
