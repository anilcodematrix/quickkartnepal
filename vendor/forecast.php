<?php
// Demand forecast: how much of one product will probably sell in the next 7, 14 or 30 days,
// when to reorder it (reorder point) and how much to order. The maths is in includes/forecast.php.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/charts.php';
require __DIR__ . '/../includes/forecast.php';

$user = requireRole($conn, 'vendor');
$shop = findShop($conn, $user['user_id']);

if (!$shop) {
    header('Location: shop.php');
    exit;
}

$shopId = $shop['shop_id'];
$historyDays = 56;  // look back 8 weeks

// The shop's products, best sellers (money, last 8 weeks) first
$stmt = mysqli_prepare($conn, "SELECT p.*, COALESCE(s.sales, 0) AS sales
                               FROM products p
                               LEFT JOIN (SELECT i.product_id, SUM(i.quantity * i.price) AS sales
                                          FROM order_items i
                                          JOIN orders o ON o.order_id = i.order_id
                                          WHERE o.status != 'cancelled' AND o.created_at >= CURDATE() - INTERVAL $historyDays DAY
                                          GROUP BY i.product_id) s ON s.product_id = p.product_id
                               WHERE p.shop_id = ?
                               ORDER BY sales DESC, p.name");
mysqli_stmt_bind_param($stmt, 'i', $shopId);
mysqli_stmt_execute($stmt);
$products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

// The choices on the page
$productId = (int) ($_POST['product_id'] ?? $_GET['product_id'] ?? ($products[0]['product_id'] ?? 0));
$days = (int) ($_POST['days'] ?? $_GET['days'] ?? 7);
$days = in_array($days, [7, 14, 30]) ? $days : 7;
// Days the supplier takes: the shop's setting (on "My shop"), or what the vendor chose here
$leadTime = (int) ($_POST['lead'] ?? $_GET['lead'] ?? $shop['lead_days']);
$leadTime = max(1, min(7, $leadTime));

$product = null;
foreach ($products as $row) {
    if ((int) $row['product_id'] === $productId) {
        $product = $row;
    }
}

$enough = false;
if ($product) {
    // Daily amount sold (grams for products sold by weight), from the day the product was added
    $today = strtotime('today');
    $firstDay = max(strtotime("-$historyDays days", $today), strtotime(date('Y-m-d', strtotime($product['created_at']))));
    $stmt = mysqli_prepare($conn, "SELECT DATE(o.created_at) AS day, SUM(i.quantity * COALESCE(i.grams, 1)) AS amount
                                   FROM order_items i
                                   JOIN orders o ON o.order_id = i.order_id
                                   JOIN order_shops os ON os.order_id = i.order_id AND os.shop_id = i.shop_id
                                   WHERE i.product_id = ? AND o.status != 'cancelled' AND os.status != 'rejected'
                                   AND o.created_at >= ? AND o.created_at < ?
                                   GROUP BY day");
    $from = date('Y-m-d', $firstDay);
    $to = date('Y-m-d', $today);
    mysqli_stmt_bind_param($stmt, 'iss', $productId, $from, $to);
    mysqli_stmt_execute($stmt);
    $soldByDay = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
        $soldByDay[$row['day']] = (float) $row['amount'];
    }

    // One number per day up to yesterday (today is not finished yet), 0 on days with no sales
    $history = [];
    $historyLabels = [];
    for ($t = $firstDay; $t < $today; $t = strtotime('+1 day', $t)) {
        $history[] = $soldByDay[date('Y-m-d', $t)] ?? 0;
        $historyLabels[] = date('j M', $t);
    }

    $enough = count($history) >= FORECAST_MIN_DAYS && array_sum($history) > 0;
}

if ($enough) {
    $errors = testMethods($history);
    asort($errors);
    $method = array_key_first($errors);
    $forecast = forecastDays($method, $history, max($days, $leadTime));

    // Every amount is rounded up: to whole pieces, or to whole kg for products sold by weight (grams)
    $step = $product['by_weight'] ? 1000 : 1;
    $roundUp = fn($amount) => (int) (ceil(round($amount / $step, 6)) * $step);

    // Safety stock covers busy days: 1.65 x how much daily sales go up and down (standard deviation) x √lead time.
    // 1.65 means enough for about 95 out of 100 waits.
    $spread = standardDeviation(array_slice($history, -28));
    $safetyStock = $roundUp(1.65 * $spread * sqrt($leadTime));
    // Reorder point = what sells while you wait for the supplier + safety stock
    $leadSales = $roundUp(array_sum(array_slice($forecast, 0, $leadTime)));
    $reorderPoint = $leadSales + $safetyStock;
    // Order enough for the chosen days plus safety stock, minus what is already in the shop
    $forecastTotal = $roundUp(array_sum(array_slice($forecast, 0, $days)));
    $suggestedOrder = $roundUp(max(0, $forecastTotal + $safetyStock - $product['stock']));

    // "Use as reorder point": saves it on the product, so the Products page and dashboard warn at this level
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_reorder') {
        if (!tokenOk()) {
            flash('Please try again.', 'error');
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE products SET reorder_point = ? WHERE product_id = ? AND shop_id = ?');
            mysqli_stmt_bind_param($stmt, 'iii', $reorderPoint, $productId, $shopId);
            mysqli_stmt_execute($stmt);
            flash('Reorder point for ' . $product['name'] . ' is now ' . amountText($product, $reorderPoint) . '.');
        }
        header('Location: forecast.php?product_id=' . $productId . '&days=' . $days . '&lead=' . $leadTime);
        exit;
    }

    // Chart: the last 28 days, then the forecast. The forecast line starts at the last real day so the two join.
    $shown = min(28, count($history));
    $labels = array_slice($historyLabels, -$shown);
    $actual = array_slice($history, -$shown);
    $guessLine = array_fill(0, $shown - 1, null);
    $guessLine[] = end($actual);
    for ($i = 0; $i < $days; $i++) {
        $labels[] = date('j M', strtotime("+$i days"));
        $actual[] = null;
        $guessLine[] = $forecast[$i];
    }
    $toChart = fn($v) => $v === null ? null : ($product['by_weight'] ? round($v / 1000, 2) : round($v, 1));
    $actual = array_map($toChart, $actual);
    $guessLine = array_map($toChart, $guessLine);
}

