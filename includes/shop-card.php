<?php
// One shop card. Used on the home page and the customer dashboard.
// Needs $shop (a row from the shops table, with distance, too_far and open_now from addShopInfo())
// and $i (its place in the list). When $shop has stars and star_count (customer/shops.php), it shows them too.
// data-shop lets the map on the customer dashboard find the card (js/map.js).
$colours = ['green-bg', 'yellow-bg', 'blue-bg', 'purple-bg'];
$words = explode(' ', $shop['name']);
$initials = strtoupper(substr($words[0], 0, 1) . substr($words[1] ?? '', 0, 1));
?>
<a href="<?= BASE_URL ?>customer/shop.php?id=<?= $shop['shop_id'] ?>" class="shop <?= $shop['too_far'] ? 'far' : '' ?>" data-shop="<?= $shop['shop_id'] ?>">
    <?php if ($shop['photo'] && file_exists(dirname(__DIR__) . '/' . $shop['photo'])): ?>
        <img src="<?= BASE_URL . htmlspecialchars($shop['photo']) ?>" alt="<?= htmlspecialchars($shop['name']) ?>" class="shop-photo">
    <?php else: ?>
        <div class="shop-image <?= $colours[$i % 4] ?>"><span><?= htmlspecialchars($initials) ?></span></div>
    <?php endif; ?>

    <div class="shop-body">
        <h3><?= htmlspecialchars($shop['name']) ?></h3>
        <p class="np"><?= htmlspecialchars($shop['name_np'] ?? '') ?></p>

        <p class="shop-meta">
            <?php if (!$shop['open_now']): ?>
                <span class="meta-closed"><?= closedText($shop) ?></span>
            <?php endif; ?>
            <span class="meta-km"><?= kmText($shop['distance']) ?> away</span>
            <?php if (isset($shop['stars']) && $shop['stars'] !== null): ?>
                <span class="meta-stars">★ <?= number_format($shop['stars'], 1) ?> (<?= $shop['star_count'] ?>)</span>
            <?php endif; ?>
            <?php if ($shop['too_far']): ?>
                <span class="meta-closed">Too far to deliver to you</span>
            <?php else: ?>
                <span class="meta-time">About <?= deliveryMinutes($shop['distance']) ?> min</span>
            <?php endif; ?>
        </p>
    </div>
</a>
