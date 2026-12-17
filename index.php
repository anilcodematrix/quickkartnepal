<?php
// Home page. Anyone can see it.
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/helpers.php';
$loggedIn = isset($_SESSION['user_id']);

// The 4 shops nearest to Tokha-8 (visitors are not logged in, so we don't know where they live)
$result = mysqli_query($conn, 'SELECT s.* FROM shops s WHERE ' . SHOP_LIVE_SQL . ' ORDER BY ' . distanceSql(DEFAULT_LAT, DEFAULT_LNG) . ' LIMIT 4');
$shops = [];
while ($shop = mysqli_fetch_assoc($result)) {
    $shop = addShopInfo($shop, DEFAULT_LAT, DEFAULT_LNG);
    $shop['too_far'] = false;   // only a logged in customer has a delivery spot to compare with
    [$shop['stars'], $shop['star_count']] = shopRating($conn, $shop['shop_id']);
    $shops[] = $shop;
}

// How many shops there are, for the numbers under the heading
$shopCount = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops s WHERE ' . SHOP_LIVE_SQL))[0];

// Nepali names for the category boxes
$categoryNepali = [
    'Vegetables' => 'तरकारी', 'Fruits' => 'फलफूल', 'Dairy & Eggs' => 'दूध र अण्डा', 'Rice & Dal' => 'चामल र दाल',
    'Kitchen Basics' => 'भान्साका सामान', 'Snacks' => 'खाजा', 'Household' => 'घरायसी सामान',
];
$colours = ['green-bg', 'yellow-bg', 'blue-bg', 'purple-bg'];

