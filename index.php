<?php
// Home page. Anyone can see it.
session_start();
$loggedIn = isset($_SESSION['user_id']);

// Sample shops for now. Later these will come from the database.
// Put a photo in images/shops/ with the same file name and it shows on the card.
$shops = [
    ['name' => 'Shrestha Kirana Pasal', 'nepali' => 'श्रेष्ठ किराना पसल', 'photo' => 'images/shops/shop1.jpg', 'initials' => 'SK', 'bg' => 'green-bg',  'km' => '0.8 km'],
    ['name' => 'Maharjan Fresh Store',  'nepali' => 'महर्जन फ्रेस स्टोर',  'photo' => 'images/shops/shop2.jpg', 'initials' => 'MF', 'bg' => 'yellow-bg', 'km' => '1.2 km'],
    ['name' => 'Sharma General Store',  'nepali' => 'शर्मा जनरल स्टोर',   'photo' => 'images/shops/shop3.jpg', 'initials' => 'SG', 'bg' => 'blue-bg',   'km' => '1.9 km'],
    ['name' => 'Newa Fresh Mart',       'nepali' => 'नेवा फ्रेस मार्ट',     'photo' => 'images/shops/shop4.jpg', 'initials' => 'NF', 'bg' => 'purple-bg', 'km' => '2.4 km'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QuickKart Nepal</title>
    <link rel="stylesheet" href="home.css">
</head>
<body>

    <header class="nav">
        <div class="container nav-inner">
            <a href="index.php" class="brand">
                <img src="images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>

            <nav class="links">
                <a href="#shops">Shops</a>
                <a href="#how">How it works</a>
                <a href="#join">Sell or deliver</a>
            </nav>

            <div class="nav-buttons">
                <?php if ($loggedIn): ?>
                    <a href="dashboard.php" class="btn btn-green">Dashboard</a>
                    <a href="logout.php" class="btn btn-outline">Log out</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline">Log in</a>
                    <a href="register.php" class="btn btn-green">Sign up</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <section class="hero">
        <div class="container hero-inner">
            <div class="hero-text">
                <h1>Your local kirana shop, now online</h1>
                <p class="nepali">तपाईंको नजिकको किराना पसल, अब अनलाइन</p>
                <p class="lead">Order rice, dal, milk, eggs and vegetables from shops near you. Pay with Khalti, eSewa or cash when it arrives.</p>
            </div>

            <div class="login-card">
                <?php if ($loggedIn): ?>
                    <h2>Hi, <?= htmlspecialchars($_SESSION['name']) ?></h2>
                    <p class="muted">You are logged in as <?= htmlspecialchars($_SESSION['role']) ?>.</p>
                    <a href="dashboard.php" class="btn btn-green btn-full">Go to dashboard</a>
                <?php else: ?>
                    <h2>Log in</h2>

                    <form method="post" action="login.php">
                        <label>Email</label>
                        <input type="email" name="email" required>

                        <label>Password</label>
                        <input type="password" name="password" required>

                        <button type="submit" class="btn btn-green btn-full">Log in</button>
                    </form>

                    <p class="small-text">New here? <a href="register.php">Create an account</a></p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="section container" id="shops">
        <h2>Shops near Tokha</h2>

        <div class="shops">
            <?php foreach ($shops as $shop): ?>
                <div class="shop">
                    <?php if (file_exists(__DIR__ . '/' . $shop['photo'])): ?>
                        <img src="<?= $shop['photo'] ?>" alt="<?= $shop['name'] ?>" class="shop-photo">
                    <?php else: ?>
                        <div class="shop-image <?= $shop['bg'] ?>"><?= $shop['initials'] ?></div>
                    <?php endif; ?>
                    <div class="shop-body">
                        <h3><?= $shop['name'] ?></h3>
                        <p class="np"><?= $shop['nepali'] ?></p>
                        <p class="shop-meta"><?= $shop['km'] ?> away</p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section container" id="how">
        <h2>How it works</h2>

        <div class="steps">
            <div class="step">
                <img src="images/icon-search.svg" alt="" class="step-icon">
                <div>
                    <h3>1. Choose a shop</h3>
                    <p>Pick a kirana shop near your home.</p>
                </div>
            </div>
            <div class="step">
                <img src="images/icon-cart.svg" alt="" class="step-icon">
                <div>
                    <h3>2. Add your items</h3>
                    <p>You can buy from more than one shop in the same order.</p>
                </div>
            </div>
            <div class="step">
                <img src="images/icon-bike.svg" alt="" class="step-icon">
                <div>
                    <h3>3. Get it at your door</h3>
                    <p>A rider picks up your items and brings them to you.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="section container join" id="join">
        <div class="join-box">
            <h3>Own a kirana shop?</h3>
            <p>Put your shop on QuickKart and get orders from people nearby. You pay 10% only when an order is completed.</p>
            <a href="register.php?role=vendor">Sign up as a vendor →</a>
        </div>

        <div class="join-box">
            <h3>Have a bike?</h3>
            <p>Deliver orders in your own area when you are free. You need a driving licence and citizenship.</p>
            <a href="register.php?role=rider">Sign up as a rider →</a>
        </div>
    </section>

    <footer class="footer">
        <div class="container footer-inner">
            <a href="index.php" class="brand">
                <img src="images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>
            <p>© 2026 QuickKart Nepal</p>
        </div>
    </footer>

</body>
</html>
