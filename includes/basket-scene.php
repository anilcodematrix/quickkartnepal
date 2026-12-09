<?php
// The 3D basket scene: a real basket of groceries on a stand, with more groceries floating around it.
// Used on the login, sign up and home pages. Styles are in scene.css, scene.js tilts it with the mouse.
?>
<div class="scene-wrap">
    <div class="scene">
        <div class="orbit"></div>
        <div class="podium"></div>

        <!-- The basket: whole basket, the groceries inside it, then the front of the basket on top -->
        <img src="<?= BASE_URL ?>images/auth/basket-back.webp" alt="" class="basket">
        <img src="<?= BASE_URL ?>images/auth/cauliflower.webp" alt="" class="in-basket cauliflower">
        <img src="<?= BASE_URL ?>images/auth/bread.webp" alt="" class="in-basket bread">
        <img src="<?= BASE_URL ?>images/auth/carrot.webp" alt="" class="in-basket carrot">
        <img src="<?= BASE_URL ?>images/auth/basket-front.webp" alt="" class="basket basket-front">

        <div class="item potato"><img src="<?= BASE_URL ?>images/auth/potato.webp" alt=""></div>
        <div class="item red-chili"><img src="<?= BASE_URL ?>images/auth/red-chili.webp" alt=""></div>
        <div class="item green-chili"><img src="<?= BASE_URL ?>images/auth/green-chili.webp" alt=""></div>
        <div class="item egg"><img src="<?= BASE_URL ?>images/auth/egg.webp" alt=""></div>
        <div class="item milk"><img src="<?= BASE_URL ?>images/auth/milk-packet.webp" alt=""></div>
        <div class="item tomato"><img src="<?= BASE_URL ?>images/auth/tomato.webp" alt=""></div>
        <div class="item onion"><img src="<?= BASE_URL ?>images/auth/onion.webp" alt=""></div>
        <div class="item banana"><img src="<?= BASE_URL ?>images/auth/banana.webp" alt=""></div>
        <div class="item ginger"><img src="<?= BASE_URL ?>images/auth/ginger.webp" alt=""></div>

        <div class="item chip-rider">
            <div class="chip">
                <span class="chip-icon"><img src="<?= BASE_URL ?>images/icon-bike.svg" alt=""></span>
                <span><strong>Rider on the way</strong><small>Arriving in 12 min</small></span>
            </div>
        </div>
    </div>
</div>
