<?php
// The customer's notifications (the bell at the top): what happened to their orders, newest first.
// Opening this page marks them as seen, so the red number on the bell goes away.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');

$stmt = mysqli_prepare($conn, 'SELECT notification_id, message, link, read_at, created_at FROM notifications
                               WHERE user_id = ? ORDER BY notification_id DESC LIMIT 50');
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);
$notes = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// Seen now (the list above still shows which ones were new)
$stmt = mysqli_prepare($conn, 'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL');
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);

// "5 min ago", "3 h ago", "12 Dec"
function timeAgo($time)
{
    $seconds = time() - strtotime($time);
    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds < 3600) {
        return floor($seconds / 60) . ' min ago';
    }
    if ($seconds < 86400) {
        return floor($seconds / 3600) . ' h ago';
    }
    return date('j M, g:i a', strtotime($time));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="container page-body narrow">
        <h1 class="page-title">Notifications</h1>
        <p class="page-sub">News about your orders: when a shop accepts, when the rider is coming, and when it is delivered.</p>

        <section class="box notes-box">
            <?php if (!$notes): ?>
                <p class="empty">Nothing yet. When you order, news about it shows here.</p>
            <?php endif; ?>
            <?php foreach ($notes as $note): ?>
                <a href="<?= BASE_URL . htmlspecialchars($note['link'] ?? 'customer/orders.php') ?>" class="note-row <?= $note['read_at'] === null ? 'new' : '' ?>">
                    <span class="note-dot"></span>
                    <span class="note-text">
                        <?= htmlspecialchars($note['message']) ?>
                        <small><?= timeAgo($note['created_at']) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </section>
    </main>

    <?php $navTab = ''; include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
