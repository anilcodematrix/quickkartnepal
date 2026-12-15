<?php
// Dark green menu on the left of the vendor and admin pages.
// Needs $user, $roleLabel (e.g. "Vendor · Shrestha Kirana"),
// $menu (a list of [page, label, red number]) and $page (the page that is open now).
// An item with no page (null) is a small heading, like "Platform".
// Pages are written from the project folder, like 'vendor/orders.php'.
require_once __DIR__ . '/avatar.php';
?>
<aside class="sidebar">
    <a href="<?= BASE_URL ?>account/dashboard.php" class="brand">
        <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
        QuickKart <span class="red">Nepal</span>
    </a>

    <p class="role-pill"><?= htmlspecialchars($roleLabel) ?></p>

    <nav class="side-menu">
        <?php foreach ($menu as [$link, $label, $count]): ?>
            <?php if ($link === null): ?>
                <p class="side-heading"><?= htmlspecialchars($label) ?></p>
                <?php continue; ?>
            <?php endif; ?>
            <a href="<?= BASE_URL . $link ?>" class="<?= $link === $page ? 'active' : '' ?>">
                <?= htmlspecialchars($label) ?>
                <?php if ($count > 0): ?>
                    <span class="badge"><?= $count ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="side-user">
        <?php showAvatar($user['name'], $user['photo']); ?>
        <a href="<?= BASE_URL ?>account/profile.php" class="side-user-name">
            <strong><?= htmlspecialchars($user['name']) ?></strong>
            <span>My profile</span>
        </a>
        <a href="<?= BASE_URL ?>account/logout.php" class="side-logout" title="Log out">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
        </a>
    </div>
</aside>
