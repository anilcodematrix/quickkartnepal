<?php
require 'db.php';

$error = '';
$success = '';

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
        $stmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ?');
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

            $success = 'Account created. You can log in now.';
            $name = $email = '';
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
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="card">
        <h1 class="logo"><a href="index.php">QuickKart <span>Nepal</span></a></h1>
        <h2>Create an account</h2>

        <?php if ($error): ?>
            <p class="msg error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <?php if ($success): ?>
            <p class="msg success"><?= htmlspecialchars($success) ?></p>
        <?php endif; ?>

        <form method="post">
            <label>Full name</label>
            <input type="text" name="name" value="<?= htmlspecialchars($name) ?>" required>

            <label>Email</label>
            <input type="email" name="email" value="<?= htmlspecialchars($email) ?>" required>

            <label>Password</label>
            <input type="password" name="password" minlength="6" required>

            <label>Account type</label>
            <select name="role">
                <option value="customer" <?= $role === 'customer' ? 'selected' : '' ?>>Customer</option>
                <option value="vendor" <?= $role === 'vendor' ? 'selected' : '' ?>>Vendor (shop owner)</option>
                <option value="rider" <?= $role === 'rider' ? 'selected' : '' ?>>Rider</option>
            </select>

            <button type="submit">Sign up</button>
        </form>

        <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
    </div>
</body>
</html>
