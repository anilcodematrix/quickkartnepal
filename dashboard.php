<?php
require 'db.php';

// Only logged in users can see this page
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Customers have their own dashboard
if ($_SESSION['role'] === 'customer') {
    header('Location: customer.php');
    exit;
}

// The admin can see everyone who has signed up
$users = [];
if ($_SESSION['role'] === 'admin') {
    $result = mysqli_query($conn, 'SELECT name, email, role, created_at FROM users ORDER BY user_id DESC');
    $users = mysqli_fetch_all($result, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - QuickKart Nepal</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="card wide">
        <h1 class="logo">QuickKart <span>Nepal</span></h1>
        <h2>Welcome, <?= htmlspecialchars($_SESSION['name']) ?>!</h2>
        <p>You are logged in as <span class="badge"><?= htmlspecialchars($_SESSION['role']) ?></span></p>

        <?php if ($_SESSION['role'] === 'admin'): ?>
            <h3>All users</h3>
            <table>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Joined</th>
                </tr>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['name']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><?= htmlspecialchars($u['role']) ?></td>
                        <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <a class="button" href="profile.php">My profile</a>
        <a class="button" href="logout.php">Log out</a>
    </div>
</body>
</html>
