<?php
// Home page. Anyone can see it.
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/helpers.php';
$loggedIn = isset($_SESSION['user_id']);

// The 4 shops nearest to Tokha-8 (visitors are not logged in, so we don't know where they live)
$result = mysqli_query($conn, 'SELECT s.* FROM shops s WHERE s.latitude IS NOT NULL ORDER BY ' . distanceSql(DEFAULT_LAT, DEFAULT_LNG) . ' LIMIT 4');
$shops = [];
while ($shop = mysqli_fetch_assoc($result)) {
    $shop = addShopInfo($shop, DEFAULT_LAT, DEFAULT_LNG);
    $shop['too_far'] = false;   // only a logged in customer has a delivery spot to compare with
    $shops[] = $shop;
}

// How many shops there are, for the numbers under the heading
$shopCount = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops WHERE latitude IS NOT NULL'))[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
</head>
<body class="home">

    <header class="nav">
        <div class="container nav-inner">
            <a href="index.php" class="brand">
                <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>

            <nav class="links">
                <a href="#how">How it works</a>
                <a href="#shops">Shops</a>
                <a href="#vendors">For vendors</a>
                <a href="#riders">For riders</a>
            </nav>

            <div class="nav-buttons">
                <?php if ($loggedIn): ?>
                    <a href="<?= BASE_URL ?>account/dashboard.php" class="btn btn-green">Dashboard</a>
                    <a href="<?= BASE_URL ?>account/logout.php" class="btn btn-outline hide-phone">Log out</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>account/register.php?role=vendor" class="btn btn-outline hide-phone">Become a vendor</a>
                    <a href="<?= BASE_URL ?>account/register.php?role=rider" class="btn btn-green hide-phone">Become a rider</a>
                    <!-- Phones have no room for both, so they get one Log in button -->
                    <a href="<?= BASE_URL ?>account/login.php" class="btn btn-green show-phone">Log in</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Green top part: text, the 3D basket (big screens only) and the login box -->
    <section class="hero" data-tilt>
        <div class="container hero-inner">
            <div class="hero-text">
                <p class="pill"><span class="dot"></span> Now delivering in Tokha, Kathmandu</p>
                <h1>Your neighbourhood kirana, delivered in <span>30 minutes.</span></h1>
                <p class="nepali">तपाईंको छिमेकको किराना पसल, ३० मिनेटमै घरमा</p>
                <p class="lead">Order rice, dal, milk, eggs and vegetables from shops near you. Pay with Khalti, eSewa or cash when it arrives.</p>

                <div class="stats">
                    <?php if ($shopCount > 0): ?>
                        <div><strong><?= $shopCount ?></strong><span>kirana shops</span></div>
                    <?php endif; ?>
                    <div><strong>~30 min</strong><span>delivery</span></div>
                    <div><strong>3 ways</strong><span>to pay</span></div>
                </div>

                <!-- Small row of groceries for screens too narrow for the basket -->
                <div class="hero-art">
                    <img src="<?= BASE_URL ?>images/groceries/milk-packet.webp" alt="">
                    <img src="<?= BASE_URL ?>images/groceries/tomato.webp" alt="">
                    <img src="<?= BASE_URL ?>images/groceries/egg.webp" alt="">
                    <img src="<?= BASE_URL ?>images/groceries/onion.webp" alt="">
                    <img src="<?= BASE_URL ?>images/groceries/banana.webp" alt="">
                </div>
            </div>

            <?php include __DIR__ . '/includes/basket-scene.php'; ?>

            <div class="login-card">
                <?php if ($loggedIn): ?>
                    <h2>Namaste, <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?></h2>
                    <p class="muted">You are logged in as a <?= htmlspecialchars($_SESSION['role']) ?>.</p>
                    <a href="<?= BASE_URL ?>account/dashboard.php" class="btn-primary">Go to my dashboard</a>
                <?php else: ?>
                    <h2>Welcome back</h2>
                    <p class="muted">Log in to order from shops near you.</p>

                    <form method="post" action="<?= BASE_URL ?>account/login.php">
                        <label for="hero-email">Email</label>
                        <input type="email" id="hero-email" name="email" class="field icon-mail" placeholder="you@example.com" required>

                        <div class="label-row">
                            <label for="hero-password">Password</label>
                            <a href="<?= BASE_URL ?>account/forgot-password.php">Forgot password?</a>
                        </div>
                        <input type="password" id="hero-password" name="password" class="field icon-lock" placeholder="Your password" required>

                        <button type="submit" class="btn-primary">Log in</button>
                    </form>

                    <div class="divider">or</div>
                    <a href="<?= BASE_URL ?>account/google-login.php" class="google-btn">
                        <img src="<?= BASE_URL ?>images/google.svg" alt="">
                        Continue with Google
                    </a>

                    <p class="small-text">New here? <a href="<?= BASE_URL ?>account/register.php">Create an account</a></p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="section container" id="how">
        <p class="eyebrow">How it works</p>
        <h2>Groceries from your street in three steps</h2>

        <div class="steps">
            <div class="step">
                <span class="step-num">1</span>
                <img src="<?= BASE_URL ?>images/icon-search.svg" alt="" class="step-icon">
                <h3>Pick nearby shops</h3>
                <p>See the kirana shops around your home, nearest first.</p>
            </div>
            <div class="step">
                <span class="step-num">2</span>
                <img src="<?= BASE_URL ?>images/icon-cart.svg" alt="" class="step-icon">
                <h3>One cart, many shops</h3>
                <p>Add rice from one shop and vegetables from another, all in the same order.</p>
            </div>
            <div class="step">
                <span class="step-num">3</span>
                <img src="<?= BASE_URL ?>images/icon-bike.svg" alt="" class="step-icon">
                <h3>Delivered in ~30 min</h3>
                <p>A rider picks up from each shop and brings everything to your door.</p>
            </div>
        </div>
    </section>

    <section class="section container" id="shops">
        <p class="eyebrow">Shops</p>
        <h2>Popular shops near Tokha</h2>

        <?php if (!$shops): ?>
            <p class="no-shops">No shops yet. Own a kirana shop? <a href="<?= BASE_URL ?>account/register.php?role=vendor">Put it on QuickKart</a> and be the first.</p>
        <?php else: ?>
            <div class="shops">
                <?php foreach ($shops as $i => $shop): ?>
                    <?php include __DIR__ . '/includes/shop-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section container panels">
        <div class="panel panel-green" id="vendors">
            <p class="eyebrow">For kirana owners</p>
            <h3>Bring your shop online</h3>
            <p>Put your shop on QuickKart and get orders from people nearby.</p>
            <ul class="ticks">
                <li>No monthly fee</li>
                <li>Pay 10% only when an order is completed</li>
                <li>Money paid to you every week</li>
            </ul>
            <a href="<?= BASE_URL ?>account/register.php?role=vendor" class="btn btn-white">Become a vendor</a>

            <div class="panel-art">
                <img src="<?= BASE_URL ?>images/groceries/milk-packet.webp" alt="" class="art-milk">
                <img src="<?= BASE_URL ?>images/groceries/egg.webp" alt="" class="art-egg">
                <img src="<?= BASE_URL ?>images/groceries/tomato.webp" alt="" class="art-tomato">
            </div>
        </div>

        <div class="panel panel-navy" id="riders">
            <p class="eyebrow">For riders</p>
            <h3>Deliver when you are free</h3>
            <p>Have a bike? Deliver orders in your own area and choose your own hours.</p>
            <ul class="ticks">
                <li>Work only when you go online</li>
                <li>Your location is shared only while delivering</li>
                <li>You need a driving licence and citizenship</li>
            </ul>
            <a href="<?= BASE_URL ?>account/register.php?role=rider" class="btn btn-white">Become a rider</a>

            <img src="<?= BASE_URL ?>images/icon-bike.svg" alt="" class="panel-bike">
        </div>
    </section>

    <footer class="footer">
        <div class="container footer-inner">
            <a href="index.php" class="brand">
                <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
                QuickKart <span class="red">Nepal</span>
            </a>
            <p>© 2026 QuickKart Nepal · Final year project, Herald College</p>
        </div>
    </footer>

    <script src="<?= asset('js/password.js') ?>"></script>
    <script src="<?= asset('js/scene.js') ?>"></script>
</body>
</html>
