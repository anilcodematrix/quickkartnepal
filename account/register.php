<?php
// Sign up with a password. The person types the password twice, and gets a "Verify your email" email;
// they can log in after clicking the link in it (account/verify-email.php).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/account-emails.php';

// A random token we put in the form, so other websites cannot send it
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

$error = '';

$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
// The home page can send ?role=vendor or ?role=rider to pre-select the type
$role = $_POST['role'] ?? $_GET['role'] ?? 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        $error = 'Something went wrong. Please try again.';
    } elseif ($name === '' || $email === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } elseif (mb_strlen($name) > 100) {
        $error = 'Name is too long.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $error = 'Please enter a valid email.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords are not the same.';
    } elseif (!in_array($role, ['customer', 'vendor', 'rider'])) {
        $error = 'Please choose an account type.';
    } else {
        // Is this email already used?
        $stmt = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ?');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            $error = 'This email is already registered.';
        } else {
            // Never save the real password, only its hash
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare($conn, 'INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'ssss', $name, $email, $hash, $role);
            mysqli_stmt_execute($stmt);
            $userId = mysqli_insert_id($conn);

            // A rider also gets a row for their vehicle and documents (they send them after logging in)
            if ($role === 'rider') {
                $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO riders (user_id) VALUES (?)');
                mysqli_stmt_bind_param($stmt, 'i', $userId);
                mysqli_stmt_execute($stmt);
            }

            // Send the "Verify your email" email, then show "Check your email"
            $sent = sendVerifyEmail($conn, ['user_id' => $userId, 'name' => $name, 'email' => $email]);
            $_SESSION['verify_email'] = $email;
            $_SESSION['verify_sent'] = $sent;
            header('Location: verify-email.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign up - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <h1>Create your account</h1>
                <p class="sub">It takes less than a minute.</p>

                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form method="post">
                    <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                    <label for="name">Full name</label>
                    <input type="text" name="name" id="name" class="field icon-user" placeholder="Ram Shrestha" value="<?= htmlspecialchars($name) ?>" required>

                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="field icon-mail" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>" required>

                    <label for="password">Password</label>
                    <input type="password" name="password" id="password" class="field icon-lock" placeholder="At least 6 characters" minlength="6" autocomplete="new-password" required>

                    <label for="confirm_password">Type it again</label>
                    <input type="password" name="confirm_password" id="confirm_password" class="field icon-lock" placeholder="Same password again" minlength="6" autocomplete="new-password" required>
                    <p class="match-note" hidden>The two passwords are not the same yet.</p>

                    <?php include __DIR__ . '/../includes/role-cards.php'; ?>

                    <button type="submit" class="btn-primary">Sign up</button>
                </form>

                <div class="divider">or</div>
                <a href="google-login.php" class="google-btn">
                    <img src="<?= BASE_URL ?>images/google.svg" alt="">
                    Sign up with Google
                </a>
                <p class="hint">After Google, you choose customer, shop owner or rider.</p>

                <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/password.js') ?>"></script>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
