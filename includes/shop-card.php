<?php
// One shop card. Used on the home page and the customer dashboard.
// Needs $shop (a row from the shops table) and $i (its place in the list).
$colours = ['green-bg', 'yellow-bg', 'blue-bg', 'purple-bg'];
$words = explode(' ', $shop['name']);
$initials = strtoupper(substr($words[0], 0, 1) . substr($words[1] ?? '', 0, 1));

// Rough delivery time: about 15 minutes to pack the order, then about 6 minutes for each km.
// Only a guess until real riders are added.
$minutes = round(15 + $shop['distance_km'] * 6);
?>
<a href="<?= BASE_URL ?>customer/shop.php?id=<?= $shop['shop_id'] ?>" class="shop">
    <?php if ($shop['photo'] && file_exists(dirname(__DIR__) . '/' . $shop['photo'])): ?>
        <img src="<?= BASE_URL . htmlspecialchars($shop['photo']) ?>" alt="<?= htmlspecialchars($shop['name']) ?>" class="shop-photo">
    <?php else: ?>
        <div class="shop-image <?= $colours[$i % 4] ?>"><span><?= htmlspecialchars($initials) ?></span></div>
    <?php endif; ?>

    <div class="shop-body">
        <h3><?= htmlspecialchars($shop['name']) ?></h3>
        <p class="np"><?= htmlspecialchars($shop['name_np'] ?? '') ?></p>

        <p class="shop-meta">
            <?php if (!$shop['is_open']): ?>
                <span class="meta-closed">Closed now</span>
            <?php endif; ?>
            <?php if ($shop['distance_km'] !== null): ?>
                <span class="meta-km"><?= $shop['distance_km'] ?> km away</span>
                <span class="meta-time">About <?= $minutes ?> min</span>
            <?php endif; ?>
        </p>
    </div>
</a>
