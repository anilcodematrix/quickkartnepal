<?php
// One product as a card (dashboard and shop page).
// Needs $product (a products row with open_now, and too_far on the shop page) and $back.
// When the row also has shop_name (dashboard), the card links to the shop.
// The photo and the name open the product's own page.
$productLink = BASE_URL . 'customer/product.php?id=' . $product['product_id'];
?>
<div class="product-card" id="p<?= $product['product_id'] ?>">
    <a href="<?= $productLink ?>" class="product-photo">
        <?= productImage($product) ?>
        <?php if (inStock($product) && isLowStock($product)): ?>
            <span class="few-badge">Only <?= stockText($product) ?> left</span>
        <?php endif; ?>
    </a>

    <h3><a href="<?= $productLink ?>"><?= htmlspecialchars($product['name']) ?></a></h3>
    <p class="np"><?= htmlspecialchars($product['name_np'] ?? '') ?></p>

    <p class="product-meta">
        <?php if ($product['by_weight']): ?>
            <?= money($product['price']) ?> per kg
        <?php else: ?>
            <?= htmlspecialchars($product['unit']) ?>
        <?php endif; ?>
        <?php if (!empty($product['shop_name'])): ?>
            · <a href="<?= BASE_URL ?>customer/shop.php?id=<?= $product['shop_id'] ?>"><?= htmlspecialchars($product['shop_name']) ?></a>
        <?php endif; ?>
    </p>

    <?php if ($product['by_weight']): ?>
        <?php include __DIR__ . '/weight-picker.php'; ?>
    <?php else: ?>
        <div class="product-bottom">
            <strong><?= money($product['price']) ?></strong>
            <?php include __DIR__ . '/cart-buttons.php'; ?>
        </div>
    <?php endif; ?>
</div>
