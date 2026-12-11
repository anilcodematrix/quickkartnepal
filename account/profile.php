<?php
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/avatar.php';

// Only logged in users can see this page
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// A random token we put in every form here.
// Other websites don't know it, so they can't send these forms for you.
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

$stmt = mysqli_prepare($conn, 'SELECT name, email, phone, address, photo, google_id, password, role, created_at FROM users WHERE user_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// The account was deleted while still logged in
if (!$user) {
    header('Location: logout.php');
    exit;
}

$photoError = $photoSuccess = '';
$detailsError = $detailsSuccess = '';
$passwordError = $passwordSuccess = '';

// What the details form shows. After a failed save it shows what was typed.
$values = $user;

$form = $_POST['form'] ?? '';
$tokenOk = hash_equals($_SESSION['token'], $_POST['token'] ?? '');

// Save name, email, phone and address
if ($form === 'details') {
    $values['name'] = trim($_POST['name'] ?? '');
    $values['email'] = trim($_POST['email'] ?? '');
    $values['phone'] = trim($_POST['phone'] ?? '');
    $values['address'] = trim($_POST['address'] ?? '');

    if (!$tokenOk) {
        $detailsError = 'Something went wrong. Please try again.';
    } elseif ($values['name'] === '' || $values['email'] === '') {
        $detailsError = 'Name and email are required.';
    } elseif (mb_strlen($values['name']) > 100) {
        $detailsError = 'Name is too long.';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 150) {
        $detailsError = 'Please enter a valid email.';
    } elseif ($values['phone'] !== '' && !preg_match('/^9\d{9}$/', $values['phone'])) {
        $detailsError = 'Phone must be a 10 digit mobile number, like 98XXXXXXXX.';
    } elseif (mb_strlen($values['address']) > 255) {
        $detailsError = 'Address is too long.';
    } else {
        // Is this email used by another account?
        $stmt = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ? AND user_id != ?');
        mysqli_stmt_bind_param($stmt, 'si', $values['email'], $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            $detailsError = 'This email is already used by another account.';
        } else {
            // Empty phone or address is saved as NULL
            $phone = $values['phone'] === '' ? null : $values['phone'];
            $address = $values['address'] === '' ? null : $values['address'];

            $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, email = ?, phone = ?, address = ? WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'ssssi', $values['name'], $values['email'], $phone, $address, $userId);
            mysqli_stmt_execute($stmt);

            $user = array_merge($user, $values);
            $_SESSION['name'] = $user['name'];
            $detailsSuccess = 'Your details have been saved.';
        }
    }
}

// Change the password, or set one for Google accounts that don't have one
if ($form === 'password') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $hadPassword = $user['password'] !== null;

    if (!$tokenOk) {
        $passwordError = 'Something went wrong. Please try again.';
    } elseif ($hadPassword && !password_verify($current, $user['password'])) {
        $passwordError = 'Your current password is wrong.';
    } elseif (strlen($new) < 6) {
        $passwordError = 'New password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $passwordError = 'The two new passwords are not the same.';
    } elseif ($hadPassword && password_verify($new, $user['password'])) {
        $passwordError = 'New password must be different from your current one.';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn, 'UPDATE users SET password = ? WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $hash, $userId);
        mysqli_stmt_execute($stmt);

        session_regenerate_id(true);
        $user['password'] = $hash;

        if ($hadPassword) {
            $passwordSuccess = 'Your password has been changed.';
        } else {
            $passwordSuccess = 'Password set. You can now also log in with your email and password.';
        }
    }
}

// Delete a photo file we saved before. Only files inside uploads/profile/ are touched.
function deletePhoto($path)
{
    if ($path && $path === 'uploads/profile/' . basename($path) && is_file(dirname(__DIR__) . '/' . $path)) {
        unlink(dirname(__DIR__) . '/' . $path);
    }
}

