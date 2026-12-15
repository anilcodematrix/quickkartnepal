<?php
// Email verification.
//   verify-email.php?code=...   the link in the "Verify your email" email: marks the email as verified
//   verify-email.php            "Check your email" (after sign up, or when an unverified account tries to log in),
//                               with a button to send the link again (at most once a minute)
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/account-emails.php';

// A random token we put in the form, so other websites cannot send it
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

$error = '';
$notice = '';
$email = trim($_POST['email'] ?? $_SESSION['verify_email'] ?? '');

// ---------- The link from the email ----------
if (isset($_GET['code'])) {
    $hash = hash('sha256', (string) $_GET['code']);

    // The link works for 24 hours and only once
    $stmt = mysqli_prepare($conn, 'SELECT user_id, email FROM users
                                   WHERE verify_code_hash = ? AND email_verified_at IS NULL AND verify_sent_at > NOW() - INTERVAL 24 HOUR');
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($user) {
        $stmt = mysqli_prepare($conn, 'UPDATE users SET email_verified_at = NOW(), verify_code_hash = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
        mysqli_stmt_execute($stmt);

        unset($_SESSION['verify_email'], $_SESSION['verify_sent']);
        $_SESSION['login_success'] = 'Your email is verified. You can log in now.';
        $_SESSION['login_email'] = $user['email'];
        header('Location: login.php');
        exit;
    }

    $error = 'This link has expired or was used already. If your email is not verified yet, send a new link below.';
}

// ---------- Send the link again ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        $error = 'Something went wrong. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } else {
        // recent is 1 if a link was sent in the last minute
        $stmt = mysqli_prepare($conn, 'SELECT user_id, name, email, verify_sent_at > NOW() - INTERVAL 1 MINUTE AS recent
                                       FROM users WHERE email = ? AND email_verified_at IS NULL AND password IS NOT NULL');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($user && $user['recent']) {
            $error = 'We sent a link less than a minute ago. Please check your inbox and Spam folder, then try again in a minute.';
        } else {
            if ($user) {
                $_SESSION['verify_sent'] = sendVerifyEmail($conn, $user);
            }
            $_SESSION['verify_email'] = $email;
            // Same message whether the email has an account or not, so nobody can use this to find out who has one
            $notice = 'If ' . $email . ' has an account that is not verified yet, we have sent it a new link.';
        }
    }
}

$sent = $_SESSION['verify_sent'] ?? true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify your email - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <div class="big-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                </div>
                <h1>Check your email</h1>

                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php elseif ($notice): ?>
                    <p class="msg success"><?= htmlspecialchars($notice) ?></p>
                <?php endif; ?>

                <?php if ($email !== '' && !$sent): ?>
                    <p class="msg error">We could not send the email right now. Try "Send the link again" in a minute.
                        If it still does not come, ask QuickKart to verify your account.</p>
                <?php elseif ($email !== '' && !$error && !$notice): ?>
                    <p class="sub">We sent a link to <strong><?= htmlspecialchars($email) ?></strong>. Click it to verify your email, then log in.
                        The link works for 24 hours.</p>
                <?php elseif (!$error && !$notice): ?>
                    <p class="sub">When you sign up, we send you a link to verify your email. Type your email to get a new link.</p>
                <?php endif; ?>

                <p class="note">Can't find it? Look in your Spam folder. It can take a minute to arrive.</p>

                <form method="post" action="verify-email.php">
                    <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="field icon-mail" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>" required>
                    <button type="submit" class="btn-primary">Send the link again</button>
                </form>

                <p class="switch">Verified already? <a href="login.php">Log in</a></p>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
