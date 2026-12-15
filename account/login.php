<?php
require __DIR__ . '/../includes/db.php';

// A message from Google sign in (google-login.php / google-callback.php)
$error = $_SESSION['login_error'] ?? '';

// After sign up, register.php sends a message and the new email
$success = $_SESSION['login_success'] ?? '';
$email = trim($_POST['email'] ?? $_SESSION['login_email'] ?? '');

unset($_SESSION['login_error'], $_SESSION['login_success'], $_SESSION['login_email']);

// A page that needs a login sends people here with ?next=, so they go back there after logging in
$next = $_GET['next'] ?? '';
if (preg_match('#^(customer|vendor|rider|admin|account)/[a-z-]+\.php(\?[\w=&%+.-]*)?$#', $next) && strpos($next, 'logout') === false) {
    $_SESSION['login_next'] = $next;
}

// requireRole() sends a blocked account here after logging it out
if (isset($_GET['blocked'])) {
    $error = 'This account is blocked. Please contact QuickKart if you think this is a mistake.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, password, role, blocked_at, email_verified_at FROM users WHERE email = ?');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // Accounts made with Google have no password
    if ($user && $user['password'] === null) {
        $error = 'This account was made with Google, so it has no password yet. Please use "Continue with Google". To also log in with a password, set one on your Profile page after logging in.';
    } elseif ($user && password_verify($password, $user['password']) && $user['blocked_at'] !== null) {
        $error = 'This account is blocked. Please contact QuickKart if you think this is a mistake.';
    } elseif ($user && password_verify($password, $user['password']) && $user['email_verified_at'] === null) {
        // The password is right, but the email is not verified yet
        $_SESSION['verify_email'] = $email;
        $notVerified = true;
        $error = 'Please verify your email first. We sent a link to ' . $email . ' when you signed up.';
    } elseif ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];

        $next = loginNext();
        header('Location: ' . ($next ?: 'dashboard.php'));
        exit;
    } else {
        $error = 'Wrong email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <h1>Welcome back</h1>
                <p class="sub">Log in to order from kirana shops near you.</p>

                <?php if ($error): ?>
                    <p class="msg error">
                        <?= htmlspecialchars($error) ?>
                        <?php if (!empty($notVerified)): ?><a href="verify-email.php">Send the link again</a><?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php if ($success): ?>
                    <p class="msg success"><?= htmlspecialchars($success) ?></p>
                <?php endif; ?>

                <form method="post">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="field icon-mail" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>" required>

                    <div class="label-row">
                        <label for="password">Password</label>
                        <a href="forgot-password.php">Forgot password?</a>
                    </div>
                    <input type="password" name="password" id="password" class="field icon-lock" placeholder="Your password" <?= $success ? 'autofocus' : '' ?> required>

                    <button type="submit" class="btn-primary">Log in</button>
                </form>

                <div class="divider">or</div>
                <a href="google-login.php" class="google-btn">
                    <img src="<?= BASE_URL ?>images/google.svg" alt="">
                    Continue with Google
                </a>

                <p class="switch">New here? <a href="register.php">Create an account</a></p>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/password.js') ?>"></script>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
