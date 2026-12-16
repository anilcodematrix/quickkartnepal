<?php
// Photo and name at the top right. Clicking it opens a menu with "My profile" and "Log out".
// Needs $user with name, email and photo.
require_once __DIR__ . '/avatar.php';
?>
<details class="user-menu">
    <summary>
        <?php showAvatar($user['name'], $user['photo']); ?>
        <span class="user-name"><?= htmlspecialchars($user['name']) ?></span>
    </summary>

    <div class="menu">
        <div class="menu-head">
            <strong><?= htmlspecialchars($user['name']) ?></strong>
            <span><?= htmlspecialchars($user['email']) ?></span>
        </div>
        <?php if ($user['role'] === 'customer'): ?>
            <a href="<?= BASE_URL ?>customer/account.php">My account</a>
            <a href="<?= BASE_URL ?>customer/orders.php">My orders</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>account/profile.php">My profile</a>
        <a href="<?= BASE_URL ?>account/logout.php" class="menu-logout">Log out</a>
    </div>
</details>

<script>
    // Close the menu when you click anywhere else on the page
    document.addEventListener('click', function (event) {
        var menu = document.querySelector('.user-menu');
        if (menu && !menu.contains(event.target)) {
            menu.removeAttribute('open');
        }
    });
</script>
