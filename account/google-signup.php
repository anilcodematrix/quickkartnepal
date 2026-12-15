<?php
// "Continue with Google", step 3 (only for new people).
// google-callback.php sends them here with their Google name and email.
// They must choose customer, shop owner or rider and fill in their details.
// The account is made only when they send this form.
require __DIR__ . '/../includes/db.php';

// Already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// "Cancel": forget the Google details and go back to the sign up page
if (isset($_GET['cancel'])) {
    unset($_SESSION['google_signup']);
    header('Location: register.php');
    exit;
}

// Nothing from Google: they did not come from google-callback.php
$google = $_SESSION['google_signup'] ?? null;

if (!$google) {
    header('Location: register.php');
    exit;
}

// A random token we put in the form, so other websites cannot send it
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

$error = '';

// The name starts as the one from Google; they can change it
$name = trim($_POST['name'] ?? $google['name']);
$phone = trim($_POST['phone'] ?? '');
// No account type is chosen at first, so they have to pick one
$role = $_POST['role'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        $error = 'Something went wrong. Please try again.';
    } elseif ($name === '' || $phone === '') {
        $error = 'Please fill in all fields.';
    } elseif (mb_strlen($name) > 100) {
        $error = 'Name is too long.';
    } elseif (!preg_match('/^9\d{9}$/', $phone)) {
        $error = 'Please enter a 10 digit mobile number, like 98XXXXXXXX.';
    } elseif (!in_array($role, ['customer', 'vendor', 'rider'])) {
        $error = 'Please choose an account type.';
    } else {
        // Someone may have made an account with this email or Google account in the meantime
        $stmt = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ? OR google_id = ?');
        mysqli_stmt_bind_param($stmt, 'ss', $google['email'], $google['google_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            unset($_SESSION['google_signup']);
            $_SESSION['login_error'] = 'This Google account already has an account here. Please log in.';
            header('Location: login.php');
            exit;
        }

        // Make the account. It has no password because they sign in with Google.
        // Google has checked the email already, so it counts as verified
        $stmt = mysqli_prepare($conn, 'INSERT INTO users (name, email, phone, google_id, role, email_verified_at) VALUES (?, ?, ?, ?, ?, NOW())');
        mysqli_stmt_bind_param($stmt, 'sssss', $name, $google['email'], $phone, $google['google_id'], $role);
        mysqli_stmt_execute($stmt);

        // Log them in
        $userId = mysqli_insert_id($conn);

        // A rider also gets a row for their vehicle and documents (they send them on their Account page)
        if ($role === 'rider') {
            $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO riders (user_id) VALUES (?)');
            mysqli_stmt_bind_param($stmt, 'i', $userId);
            mysqli_stmt_execute($stmt);
        }
        unset($_SESSION['google_signup']);
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['name'] = $name;
        $_SESSION['role'] = $role;

        header('Location: dashboard.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Finish signing up - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body>
    <div class="auth-page">
        <?php include __DIR__ . '/../includes/auth-side.php'; ?>

        <main class="auth-main">
            <div class="form-card">
                <h1>Finish signing up</h1>
                <p class="sub">Just a few details and your account is ready.</p>

                <!-- The Google account they picked -->
                <div class="google-account">
                    <img src="<?= BASE_URL ?>images/google.svg" alt="">
                    <span>
                        <small>Signed in with Google</small>
                        <?= htmlspecialchars($google['email']) ?>
                    </span>
                </div>

                <?php if ($error): ?>
                    <p class="msg error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form method="post">
                    <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">

                    <label for="name">Full name</label>
                    <input type="text" name="name" id="name" class="field icon-user" placeholder="Ram Shrestha" value="<?= htmlspecialchars($name) ?>" maxlength="100" required>

                    <label for="phone">Mobile number</label>
                    <input type="tel" name="phone" id="phone" class="field icon-phone" placeholder="98XXXXXXXX" value="<?= htmlspecialchars($phone) ?>" maxlength="10" pattern="9[0-9]{9}" title="10 digit mobile number, like 98XXXXXXXX" required>

                    <?php include __DIR__ . '/../includes/role-cards.php'; ?>

                    <button type="submit" class="btn-primary">Create my account</button>
                </form>

                <p class="switch">Not your account? <a href="google-signup.php?cancel=1">Cancel</a></p>
            </div>
        </main>
    </div>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
