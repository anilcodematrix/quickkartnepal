<?php
// Forgot password, step 1: the visitor types their email and we email them a link.
// The link opens reset-password.php, where they choose a new password.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/mail.php';
require __DIR__ . '/../includes/reset-email.php';

// Already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// A random token we put in the form, so other websites cannot send it
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

$error = '';
$sent = false;
$email = trim($_POST['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        $error = 'Something went wrong. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif (!mailIsSetUp()) {
        $error = 'Password reset emails are not set up yet. Add your Gmail details to config/mail-config.php (see README).';
    } else {
        // just_sent is 1 if we already sent a link in the last 2 minutes
        $stmt = mysqli_prepare($conn, 'SELECT user_id, name, reset_expires > NOW() + INTERVAL 28 MINUTE AS just_sent FROM users WHERE email = ?');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($user && !$user['just_sent']) {
            // A long random code for the link. Like a password, we save only its hash.
            $code = bin2hex(random_bytes(32));
            $hash = hash('sha256', $code);

            // The link works for 30 minutes. A new link replaces the old one.
            $stmt = mysqli_prepare($conn, 'UPDATE users SET reset_code_hash = ?, reset_expires = NOW() + INTERVAL 30 MINUTE WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $hash, $user['user_id']);
            mysqli_stmt_execute($stmt);

            $link = SITE_URL . '/account/reset-password.php?code=' . $code;

            // Plain version of the email (the HTML version is in reset-email.php)
            $text = "Namaste " . $user['name'] . ",\n\n"
                . "Someone asked to reset the password for your QuickKart Nepal account.\n\n"
                . "Open this link to choose a new password:\n"
                . $link . "\n\n"
                . "The link works for 30 minutes and only once.\n"
                . "If you did not ask for this, you can ignore this email. Your password will not change.\n\n"
                . "QuickKart Nepal";

            sendMail($email, 'Reset your QuickKart Nepal password', $text, resetEmailHtml($user['name'], $link));
        }

        // Same message whether the email has an account or not,
        // so nobody can use this form to find out who has an account
        $sent = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <?php if ($sent): ?>
                    <div class="big-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                    </div>
                    <h1>Check your email</h1>
                    <p class="sub">If <strong><?= htmlspecialchars($email) ?></strong> has a QuickKart account, we have sent it a link to reset the password. The link works for 30 minutes.</p>
                    <p class="note">Can't find it? Look in your Spam folder, or wait 2 minutes and <a href="forgot-password.php">try again</a>.</p>

                    <a href="login.php" class="btn-primary">Back to log in</a>
                <?php else: ?>
                    <h1>Forgot password?</h1>
                    <p class="sub">Type the email you signed up with. We will send you a link to choose a new password.</p>

                    <?php if ($error): ?>
                        <p class="msg error"><?= htmlspecialchars($error) ?></p>
                    <?php endif; ?>

                    <form method="post">
                        <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                        <label for="email">Email</label>
                        <input type="email" name="email" id="email" class="field icon-mail" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>" autofocus required>

                        <button type="submit" class="btn-primary">Send reset link</button>
                    </form>

                    <p class="switch">Remembered it? <a href="login.php">Log in</a></p>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
