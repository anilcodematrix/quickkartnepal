<?php
require 'db.php';

// Only logged in customers can see this page
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SESSION['role'] !== 'customer') {
    header('Location: dashboard.php');
    exit;
}

// Name, email and photo for the top bar
$stmt = mysqli_prepare($conn, 'SELECT name, email, photo FROM users WHERE user_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// The account was deleted while still logged in
if (!$user) {
    header('Location: logout.php');
    exit;
}

$firstName = explode(' ', $user['name'])[0];

// Shops, nearest first. The search box filters them by name.
$search = trim($_GET['q'] ?? '');

if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = mysqli_prepare($conn, 'SELECT * FROM shops WHERE name LIKE ? OR name_np LIKE ? ORDER BY distance_km');
    mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
    mysqli_stmt_execute($stmt);
    $shops = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
} else {
    $result = mysqli_query($conn, 'SELECT * FROM shops ORDER BY distance_km');
    $shops = mysqli_fetch_all($result, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My dashboard - QuickKart Nepal</title>
    <link rel="stylesheet" href="home.css">
    <link rel="stylesheet" href="customer.css">
</head>
<body>

    <header class="nav">
        <div class="container nav-inner">
            <a href="customer.php" class="brand">
                <img src="images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>

            <nav class="links">
                <a href="#shops">Shops</a>
                <a href="profile.php#orders">My orders</a>
                <a href="profile.php">Profile</a>
            </nav>

            <div class="nav-buttons">
                <?php include 'user-menu.php'; ?>
            </div>
        </div>
    </header>

    <section class="welcome">
        <div class="container">
            <h1>Namaste, <?= htmlspecialchars($firstName) ?></h1>
            <p class="nepali">आज के चाहियो?</p>

            <form method="get" action="customer.php#shops" class="search">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search for a shop">
                <button type="submit" class="btn btn-green">Search</button>
            </form>
        </div>
    </section>

    <section class="section container last-section" id="shops">
        <h2>Kirana shops near Tokha</h2>

        <?php if ($search !== ''): ?>
            <p class="result-line">
                <?= count($shops) ?> found for "<?= htmlspecialchars($search) ?>" ·
                <a href="customer.php#shops">Show all shops</a>
            </p>
        <?php endif; ?>

        <?php if (count($shops) === 0): ?>
            <div class="box empty">No shop matches your search.</div>
        <?php else: ?>
            <div class="shops">
                <?php foreach ($shops as $i => $shop): ?>
                    <?php include 'shop-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <footer class="footer">
        <div class="container footer-inner">
            <a href="customer.php" class="brand">
                <img src="images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>
            <p>© 2026 QuickKart Nepal</p>
        </div>
    </footer>

</body>
</html>
