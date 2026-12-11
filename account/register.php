<?php
require __DIR__ . '/../includes/db.php';

$error = '';

$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
// The home page can send ?role=vendor or ?role=rider to pre-select the type
$role = $_POST['role'] ?? $_GET['role'] ?? 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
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

            // A rider also gets a row for their vehicle and documents (they send them after logging in)
            if ($role === 'rider') {
                $userId = mysqli_insert_id($conn);
                $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO riders (user_id) VALUES (?)');
                mysqli_stmt_bind_param($stmt, 'i', $userId);
                mysqli_stmt_execute($stmt);
            }

            // Go to the login page with a message and the email already filled in
            $_SESSION['login_success'] = 'Account created. Please log in.';
            $_SESSION['login_email'] = $email;
            header('Location: login.php');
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
                    <label for="name">Full name</label>
                    <input type="text" name="name" id="name" class="field icon-user" placeholder="Ram Shrestha" value="<?= htmlspecialchars($name) ?>" required>

                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="field icon-mail" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>" required>

                    <label for="password">Password</label>
                    <input type="password" name="password" id="password" class="field icon-lock" placeholder="At least 6 characters" minlength="6" required>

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
