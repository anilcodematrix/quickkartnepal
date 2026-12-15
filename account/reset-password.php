<?php
// Forgot password, step 2: the link in the email opens this page.
// If the code in the link is right and not older than 30 minutes, they choose a new password.
require __DIR__ . '/../includes/db.php';

// A random token we put in the form, so other websites cannot send it
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

// Find the account that this link belongs to
$code = $_GET['code'] ?? '';
$user = null;

if (preg_match('/^[0-9a-f]{64}$/', $code)) {
    $hash = hash('sha256', $code);

    $stmt = mysqli_prepare($conn, 'SELECT user_id, email FROM users WHERE reset_code_hash = ? AND reset_expires > NOW()');
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$error = '';

if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        $error = 'Something went wrong. Please try again.';
    } elseif (strlen($new) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $error = 'The two passwords are not the same.';
    } else {
        // Save the new password and remove the code, so the link cannot be used again
        $newHash = password_hash($new, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn, 'UPDATE users SET password = ?, reset_code_hash = NULL, reset_expires = NULL,
                                       email_verified_at = COALESCE(email_verified_at, NOW()), verify_code_hash = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $newHash, $user['user_id']);
        mysqli_stmt_execute($stmt);

        // Go to the login page with a message and the email already filled in
        $_SESSION['login_success'] = 'Password changed. Please log in with your new password.';
        $_SESSION['login_email'] = $user['email'];
        header('Location: login.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a new password - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <?php if (!$user): ?>
                    <h1>This link does not work</h1>
                    <p class="sub">The link is wrong, was already used, or is older than 30 minutes.</p>

                    <a href="forgot-password.php" class="btn-primary">Send me a new link</a>
                    <p class="switch"><a href="login.php">Back to log in</a></p>
                <?php else: ?>
                    <h1>Choose a new password</h1>
                    <p class="sub">For <strong><?= htmlspecialchars($user['email']) ?></strong></p>

                    <?php if ($error): ?>
                        <p class="msg error"><?= htmlspecialchars($error) ?></p>
                    <?php endif; ?>

                    <form method="post">
                        <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                        <label for="new_password">New password</label>
                        <input type="password" name="new_password" id="new_password" class="field icon-lock" placeholder="At least 6 characters" minlength="6" autofocus required>

                        <label for="confirm_password">Type it again</label>
                        <input type="password" name="confirm_password" id="confirm_password" class="field icon-lock" placeholder="Same password again" minlength="6" required>

                        <button type="submit" class="btn-primary">Save new password</button>
                    </form>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/password.js') ?>"></script>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
