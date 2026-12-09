<?php
// Green bar at the bottom of the shop pages: "5 items · 2 shops · View cart".
// Needs $cart from loadCart().
?>
<?php if ($cart['count'] > 0): ?>
    <a href="<?= BASE_URL ?>customer/cart.php" class="cart-bar">
        <span>
            <strong><?= $cart['count'] ?> <?= $cart['count'] === 1 ? 'item' : 'items' ?></strong>
            · <?= count($cart['shops']) ?> <?= count($cart['shops']) === 1 ? 'shop' : 'shops' ?>
            · <?= money($cart['subtotal']) ?>
        </span>
        <span>View cart →</span>
    </a>
<?php endif; ?>
