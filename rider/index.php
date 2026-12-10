<?php
// Rider page, made for a phone screen.
// The rider takes one job at a time: collect from each shop, then bring it to the customer.
// A map shows the trip, and the rider can share their live location while they have the job.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];

// The order of the trip: the shop farthest from the customer first, the nearest shop last, then the customer.
// Gives back [the shops in that order, km for the whole trip in straight lines].
// Each shop needs latitude and longitude. Orders from before the map have no delivery spot: then the order stays as it is.
function planTrip($shops, $dropLat, $dropLng)
{
    if ($dropLat === null) {
        return [$shops, null];
    }

    usort($shops, function ($a, $b) use ($dropLat, $dropLng) {
        return distanceKm($b['latitude'], $b['longitude'], $dropLat, $dropLng) <=> distanceKm($a['latitude'], $a['longitude'], $dropLat, $dropLng);
    });

    $km = 0;
    foreach ($shops as $n => $shop) {
        $next = $shops[$n + 1] ?? ['latitude' => $dropLat, 'longitude' => $dropLng];
        $km += distanceKm($shop['latitude'], $shop['longitude'], $next['latitude'], $next['longitude']);
    }

    return [$shops, $km];
}

// The job the rider is doing now (if any)
function currentJob($conn, $riderId)
{
    $stmt = mysqli_prepare($conn, "SELECT o.*, u.name AS customer FROM orders o JOIN users u ON u.user_id = o.user_id
                                   WHERE o.rider_id = ? AND o.status IN ('placed', 'preparing', 'ready', 'picked_up')
                                   ORDER BY o.order_id LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$job = currentJob($conn, $riderId);

// ---------- Buttons ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if (!tokenOk()) {
        flash('Please try again.', 'error');

    // Take a job. Only works if no other rider took it first.
    } elseif ($action === 'take') {
        if ($job) {
            flash('Finish your current delivery first.', 'error');
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE orders SET rider_id = ? WHERE order_id = ? AND rider_id IS NULL AND status IN ('preparing', 'ready')");
            mysqli_stmt_bind_param($stmt, 'ii', $riderId, $orderId);
            mysqli_stmt_execute($stmt);

            if (mysqli_stmt_affected_rows($stmt) === 1) {
                flash('Job taken! Go to the shops to collect the order.');
            } else {
                flash('Sorry, another rider took that job.', 'error');
            }
        }

    // Collected everything from the shops
    } elseif ($action === 'picked_up' && $job && $job['order_id'] === $orderId) {
        $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'picked_up' WHERE order_id = ? AND rider_id = ? AND status = 'ready'");
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $riderId);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) === 1) {
            flash('Picked up. Now take it to the customer.');
        } else {
            flash('Wait until every shop has packed its part.', 'error');
        }

    // Handed over: the customer gives the 4 digit code
    } elseif ($action === 'delivered' && $job && $job['order_id'] === $orderId) {
        if (trim($_POST['code'] ?? '') !== $job['delivery_code']) {
            flash('That code is wrong. Ask the customer for the 4 digit code on their order page.', 'error');
        } else {
            // The rider's location is not needed any more, so it is wiped
            $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'delivered', delivered_at = NOW(), rider_latitude = NULL, rider_longitude = NULL, rider_seen_at = NULL
                                           WHERE order_id = ? AND rider_id = ? AND status = 'picked_up'");
            mysqli_stmt_bind_param($stmt, 'ii', $orderId, $riderId);
            mysqli_stmt_execute($stmt);

            flash('Delivered! You earned ' . money(RIDER_EARNING) . '.');
        }
    }

    header('Location: index.php');
    exit;
}

// ---------- Today ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS trips, COALESCE(SUM(total), 0) AS cash FROM orders
                               WHERE rider_id = ? AND status = 'delivered' AND DATE(delivered_at) = CURDATE()");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$today = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// ---------- Stops of the current job, and its map ----------
