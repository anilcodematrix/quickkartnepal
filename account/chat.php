<?php
// Chat between the customer and the rider of an order.
// Only those two can write, and only while the order is on its way. The admin can read it.
//   account/chat.php?order=12                   the chat page
//   account/chat.php?order=12&after=40&json=1   new messages after message 40, for js/chat.js (every 4 seconds)
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';
require_once __DIR__ . '/../includes/avatar.php';

$user = requireRole($conn, ['customer', 'rider', 'admin']);
$userId = $user['user_id'];
$orderId = (int) ($_GET['order'] ?? 0);

$stmt = mysqli_prepare($conn, 'SELECT o.order_id, o.user_id, o.rider_id, o.status, o.phone AS customer_phone,
                                      c.name AS customer, c.photo AS customer_photo, r.name AS rider, r.photo AS rider_photo, r.phone AS rider_phone
                               FROM orders o JOIN users c ON c.user_id = o.user_id LEFT JOIN users r ON r.user_id = o.rider_id
                               WHERE o.order_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $orderId);
mysqli_stmt_execute($stmt);
$order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$isAdmin = $user['role'] === 'admin';
$isCustomer = $order && $order['user_id'] === $userId;
$isRider = $order && $order['rider_id'] === $userId;

// The chat starts when a rider has the order
if (!$order || !$order['rider_id'] || (!$isAdmin && !$isCustomer && !$isRider)) {
    flash('That chat was not found.', 'error');
    header('Location: ' . BASE_URL . 'account/dashboard.php');
    exit;
}

$canWrite = !$isAdmin && in_array($order['status'], ['placed', 'preparing', 'ready', 'picked_up']);
$back = $isRider ? BASE_URL . 'rider/index.php' : BASE_URL . 'customer/order.php?id=' . $orderId;
$json = isset($_GET['json']);

// ---------- Send a message ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = trim($_POST['body'] ?? '');
    $error = '';

    if (!tokenOk()) {
        $error = 'Please try again.';
    } elseif (!$canWrite) {
        $error = 'This chat has ended.';
    } elseif ($body === '' || mb_strlen($body) > 500) {
        $error = 'Please write a message (up to 500 letters).';
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO messages (order_id, user_id, body) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'iis', $orderId, $userId, $body);
        mysqli_stmt_execute($stmt);
    }

    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $error === '', 'error' => $error]);
        exit;
    }
    if ($error) {
        flash($error, 'error');
    }
    header('Location: chat.php?order=' . $orderId);
    exit;
}

// ---------- Messages ----------
// Seeing the chat marks the other person's messages as read (not for the admin)
if (!$isAdmin) {
    $stmt = mysqli_prepare($conn, 'UPDATE messages SET read_at = NOW() WHERE order_id = ? AND user_id != ? AND read_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'ii', $orderId, $userId);
    mysqli_stmt_execute($stmt);
}

$after = (int) ($_GET['after'] ?? 0);
$stmt = mysqli_prepare($conn, 'SELECT message_id, user_id, body, created_at FROM messages WHERE order_id = ? AND message_id > ? ORDER BY message_id');
mysqli_stmt_bind_param($stmt, 'ii', $orderId, $after);
mysqli_stmt_execute($stmt);
$messages = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// The customer's messages are on the right for the customer; the rider's on the right for the rider and the admin.
// Messages from a rider who gave the job back are on the left, marked "Earlier rider".
$rightSide = $isCustomer ? $order['user_id'] : $order['rider_id'];

if ($json) {
    $list = [];
    foreach ($messages as $message) {
        $list[] = [
            'id' => $message['message_id'],
            'mine' => $message['user_id'] === $rightSide,
            'old' => $message['user_id'] !== $order['user_id'] && $message['user_id'] !== $order['rider_id'],
            'body' => $message['body'],
            'time' => date('g:i a', strtotime($message['created_at'])),
        ];
    }
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['messages' => $list, 'open' => $canWrite]);
    exit;
}

// The other person in the chat
if ($isCustomer) {
    [$otherName, $otherPhoto, $otherPhone, $otherRole] = [$order['rider'], $order['rider_photo'], $order['rider_phone'], 'Your rider'];
} else {
    [$otherName, $otherPhoto, $otherPhone, $otherRole] = [$order['customer'], $order['customer_photo'], $order['customer_phone'], 'Customer'];
}

// Ready-made messages, one tap to send
$quick = $isRider
    ? ['I am at the shop now.', 'I have your order and I am on my way.', 'I have arrived. Please come out.', 'I can\'t find your house. Please call me.']
    : ['Please call me when you arrive.', 'I am coming out now.', 'Please come to the main gate.', 'Thank you!'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chat · Order #<?= $orderId ?> - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="<?= $isRider ? 'rider-body' : '' ?>">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page chat-page">
        <a href="<?= $back ?>" class="back-link">← Back to order #<?= $orderId ?></a>
        <?= showFlash() ?>

        <section class="box chat-box">
            <div class="chat-head">
                <?php showAvatar($otherName, $otherPhoto); ?>
                <div>
                    <strong><?= htmlspecialchars($isAdmin ? $order['customer'] . ' and ' . $order['rider'] : $otherName) ?></strong>
                    <span class="muted"><?= $isAdmin ? 'Chat on order #' . $orderId : $otherRole . ' · order #' . $orderId ?></span>
                </div>
                <?php if ($canWrite && $otherPhone): ?>
                    <a href="tel:<?= htmlspecialchars($otherPhone) ?>" class="btn btn-outline">Call</a>
                <?php endif; ?>
            </div>

            <div class="chat-list" data-url="chat.php?order=<?= $orderId ?>&json=1" data-last="<?= $messages ? end($messages)['message_id'] : 0 ?>">
                <?php if (!$messages): ?>
                    <p class="chat-empty muted">No messages yet. Say hello!</p>
                <?php endif; ?>
                <?php foreach ($messages as $message): ?>
                    <?php $old = $message['user_id'] !== $order['user_id'] && $message['user_id'] !== $order['rider_id']; ?>
                    <div class="bubble <?= $message['user_id'] === $rightSide ? 'mine' : '' ?> <?= $old ? 'old' : '' ?>">
                        <?php if ($old): ?><span class="bubble-who">Earlier rider</span><?php endif; ?>
                        <?= nl2br(htmlspecialchars($message['body'])) ?>
                        <small><?= date('g:i a', strtotime($message['created_at'])) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($canWrite): ?>
                <div class="quick-replies">
                    <?php foreach ($quick as $text): ?>
                        <button type="button" class="quick-reply"><?= htmlspecialchars($text) ?></button>
                    <?php endforeach; ?>
                </div>
                <form method="post" action="chat.php?order=<?= $orderId ?>" class="chat-form">
                    <?= tokenField() ?>
                    <input type="text" name="body" maxlength="500" placeholder="Write a message…" autocomplete="off" required>
                    <button type="submit" class="btn btn-green">Send</button>
                </form>
            <?php else: ?>
                <p class="note chat-closed"><?= $isAdmin ? 'Admins can read the chat but not write in it.' : 'This order is finished, so the chat has ended.' ?></p>
            <?php endif; ?>
        </section>
    </main>

    <?php if ($isRider): ?>
        <?= riderTabs('index.php') ?>
    <?php endif; ?>
    <script src="<?= asset('js/chat.js') ?>"></script>
</body>
</html>