// Small line icons (same style as the rest of the site)
function homeIcon($paths)
{
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QuickKart Nepal</title>
    <meta name="description" content="Order groceries from kirana shops near you in Tokha, Kathmandu. Delivered in about 30 minutes, pay cash on delivery.">
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/scene.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/landing.css') ?>">
    <!-- Tells the CSS that JavaScript is on, so boxes can slide in as you scroll (js/landing.js) -->
    <script>document.documentElement.className += ' js';</script>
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
                <a href="#help">Help</a>
            </nav>

            <div class="nav-buttons">
                <?php if ($loggedIn): ?>
                    <a href="<?= BASE_URL ?>account/dashboard.php" class="btn btn-green">Dashboard</a>
                    <a href="<?= BASE_URL ?>account/logout.php" class="btn btn-outline hide-phone">Log out</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>account/login.php" class="btn btn-outline nav-login">Log in</a>
                    <a href="<?= BASE_URL ?>account/register.php" class="btn btn-green hide-phone">Sign up</a>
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
                <p class="lead">Order rice, dal, milk, eggs and vegetables from shops near you, and pay in cash when it arrives.</p>

                <div class="stats">
                    <?php if ($shopCount > 0): ?>
                        <div><strong><?= $shopCount ?></strong><span>kirana shops</span></div>
                    <?php endif; ?>
                    <div><strong>~30 min</strong><span>delivery</span></div>
                    <div><strong>Cash</strong><span>on delivery</span></div>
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

            <div class="login-card" id="login">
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

    <!-- Four short promises, on a white strip over the bottom of the green part -->
    <div class="container">
        <div class="trust reveal">
            <div class="trust-item">
                <span class="trust-icon"><?= homeIcon('<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>') ?></span>
                <span><strong>Cash on delivery</strong><small>Pay the rider at your door</small></span>
            </div>
            <div class="trust-item">
                <span class="trust-icon"><?= homeIcon('<circle cx="5.5" cy="17" r="3.5"/><circle cx="18.5" cy="17" r="3.5"/><path d="M5.5 17L9 10h6l3.5 7"/><path d="M9 10l3 7"/><path d="M15 10l-1.5-4H16"/>') ?></span>
                <span><strong>Free delivery</strong><small>From <?= money(FREE_DELIVERY_FROM) ?>, otherwise <?= money(DELIVERY_FEE) ?></small></span>
            </div>
            <div class="trust-item">
                <span class="trust-icon"><?= homeIcon('<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>') ?></span>
                <span><strong>Live tracking</strong><small>See your rider on the map</small></span>
            </div>
            <div class="trust-item">
                <span class="trust-icon"><?= homeIcon('<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>') ?></span>
                <span><strong>Safe handover</strong><small>A 4-digit code for every order</small></span>
            </div>
        </div>
    </div>

    <!-- Categories: each one opens that category on the customer dashboard (log in first if needed) -->
    <section class="section container" id="categories">
        <div class="section-head">
            <div>
                <p class="eyebrow">Shop by category</p>
                <h2>Everything for your kitchen</h2>
            </div>
        </div>

        <div class="cat-grid reveal">
            <?php foreach (CATEGORIES as $i => $name): ?>
                <a href="<?= BASE_URL ?>customer/index.php?category=<?= rawurlencode($name) ?>" class="cat-tile">
                    <span class="cat-photo <?= $colours[$i % 4] ?>">
                        <img src="<?= BASE_URL ?>images/groceries/<?= CATEGORY_PHOTOS[$name] ?>" alt="">
                    </span>
                    <strong><?= htmlspecialchars($name) ?></strong>
                    <small><?= $categoryNepali[$name] ?? '' ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="band">
        <section class="section container" id="how">
            <p class="eyebrow">How it works</p>
            <h2>Groceries from your street in three steps</h2>

            <div class="steps reveal">
                <div class="step">
                    <span class="step-num">1</span>
                    <img src="<?= BASE_URL ?>images/icon-search.svg" alt="" class="step-icon">
                    <h3>Pick nearby shops</h3>
                    <p>Put your home on the map and see the kirana shops around it, nearest first.</p>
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
    </div>

    <!-- What the app does, next to a drawing of an order on a phone -->
    <section class="section container" id="why">
        <div class="why">
            <div class="phone-demo reveal" aria-hidden="true">
                <span class="demo-tag">Example: an order on the way</span>
                <div class="phone">
                    <div class="phone-top">
                        <strong>Order #1024</strong>
                        <span class="phone-status">On the way</span>
                    </div>
                    <svg class="phone-map" viewBox="0 0 280 150">
                        <rect width="280" height="150" fill="#E8F1E4"/>
                        <path d="M0 40H280M0 110H280M70 0V150M200 0V150" stroke="#fff" stroke-width="10"/>
                        <path d="M0 78C80 62 170 98 280 70" stroke="#FDE68A" stroke-width="8" fill="none"/>
                        <path d="M70 40V110H200" stroke="#12803F" stroke-width="3" stroke-dasharray="6 5" fill="none"/>
                        <circle cx="70" cy="40" r="12" fill="#12803F" stroke="#fff" stroke-width="3"/>
                        <text x="70" y="44" text-anchor="middle" font-size="11" font-weight="700" fill="#fff">S</text>
                        <circle cx="138" cy="110" r="12" fill="#2563EB" stroke="#fff" stroke-width="3"/>
                        <text x="138" y="114" text-anchor="middle" font-size="11" font-weight="700" fill="#fff">R</text>
                        <circle cx="200" cy="110" r="12" fill="#DC143C" stroke="#fff" stroke-width="3"/>
                        <text x="200" y="114" text-anchor="middle" font-size="11" font-weight="700" fill="#fff">H</text>
                    </svg>
                    <p class="phone-eta">Arriving in about 12 min</p>
                    <ol class="phone-steps">
                        <li class="done"></li><li class="done"></li><li class="done"></li><li class="now"></li><li></li>
                    </ol>
                    <p class="phone-step-text">Step 4 of 5 · The rider is coming</p>
                    <div class="phone-code">
                        <span>Your delivery code</span>
                        <strong>4821</strong>
                    </div>
                    <div class="phone-rider">
                        <span class="phone-avatar">R</span>
                        <span><strong>Ram, your rider</strong><small>Motorbike</small></span>
                        <span class="phone-call">Call</span>
                    </div>
                </div>
                <span class="float-chip">✓ Picked up from 2 shops</span>
            </div>

            <div>
                <p class="eyebrow">Why QuickKart</p>
                <h2>Made for the way we shop in Nepal</h2>
                <p class="section-sub">Your local shops, the prices you know, and a rider from your own area.</p>

                <div class="feature-grid reveal">
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>') ?></span>
                        <div>
                            <h3>Watch your rider come</h3>
                            <p>Follow your order on a live map, from the shop to your door.</p>
                        </div>
                    </div>
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>') ?></span>
                        <div>
                            <h3>A code keeps it safe</h3>
                            <p>The rider hands over your order only after you give your 4-digit code.</p>
                        </div>
                    </div>
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<path d="M12 3v18"/><path d="M5 8h14"/><path d="M5 8l-3 7a4 4 0 0 0 6 0z"/><path d="M19 8l-3 7a4 4 0 0 0 6 0z"/>') ?></span>
                        <div>
                            <h3>Vegetables by weight</h3>
                            <p>Buy 250 g, 500 g or 1 kg, and pay only for what you need.</p>
                        </div>
                    </div>
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<path d="M3 4h2l2.4 10.5a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/>') ?></span>
                        <div>
                            <h3>One cart, many shops</h3>
                            <p>Rice from one shop, vegetables from another. One rider brings it all.</p>
                        </div>
                    </div>
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>') ?></span>
                        <div>
                            <h3>Rate the shop and rider</h3>
                            <p>Tell others how it went. Shops can be sorted by their stars.</p>
                        </div>
                    </div>
                    <div class="feature">
                        <span class="feature-icon"><?= homeIcon('<path d="M3 12a9 9 0 0 1 15.5-6.2L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15.5 6.2L3 16"/><path d="M3 21v-5h5"/>') ?></span>
                        <div>
                            <h3>Order again in one tap</h3>
                            <p>Put the same items from an old order back in your cart.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="band">
        <section class="section container" id="shops">
            <div class="section-head">
                <div>
                    <p class="eyebrow">Shops</p>
                    <h2>Popular shops near Tokha</h2>
                </div>
                <?php if ($shops): ?>
                    <a href="<?= BASE_URL ?>customer/shops.php" class="see-all">See all shops →</a>
                <?php endif; ?>
            </div>

            <?php if (!$shops): ?>
                <p class="no-shops">No shops yet. Own a kirana shop? <a href="<?= BASE_URL ?>account/register.php?role=vendor">Put it on QuickKart</a> and be the first.</p>
            <?php else: ?>
                <div class="shops reveal">
                    <?php foreach ($shops as $i => $shop): ?>
                        <?php include __DIR__ . '/includes/shop-card.php'; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="section container panels reveal">
        <div class="panel panel-green" id="vendors">
            <p class="eyebrow">For kirana owners</p>
            <h3>Bring your shop online</h3>
            <p>Put your shop on QuickKart and get orders from people nearby.</p>
            <ul class="ticks">
                <li>No monthly fee</li>
                <li>Pay <?= COMMISSION_PERCENT ?>% only when an order is completed</li>
                <li>Money paid to you every week</li>
                <li>Stock, expiry dates and sales in one place</li>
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
                <li>Earn <?= money(RIDER_EARNING) ?> a delivery, plus <?= money(RIDER_EXTRA_SHOP) ?> for each extra shop</li>
                <li>Work only when you go online</li>
                <li>Your location is shared only while delivering</li>
                <li>You need a driving licence and citizenship</li>
            </ul>
            <a href="<?= BASE_URL ?>account/register.php?role=rider" class="btn btn-white">Become a rider</a>

            <img src="<?= BASE_URL ?>images/icon-bike.svg" alt="" class="panel-bike">
        </div>
    </section>

    <!-- Questions and answers. <details> opens and closes without any JavaScript. -->
    <div class="band">
        <section class="section container faq" id="help">
            <div>
                <p class="eyebrow">Help</p>
                <h2>Questions people ask</h2>
                <p class="section-sub">New to QuickKart? Here is what most people want to know before their first order.</p>
            </div>

            <div class="faq-list reveal">
                <details open>
                    <summary>How much does delivery cost?</summary>
                    <p><?= money(DELIVERY_FEE) ?> for each order. It is free when your items cost <?= money(FREE_DELIVERY_FROM) ?> or more.</p>
                </details>
                <details>
                    <summary>How do I pay?</summary>
                    <p>In cash, to the rider, when your order arrives. Khalti and eSewa are coming soon.</p>
                </details>
                <details>
                    <summary>Can I order from more than one shop?</summary>
                    <p>Yes. Put items from many shops in one cart. One rider picks up from each shop and brings everything together.</p>
                </details>
                <details>
                    <summary>Where do you deliver?</summary>
                    <p>We start in Tokha, Kathmandu. Each shop chooses how far it delivers (up to <?= max(DELIVERY_KM_CHOICES) ?> km). Put your home on the map and you see only the shops that deliver to you.</p>
                </details>
                <details>
                    <summary>What is the delivery code?</summary>
                    <p>Every order gets a 4-digit code. Tell it to the rider only when you have your items, so nobody else can take your order.</p>
                </details>
                <details>
                    <summary>Can I cancel an order?</summary>
                    <p>Yes, until a shop starts packing it. Open the order in My orders and press Cancel.</p>
                </details>
                <details>
                    <summary>How do I sell or deliver on QuickKart?</summary>
                    <p>Shop owners can <a href="<?= BASE_URL ?>account/register.php?role=vendor">become a vendor</a> and people with a bike can <a href="<?= BASE_URL ?>account/register.php?role=rider">become a rider</a>. The admin checks each new shop and rider first.</p>
                </details>
            </div>
        </section>
    </div>

    <!-- Last push to sign up (or go back to the dashboard) -->
    <section class="container">
        <div class="cta reveal">
            <div>
                <?php if ($loggedIn): ?>
                    <h2>Welcome back</h2>
                    <p>Your shops, your cart and your orders are on your dashboard.</p>
                <?php else: ?>
                    <h2>Your kirana is one tap away</h2>
                    <p>Make a free account in less than a minute. तपाईंको किराना, तपाईंको ढोकामा।</p>
                <?php endif; ?>
            </div>
            <div class="cta-buttons">
                <?php if ($loggedIn): ?>
                    <a href="<?= BASE_URL ?>account/dashboard.php" class="btn btn-white">Go to my dashboard</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>account/register.php" class="btn btn-white">Create a free account</a>
                    <a href="<?= BASE_URL ?>account/login.php" class="btn btn-ghost">Log in</a>
                <?php endif; ?>
            </div>
            <img src="<?= BASE_URL ?>images/groceries/tomato.webp" alt="" class="cta-tomato">
            <img src="<?= BASE_URL ?>images/groceries/banana.webp" alt="" class="cta-banana">
        </div>
    </section>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-about">
                <a href="index.php" class="brand">
                    <img src="<?= BASE_URL ?>images/logo.svg" alt="" class="brand-icon">
                    QuickKart <span class="red">Nepal</span>
                </a>
                <p>Groceries from the kirana shops on your street, brought to your door by a rider from your area.</p>
            </div>

            <div class="footer-col">
                <h3>Customers</h3>
                <a href="<?= BASE_URL ?>account/login.php">Log in</a>
                <a href="<?= BASE_URL ?>account/register.php">Create an account</a>
                <a href="<?= BASE_URL ?>account/forgot-password.php">Forgot password</a>
            </div>

            <div class="footer-col">
                <h3>Work with us</h3>
                <a href="<?= BASE_URL ?>account/register.php?role=vendor">Become a vendor</a>
                <a href="<?= BASE_URL ?>account/register.php?role=rider">Become a rider</a>
            </div>

            <div class="footer-col">
                <h3>Help</h3>
                <a href="#how">How it works</a>
                <a href="#categories">Categories</a>
                <a href="#help">Questions</a>
            </div>
        </div>

        <div class="container footer-bottom">
            <p>© 2026 QuickKart Nepal · Final year project, Herald College</p>
            <p>तपाईंको छिमेकको किराना पसल</p>
        </div>
    </footer>

    <script src="<?= asset('js/password.js') ?>"></script>
    <script src="<?= asset('js/scene.js') ?>"></script>
    <script src="<?= asset('js/landing.js') ?>"></script>
</body>
</html>