// Upload a new profile photo, or remove it
if ($form === 'photo') {
    $file = $_FILES['photo'] ?? null;

    if (!$tokenOk) {
        $photoError = 'Something went wrong. Please try again.';
    } elseif (isset($_POST['remove'])) {
        deletePhoto($user['photo']);

        $stmt = mysqli_prepare($conn, 'UPDATE users SET photo = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);

        $user['photo'] = null;
        $photoSuccess = 'Your photo has been removed.';
    } elseif (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $photoError = 'Please choose a photo first.';
    } elseif ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['size'] > 2 * 1024 * 1024) {
        $photoError = 'The photo must be smaller than 2 MB.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $photoError = 'Upload failed. Please try again.';
    } else {
        // Check that the file really is a picture, and which kind
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $image = getimagesize($file['tmp_name']);
        $mime = $image['mime'] ?? '';

        if (!isset($types[$mime])) {
            $photoError = 'Please choose a JPG, PNG or WEBP picture.';
        } else {
            // A new random file name, e.g. uploads/profile/user_11_a3f9c2d1.jpg
            $path = 'uploads/profile/user_' . $userId . '_' . bin2hex(random_bytes(4)) . '.' . $types[$mime];

            if (move_uploaded_file($file['tmp_name'], dirname(__DIR__) . '/' . $path)) {
                deletePhoto($user['photo']);

                $stmt = mysqli_prepare($conn, 'UPDATE users SET photo = ? WHERE user_id = ?');
                mysqli_stmt_bind_param($stmt, 'si', $path, $userId);
                mysqli_stmt_execute($stmt);

                $user['photo'] = $path;
                $photoSuccess = 'Your new photo has been saved.';
            } else {
                $photoError = 'Could not save the photo. Please try again.';
            }
        }
    }
}

$hasPassword = $user['password'] !== null;

