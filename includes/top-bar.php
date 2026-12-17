<?php
// Top bar for the customer pages and the profile page. Needs $user (and $conn for customers).
// Customers see Home, Shops, My orders, Account, the bell (new notifications) and the cart.
// Other roles see a link to their dashboard. On a phone, customers also get the menu at the bottom (footer.php).
require_once __DIR__ . '/helpers.php';

$isCustomer = $user['role'] === 'customer';
$cartItems = $isCustomer ? cartCount() : 0;
$newNotes = $isCustomer ? unreadNotifications($conn, $user['user_id']) : 0;
$openTab = customerTab();
$onNotes = basename($_SERVER['SCRIPT_NAME']) === 'notifications.php';
?>
<header class="nav">
    <div class="container nav-inner">
        <a href="<?= BASE_URL ?>account/dashboard.php" class="brand">
            <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
            QuickKart <span class="red">Nepal</span>
        </a>

        <nav class="links">
            <?php if ($isCustomer): ?>
                <a href="<?= BASE_URL ?>customer/index.php" class="<?= $openTab === 'home' ? 'active' : '' ?>">Home</a>
                <a href="<?= BASE_URL ?>customer/shops.php" class="<?= $openTab === 'shops' ? 'active' : '' ?>">Shops</a>
                <a href="<?= BASE_URL ?>customer/orders.php" class="<?= $openTab === 'orders' ? 'active' : '' ?>">My orders</a>
                <a href="<?= BASE_URL ?>customer/account.php" class="<?= $openTab === 'account' ? 'active' : '' ?>">Account</a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>account/dashboard.php">Dashboard</a>
                <a href="<?= BASE_URL ?>account/profile.php">Profile</a>
            <?php endif; ?>
        </nav>

        <div class="nav-buttons">
            <?php if ($isCustomer): ?>
                <a href="<?= BASE_URL ?>customer/notifications.php" class="cart-link<?= $onNotes ? ' active' : '' ?>" title="Notifications">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>
                    <?php if ($newNotes > 0): ?>
                        <span class="cart-count"><?= $newNotes > 9 ? '9+' : $newNotes ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= BASE_URL ?>customer/cart.php" class="cart-link top-cart<?= $openTab === 'cart' ? ' active' : '' ?>" title="My cart">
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