$stops = [];
$tripKm = null;
$mapPoints = [];
if ($job) {
    $stmt = mysqli_prepare($conn, "SELECT os.status, s.name, s.address, s.phone, s.latitude, s.longitude,
                                          (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = os.order_id AND i.shop_id = os.shop_id) AS items
                                   FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                   WHERE os.order_id = ? AND os.status != 'rejected' ORDER BY s.name");
    mysqli_stmt_bind_param($stmt, 'i', $job['order_id']);
    mysqli_stmt_execute($stmt);
    [$stops, $tripKm] = planTrip(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), $job['latitude'], $job['longitude']);

    if ($tripKm !== null) {
        foreach ($stops as $n => $stop) {
            $mapPoints[] = mapPoint($stop['latitude'], $stop['longitude'], 'S', ($n + 1) . '. ' . $stop['name']);
        }
        $mapPoints[] = mapPoint($job['latitude'], $job['longitude'], 'H', 'Drop: ' . $job['customer']);
    }
}

// ---------- Jobs waiting for a rider ----------
$jobs = [];
if (!$job) {
    $jobs = mysqli_fetch_all(mysqli_query($conn, "SELECT o.order_id, o.address, o.total, o.status, o.created_at, o.latitude, o.longitude,
                                                         GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') AS shops,
                                                         COUNT(*) AS shop_count
                                                  FROM orders o
                                                  JOIN order_shops os ON os.order_id = o.order_id AND os.status != 'rejected'
                                                  JOIN shops s ON s.shop_id = os.shop_id
                                                  WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready')
                                                  GROUP BY o.order_id ORDER BY o.order_id"), MYSQLI_ASSOC);

    // How long each trip is, so the rider can choose
    foreach ($jobs as $n => $offer) {
        $stmt = mysqli_prepare($conn, "SELECT s.latitude, s.longitude FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                       WHERE os.order_id = ? AND os.status != 'rejected'");
        mysqli_stmt_bind_param($stmt, 'i', $offer['order_id']);
        mysqli_stmt_execute($stmt);
        [, $jobs[$n]['trip_km']] = planTrip(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), $offer['latitude'], $offer['longitude']);
    }
}

// ---------- Last deliveries ----------
$stmt = mysqli_prepare($conn, "SELECT order_id, address, total, delivered_at FROM orders
                               WHERE rider_id = ? AND status = 'delivered' ORDER BY delivered_at DESC LIMIT 10");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$history = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Load the page again every 30 seconds, for new jobs and packed orders -->
    <meta http-equiv="refresh" content="30">
    <title>Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>css/home.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/customer.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/panel.css">
</head>
<body>

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page">
        <?= showFlash() ?>

        <section class="earn-card">
            <span>Today's earnings</span>
            <strong><?= money($today['trips'] * RIDER_EARNING) ?></strong>
            <div class="earn-row">
                <span><?= $today['trips'] ?> <?= $today['trips'] == 1 ? 'delivery' : 'deliveries' ?></span>
                <span>Cash collected <?= money($today['cash']) ?></span>
            </div>
        </section>

        <?php if ($job): ?>
            <section class="box job">
                <div class="box-head">
                    <h2>Order #<?= $job['order_id'] ?></h2>
                    <?= orderStatus($job['status']) ?>
                </div>

                <?php if ($mapPoints): ?>
                    <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>" data-line="1"></div>
                    <p class="map-key"><span>Shops, in order</span><span class="key-home">Customer</span><span class="key-rider">You</span></p>
                    <p class="trip-line">
                        Trip about <?= kmText($tripKm) ?> in a straight line
                        <a href="<?= htmlspecialchars(directionsLink($job['status'] === 'picked_up' ? array_slice($mapPoints, -1) : $mapPoints)) ?>" target="_blank" rel="noopener" class="btn btn-outline">Directions in Google Maps</a>
                    </p>

                    <div class="share-location" data-order="<?= $job['order_id'] ?>" data-url="<?= BASE_URL ?>rider/location.php">
                        <?= tokenField() ?>
                        <p class="share-ask">
                            <strong>Share your location for this delivery?</strong>
                            The customer and the shops see where you are on their map. It is sent every 15 seconds, only while you have this order,
                            and it stops when the order is delivered. Only your last spot is kept, and it is wiped after delivery.
                        </p>
                        <p class="share-state muted">Not sharing your location.</p>
                        <button type="button" class="btn btn-green share-start">Allow</button>
                        <button type="button" class="btn btn-outline share-stop">Stop sharing</button>
                    </div>
                <?php endif; ?>

                <ol class="stops">
                    <?php foreach ($stops as $stop): ?>
                        <li class="<?= $job['status'] === 'picked_up' ? 'done' : '' ?>">
                            <span class="stop-tag">Pickup</span>
                            <strong><?= htmlspecialchars($stop['name']) ?></strong>
                            <span class="muted"><?= htmlspecialchars($stop['address'] ?? '') ?> · <?= $stop['items'] ?> <?= $stop['items'] == 1 ? 'item' : 'items' ?></span>
                            <span>
                                <?= shopPartStatus($stop['status']) ?>
                                <?php if ($stop['phone']): ?>
                                    <a href="tel:<?= htmlspecialchars($stop['phone']) ?>">Call shop</a>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>

                    <li class="drop">
                        <span class="stop-tag">Drop</span>
                        <strong><?= htmlspecialchars($job['customer']) ?></strong>
                        <span class="muted"><?= htmlspecialchars($job['address']) ?></span>
                        <?php if ($job['note']): ?>
                            <span class="muted">Note: <?= htmlspecialchars($job['note']) ?></span>
                        <?php endif; ?>
                        <span><a href="tel:<?= htmlspecialchars($job['phone']) ?>">Call <?= htmlspecialchars($job['phone']) ?></a></span>
                    </li>
                </ol>

                <p class="collect">Collect in cash <strong><?= money($job['total']) ?></strong></p>

                <?php if ($job['status'] === 'ready'): ?>
                    <form method="post" action="index.php">
                        <?= tokenField() ?>
                        <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                        <button type="submit" name="action" value="picked_up" class="btn btn-green btn-full">I have picked up everything</button>
                    </form>
                <?php elseif ($job['status'] === 'picked_up'): ?>
                    <form method="post" action="index.php" class="code-form">
                        <?= tokenField() ?>
                        <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                        <label for="code">Delivery code from the customer</label>
                        <input type="text" name="code" id="code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="••••" autocomplete="off" required>
                        <button type="submit" name="action" value="delivered" class="btn btn-green btn-full">Mark as delivered</button>
                    </form>
                <?php else: ?>
                    <p class="note">The shops are still packing. Go to the shops; this page updates by itself.</p>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="box">
                <h2>Jobs near you</h2>

                <?php if (!$jobs): ?>
                    <p class="empty">No jobs right now. This page checks again every 30 seconds.</p>
                <?php endif; ?>

                <?php foreach ($jobs as $offer): ?>
                    <div class="offer">
                        <div>
                            <strong>Order #<?= $offer['order_id'] ?> · <?= $offer['shop_count'] == 1 ? '1 shop' : $offer['shop_count'] . ' shops' ?></strong>
                            <span class="muted">Pickup: <?= htmlspecialchars($offer['shops']) ?></span>
                            <span class="muted">Drop: <?= htmlspecialchars($offer['address']) ?></span>
                            <span>
                                You earn <strong><?= money(RIDER_EARNING) ?></strong> · Collect <?= money($offer['total']) ?>
                                <?php if ($offer['trip_km'] !== null): ?>
                                    · Trip about <?= kmText($offer['trip_km']) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <form method="post" action="index.php">
                            <?= tokenField() ?>
                            <input type="hidden" name="order_id" value="<?= $offer['order_id'] ?>">
                            <button type="submit" name="action" value="take" class="btn btn-green">Accept job</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="box">
            <h2>Last deliveries</h2>

            <?php if (!$history): ?>
                <p class="empty">No deliveries yet.</p>
            <?php endif; ?>

            <?php foreach ($history as $trip): ?>
                <p class="bill-line">
                    <span>
                        #<?= $trip['order_id'] ?> · <?= htmlspecialchars($trip['address']) ?>
                        <small class="muted"><?= date('j M, g:i a', strtotime($trip['delivered_at'])) ?></small>
                    </span>
                    <span>+ <?= money(RIDER_EARNING) ?></span>
                </p>
            <?php endforeach; ?>
        </section>
    </main>

<?php if ($mapPoints): ?>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
    <script src="<?= BASE_URL ?>js/rider-location.js"></script>
<?php endif; ?>
</body>
</html>