// A customer's orders, newest first
$orders = [];
if ($user['role'] === 'customer') {
    $stmt = mysqli_prepare($conn, 'SELECT o.order_id, o.status, o.total, o.created_at,
                                          (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = o.order_id) AS items,
                                          (SELECT COUNT(*) FROM order_shops os WHERE os.order_id = o.order_id) AS shops
                                   FROM orders o WHERE o.user_id = ? ORDER BY o.order_id DESC');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My profile - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <section class="section container last-section">
        <h1 class="page-title">My profile</h1>
        <p class="page-sub">
            <?= ucfirst($user['role']) ?> account · member since <?= date('d M Y', strtotime($user['created_at'])) ?>
        </p>

        <!-- Photo and saved details -->
        <div class="box account-box">
            <h2>My account</h2>

            <?php if ($photoError): ?>
                <p class="msg error"><?= htmlspecialchars($photoError) ?></p>
            <?php endif; ?>
            <?php if ($photoSuccess): ?>
                <p class="msg success"><?= htmlspecialchars($photoSuccess) ?></p>
            <?php endif; ?>

            <div class="account-grid">
                <div class="photo-row">
                    <?php showAvatar($user['name'], $user['photo'], 'avatar avatar-big'); ?>

                    <form method="post" enctype="multipart/form-data" class="photo-form">
                        <input type="hidden" name="form" value="photo">
                        <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                        <p class="note">JPG, PNG or WEBP, smaller than 2 MB.</p>

                        <button type="submit" class="btn btn-green">Upload photo</button>
                        <?php if ($user['photo']): ?>
                            <button type="submit" name="remove" value="1" class="btn btn-outline">Remove photo</button>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="account">
                    <p><span>Name</span> <?= htmlspecialchars($user['name']) ?></p>
                    <p><span>Email</span> <?= htmlspecialchars($user['email']) ?></p>
                    <p><span>Phone</span> <?= $user['phone'] ? htmlspecialchars($user['phone']) : 'Not added yet' ?></p>
                    <p><span>Delivery address</span> <?= $user['address'] ? htmlspecialchars($user['address']) : 'Not added yet' ?></p>
                    <p><span>Member since</span> <?= date('d M Y', strtotime($user['created_at'])) ?></p>
                </div>
            </div>
        </div>

        <div class="profile-grid">
            <div>
                <div class="box">
                    <h2>My details</h2>

                    <?php if ($detailsError): ?>
                        <p class="msg error"><?= htmlspecialchars($detailsError) ?></p>
                    <?php endif; ?>
                    <?php if ($detailsSuccess): ?>
                        <p class="msg success"><?= htmlspecialchars($detailsSuccess) ?></p>
                    <?php endif; ?>

                    <form method="post" class="form">
                        <input type="hidden" name="form" value="details">
                        <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                        <label>Full name</label>
                        <input type="text" name="name" value="<?= htmlspecialchars($values['name']) ?>" maxlength="100" required>

                        <label>Email</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($values['email']) ?>" maxlength="150" required>

                        <label>Phone <span class="optional">(optional)</span></label>
                        <input type="tel" name="phone" value="<?= htmlspecialchars($values['phone'] ?? '') ?>" placeholder="98XXXXXXXX" maxlength="10">

                        <label>Delivery address <span class="optional">(optional)</span></label>
                        <input type="text" name="address" value="<?= htmlspecialchars($values['address'] ?? '') ?>" placeholder="e.g. Tokha-8, Kathmandu" maxlength="255">

                        <button type="submit" class="btn btn-green">Save changes</button>
                    </form>
                </div>
            </div>

            <div>
                <div class="box">
                    <h2><?= $hasPassword ? 'Change password' : 'Set a password' ?></h2>

                    <?php if ($passwordError): ?>
                        <p class="msg error"><?= htmlspecialchars($passwordError) ?></p>
                    <?php endif; ?>
                    <?php if ($passwordSuccess): ?>
                        <p class="msg success"><?= htmlspecialchars($passwordSuccess) ?></p>
                    <?php endif; ?>

                    <?php if (!$hasPassword): ?>
                        <p class="note">You signed up with Google, so you don't have a password yet. Set one if you also want to log in with your email.</p>
                    <?php endif; ?>

                    <form method="post" class="form">
                        <input type="hidden" name="form" value="password">
                        <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                        <?php if ($hasPassword): ?>
                            <label>Current password</label>
                            <input type="password" name="current_password" required>
                        <?php endif; ?>

                        <label>New password</label>
                        <input type="password" name="new_password" minlength="6" required>

                        <label>Type the new password again</label>
                        <input type="password" name="confirm_password" minlength="6" required>

                        <button type="submit" class="btn btn-green"><?= $hasPassword ? 'Change password' : 'Set password' ?></button>
                    </form>
                </div>

                <div class="box">
                    <h2>How you log in</h2>
                    <div class="methods">
                        <p>
                            Email and password
                            <span class="tag <?= $hasPassword ? 'on' : 'off' ?>"><?= $hasPassword ? 'On' : 'Not set' ?></span>
                        </p>
                        <?php if ($user['role'] === 'customer' || $user['google_id']): ?>
                            <p>
                                Google
                                <span class="tag <?= $user['google_id'] ? 'on' : 'off' ?>"><?= $user['google_id'] ? 'Connected' : 'Not connected' ?></span>
                            </p>
                        <?php endif; ?>
                    </div>

                    <?php if ($user['role'] === 'customer' && !$user['google_id']): ?>
                        <p class="note">To connect Google, log out and click "Continue with Google" with a Google account that uses this same email.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($user['role'] === 'customer'): ?>
            <div class="box orders-box" id="orders">
                <h2>My orders</h2>

                <?php if (!$orders): ?>
                    <p class="empty">You have not placed any orders yet. <a href="<?= BASE_URL ?>customer/index.php">Start shopping</a></p>
                <?php else: ?>
                    <?php foreach ($orders as $order): ?>
                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                            <span>
                                <strong>Order #<?= $order['order_id'] ?></strong>
                                <span class="muted"><?= date('j M Y', strtotime($order['created_at'])) ?> · <?= $order['items'] ?> <?= $order['items'] == 1 ? 'item' : 'items' ?> from <?= $order['shops'] ?> <?= $order['shops'] == 1 ? 'shop' : 'shops' ?></span>
                            </span>
                            <?= orderStatus($order['status']) ?>
                            <strong><?= money($order['total']) ?></strong>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?= asset('js/password.js') ?>"></script>
</body>
</html>
