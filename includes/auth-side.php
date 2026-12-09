<?php
// Green left side of the login and sign up pages.
// Logo, the 3D basket scene (basket-scene.php) and a short line about QuickKart.
?>
<div class="auth-side" data-tilt>
    <a href="<?= BASE_URL ?>index.php" class="auth-logo">
        <img src="<?= BASE_URL ?>images/logo.svg" alt="">
        QuickKart <span>Nepal</span>
    </a>

    <?php include __DIR__ . '/basket-scene.php'; ?>

    <!-- Small picture for phones, where the big scene is hidden -->
    <div class="mobile-art">
        <img src="<?= BASE_URL ?>images/groceries/milk-packet.webp" alt="" class="m-milk">
        <img src="<?= BASE_URL ?>images/groceries/tomato.webp" alt="" class="m-tomato">
        <img src="<?= BASE_URL ?>images/groceries/egg.webp" alt="" class="m-egg">
    </div>

    <div class="auth-text">
        <h2>Your local kirana shop, now online</h2>
        <p class="nepali">तपाईंको नजिकको किराना पसल, अब अनलाइन</p>
        <ul class="perks">
            <li>Shops near you</li>
            <li>Khalti, eSewa or cash</li>
            <li>Delivered to your door</li>
        </ul>
    </div>
</div>
