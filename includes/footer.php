<?php
// Footer for the pages you see after logging in.
// For customers on a phone it also has the menu at the bottom: Home, Shops, Cart, Orders, Account.
// Needs $user. $navTab can say which one is open ('home', 'shops', 'cart', 'orders' or 'account').
$customerTabs = [
    'home'    => ['customer/index.php', 'Home', '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>'],
    'shops'   => ['customer/shops.php', 'Shops', '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18"/>'],
    'cart'    => ['customer/cart.php', 'Cart', '<path d="M3 4h2l2.4 10.5a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/>'],
    'orders'  => ['customer/orders.php', 'Orders', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'],
    'account' => ['customer/account.php', 'Account', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>'],
];
?>
<footer class="footer">
    <div class="container footer-inner">
        <a href="<?= BASE_URL ?>account/dashboard.php" class="brand">
            <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
            QuickKart <span class="red">Nepal</span>
        </a>
        <p>© 2026 QuickKart Nepal</p>
    </div>
</footer>

<?php if (isset($user) && $user['role'] === 'customer'): ?>
    <nav class="customer-tabs">
        <?php foreach ($customerTabs as $key => [$link, $label, $icon]): ?>
            <a href="<?= BASE_URL . $link ?>" class="<?= ($navTab ?? '') === $key ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg>
                <?= $label ?>
                <?php if ($key === 'cart' && cartCount() > 0): ?><span class="tab-count"><?= cartCount() ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
