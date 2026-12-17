<?php
// The customer's account page: their details, a few numbers, and links to
// My orders, Saved places, Favourite shops, Notifications, the profile page and Log out.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/avatar.php';

$user = requireRole($conn, 'customer');
$userId = $user['user_id'];

// The numbers at the top
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS orders,
                                      SUM(status = 'delivered') AS delivered,
                                      SUM(IF(status = 'delivered', total, 0)) AS spent,
                                      (SELECT COUNT(*) FROM favourite_shops WHERE user_id = ?) AS favourites,
                                      (SELECT GROUP_CONCAT(label ORDER BY label SEPARATOR ', ') FROM addresses WHERE user_id = ?) AS places,
                                      (SELECT created_at FROM users WHERE user_id = ?) AS member_since
                               FROM orders WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'iiii', $userId, $userId, $userId, $userId);
mysqli_stmt_execute($stmt);
$numbers = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$newNotes = unreadNotifications($conn, $userId);

// The links: [page, title, small text under it]
$links = [
    ['orders.php', 'My orders', 'Track, rate, or order again'],
    ['location.php', 'Saved places', $numbers['places'] ?? 'Save Home, Work and more'],
    ['shops.php?show=favourites', 'Favourite shops', $numbers['favourites'] ? $numbers['favourites'] . ' saved' : 'Tap ♡ on a shop to save it'],
    ['notifications.php', 'Notifications', $newNotes ? $newNotes . ' new' : 'News about your orders'],
    [BASE_URL . 'account/profile.php', 'Profile and password', 'Name, phone, photo and password'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My account - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body narrow">
        <?= showFlash() ?>

        <section class="box account-head">
            <?php showAvatar($user['name'], $user['photo'], 'avatar avatar-big'); ?>
            <div>
                <h1><?= htmlspecialchars($user['name']) ?></h1>
                <p class="muted"><?= htmlspecialchars($user['email']) ?><?= $user['phone'] ? ' · ' . htmlspecialchars($user['phone']) : '' ?></p>
                <p class="muted">
                    <?php if ($user['latitude'] !== null): ?>
                        Delivering to <?= htmlspecialchars($user['address'] ?: 'your pin on the map') ?>
                        · <a href="location.php?back=account.php">Change</a>
                    <?php else: ?>
                        No delivery spot yet · <a href="location.php?back=account.php">Set your spot</a>
                    <?php endif; ?>
                </p>
                <p class="muted">Member since <?= date('j M Y', strtotime($numbers['member_since'])) ?></p>
            </div>
        </section>

        <div class="account-stats">
            <div class="box"><strong><?= (int) $numbers['orders'] ?></strong><span>Orders</span></div>
            <div class="box"><strong><?= (int) $numbers['delivered'] ?></strong><span>Delivered</span></div>
            <div class="box"><strong><?= money((int) $numbers['spent']) ?></strong><span>Spent</span></div>
            <div class="box"><strong><?= (int) $numbers['favourites'] ?></strong><span>Favourite shops</span></div>
        </div>

        <nav class="box account-links">
            <?php foreach ($links as [$link, $title, $small]): ?>
                <a href="<?= $link ?>">
                    <span>
                        <strong><?= $title ?></strong>
                        <small><?= htmlspecialchars($small) ?></small>
                    </span>
                    <span class="arrow">›</span>
                </a>
            <?php endforeach; ?>
            <a href="<?= BASE_URL ?>account/logout.php" class="logout-link">
                <span><strong>Log out</strong></span>
            </a>
        </nav>
    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
