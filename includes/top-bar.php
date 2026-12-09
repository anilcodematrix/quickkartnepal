<?php
// Top bar for the customer pages and the profile page. Needs $user.
// Customers see Shops, My orders and the cart. Other roles see a link to their dashboard.
require_once __DIR__ . '/helpers.php';

$isCustomer = $user['role'] === 'customer';
$cartItems = $isCustomer ? cartCount() : 0;
?>
<header class="nav">
    <div class="container nav-inner">
        <a href="<?= BASE_URL ?>account/dashboard.php" class="brand">
            <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
            QuickKart <span class="red">Nepal</span>
        </a>

        <nav class="links">
            <?php if ($isCustomer): ?>
                <a href="<?= BASE_URL ?>customer/index.php">Shops</a>
                <a href="<?= BASE_URL ?>account/profile.php#orders">My orders</a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>account/dashboard.php">Dashboard</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>account/profile.php">Profile</a>
        </nav>

        <div class="nav-buttons">
            <?php if ($isCustomer): ?>
                <a href="<?= BASE_URL ?>customer/cart.php" class="cart-link" title="My cart">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 10.5a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/></svg>
                    <?php if ($cartItems > 0): ?>
                        <span class="cart-count"><?= $cartItems ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <?php include __DIR__ . '/user-menu.php'; ?>
        </div>
    </div>
</header>