// "12.5 kg" or "12 pcs" for an amount of this product (grams for weight products)
function amountText($product, $amount)
{
    return $product['by_weight'] ? round($amount / 1000, 1) . ' kg' : round($amount) . ' pcs';
}

$page = 'vendor/forecast.php';
$roleLabel = 'Vendor · ' . $shop['name'];
$menu = vendorMenu($conn, $shop);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demand forecast - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1>Demand forecast</h1>
                <p>How much will sell, when to reorder, and how much to order</p>
            </div>
        </header>

        <?= showFlash() ?>

        <?php if (!$products): ?>
            <p class="box empty">Add products first. The forecast uses each product's sales. <a href="products.php">Add a product</a></p>
        <?php else: ?>

            <form method="get" action="forecast.php" class="box forecast-filters">
                <div>
                    <label for="product_id">Product</label>
                    <select name="product_id" id="product_id" onchange="this.form.submit()">
                        <?php foreach ($products as $row): ?>
                            <option value="<?= $row['product_id'] ?>" <?= (int) $row['product_id'] === $productId ? 'selected' : '' ?>><?= htmlspecialchars($row['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Forecast for</label>
                    <div class="day-choice">
                        <?php foreach ([7, 14, 30] as $choice): ?>
                            <label>
                                <input type="radio" name="days" value="<?= $choice ?>" <?= $days === $choice ? 'checked' : '' ?> onchange="this.form.submit()">
                                <span><?= $choice ?> days</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <label for="lead">Supplier brings stock in</label>
                    <select name="lead" id="lead" onchange="this.form.submit()">
                        <?php for ($d = 1; $d <= 7; $d++): ?>
                            <option value="<?= $d ?>" <?= $leadTime === $d ? 'selected' : '' ?>><?= $d ?> <?= $d === 1 ? 'day' : 'days' ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <noscript><button type="submit" class="btn btn-green">Show</button></noscript>
            </form>

            <?php if (!$enough): ?>
                <section class="box">
                    <h2><?= htmlspecialchars($product['name'] ?? '') ?></h2>
                    <p class="empty">
                        Not enough sales yet to make a forecast. It needs at least <?= FORECAST_MIN_DAYS ?> days of sales history
                        (this product has <?= count($history ?? []) ?> <?= count($history ?? []) === 1 ? 'day' : 'days' ?><?= array_sum($history ?? []) == 0 ? ' and no sales yet' : '' ?>).
                        Keep selling and come back later. Until then, the product uses the normal reorder rule
                        (<?= $product && $product['by_weight'] ? round(LOW_STOCK_GRAMS / 1000) . ' kg' : LOW_STOCK . ' pieces' ?>), or the one you set on the Products page.
                    </p>
                </section>
            <?php else: ?>

                <div class="panel-grid">
                    <section class="box">
                        <div class="box-head">
                            <h2><?= htmlspecialchars($product['name']) ?> · next <?= $days ?> days</h2>
                            <span class="muted"><?= $product['by_weight'] ? 'kg per day' : 'pieces per day' ?></span>
                        </div>
                        <?php lineChart($labels, [
                            ['name' => 'Sold', 'values' => $actual],
                            ['name' => 'Forecast', 'values' => $guessLine],
                        ], fn($v) => $product['by_weight'] ? $v . ' kg' : $v . ' pcs', 'Daily sales and forecast for ' . $product['name']); ?>
                        <p class="note">
                            Expected to sell <strong><?= amountText($product, $forecastTotal) ?></strong> in the next <?= $days ?> days.
                            Method used: <strong><?= forecastMethods()[$method] ?></strong> (the most accurate on the last <?= FORECAST_TEST_DAYS ?> days).
                        </p>
                    </section>

                    <aside class="box reorder-card" id="purchase-order">
                        <div class="print-only">
                            <h1>Purchase order</h1>
                            <p><?= htmlspecialchars($shop['name']) ?> · <?= date('j M Y') ?></p>
                            <p>Product: <strong><?= htmlspecialchars($product['name']) ?></strong></p>
                        </div>
                        <h2>Reorder suggestion</h2>
                        <p class="big-number"><?= amountText($product, $suggestedOrder) ?></p>
                        <p class="muted"><?= $suggestedOrder > 0 ? 'to order now, for the next ' . $days . ' days' : 'You have enough stock for the next ' . $days . ' days.' ?></p>

                        <div class="bill">
                            <p class="bill-line"><span>In stock now</span> <span><?= amountText($product, $product['stock']) ?></span></p>
                            <p class="bill-line"><span>Expected sales, <?= $days ?> days</span> <span><?= amountText($product, $forecastTotal) ?></span></p>
                            <p class="bill-line"><span>Safety stock</span> <span><?= amountText($product, $safetyStock) ?></span></p>
                            <p class="bill-line receive"><span>Reorder point</span> <span><?= amountText($product, $reorderPoint) ?></span></p>
                        </div>

                        <p class="formula">
                            <strong>Reorder point</strong> = sales while you wait for the supplier (<?= $leadTime ?> <?= $leadTime === 1 ? 'day' : 'days' ?>) + safety stock<br>
                            = <?= amountText($product, $leadSales) ?> + <?= amountText($product, $safetyStock) ?>
                            = <strong><?= amountText($product, $reorderPoint) ?></strong><br>
                            <strong>Safety stock</strong> = 1.65 × daily ups and downs (<?= $product['by_weight'] ? round($spread / 1000, 2) . ' kg' : round($spread, 1) . ' pcs' ?>) × √<?= $leadTime ?>, rounded up<br>
                            <strong>To order</strong> = <?= amountText($product, $forecastTotal) ?> + <?= amountText($product, $safetyStock) ?> − <?= amountText($product, $product['stock']) ?> in stock
                        </p>
                        <p class="note">When stock falls to the reorder point, order again, so new stock arrives before you run out.</p>

                        <form method="post" action="forecast.php" class="no-print">
                            <?= tokenField() ?>
                            <input type="hidden" name="product_id" value="<?= $productId ?>">
                            <input type="hidden" name="days" value="<?= $days ?>">
                            <input type="hidden" name="lead" value="<?= $leadTime ?>">
                            <button type="submit" name="action" value="set_reorder" class="btn btn-green btn-full">Use <?= amountText($product, $reorderPoint) ?> as reorder point</button>
                        </form>
                        <button type="button" class="btn btn-outline btn-full no-print" onclick="window.print()">Print purchase order (or save as PDF)</button>
                    </aside>
                </div>

                <section class="box table-box methods-box">
                    <div class="box-head">
                        <h2>Which method guesses best?</h2>
                        <span class="muted">Tested on the last <?= FORECAST_TEST_DAYS ?> days</span>
                    </div>
                    <p class="note">Each method guessed every one of the last <?= FORECAST_TEST_DAYS ?> days from the days before it. "Average error" is how far off it was on a normal day (smaller is better).</p>
                    <table class="table">
                        <thead>
                            <tr><th>Method</th><th>Average error (MAE)</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($errors as $key => $error): ?>
                                <tr>
                                    <td><?= forecastMethods()[$key] ?></td>
                                    <td><?= $product['by_weight'] ? round($error / 1000, 2) . ' kg' : round($error, 1) . ' pcs' ?> a day</td>
                                    <td><?= $key === $method ? '<span class="status status-green">In use</span>' : '' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

</div>
<script src="<?= asset('js/charts.js') ?>"></script>
</body>
</html>
