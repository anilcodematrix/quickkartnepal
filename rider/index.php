<?php
// Rider Jobs page, made for a phone screen.
// - Online / Offline switch and today's earnings.
// - While online and free: a job offer with a 60 second timer (Accept or Decline).
// - The job the rider is doing: collect from each shop in the order shown on the map, then go to the customer
//   and enter their code on rider/deliver.php.
// js/rider-jobs.js checks every 10 seconds and loads the page again when something changes.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, 'rider');
$riderId = $user['user_id'];
$rider = riderProfile($conn, $riderId);
$approved = $rider['status'] === 'approved';

// The page is open, so the rider is active (riders who close it for 10 minutes go offline by themselves)
$stmt = mysqli_prepare($conn, 'UPDATE riders SET active_at = NOW() WHERE user_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);

sendOffers($conn);

$job = activeJob($conn, $riderId);
// Every shop collected (for example the last one said no after the others were collected): the order is on the way
if ($job && $job['status'] === 'ready' && checkAllPickedUp($conn, $job['order_id'])) {
    $job = activeJob($conn, $riderId);
}

// ---------- Buttons ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if (!tokenOk()) {
        flash('Please try again.', 'error');

    // Go online. The phone's location comes with it if the rider allowed it (js/rider-jobs.js), to get the nearest jobs.
    } elseif ($action === 'online') {
        if (!$approved) {
            flash('You can go online after QuickKart approves your documents.', 'error');
        } else {
            $lat = $_POST['latitude'] ?? '';
            $lng = $_POST['longitude'] ?? '';
            if (validSpot($lat, $lng)) {
                $lat = round($lat, 6);
                $lng = round($lng, 6);
            } else {
                $lat = null;
                $lng = null;
            }
            $stmt = mysqli_prepare($conn, 'UPDATE riders SET is_online = 1, latitude = ?, longitude = ?, active_at = NOW() WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'ddi', $lat, $lng, $riderId);
            mysqli_stmt_execute($stmt);
            sendOffers($conn);
            flash('You are online. New jobs will show here.');
        }

    // Go offline: no more offers, and the saved spot is deleted
    } elseif ($action === 'offline') {
        $stmt = mysqli_prepare($conn, 'UPDATE riders SET is_online = 0, latitude = NULL, longitude = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $riderId);
        mysqli_stmt_execute($stmt);

        // An offer that was showing goes to the next rider
        $stmt = mysqli_prepare($conn, "UPDATE job_offers SET status = 'declined', answered_at = NOW() WHERE user_id = ? AND status = 'waiting'");
        mysqli_stmt_bind_param($stmt, 'i', $riderId);
        mysqli_stmt_execute($stmt);

        flash($job ? 'You are offline. You still have order #' . $job['order_id'] . ' to finish.' : 'You are offline. You will not get new jobs.');

    // Accept the job offer
    } elseif ($action === 'accept') {
        $offer = waitingOffer($conn, $riderId, 5);
        if ($job) {
            flash('Finish your current delivery first.', 'error');
        } elseif (!$offer || $offer['job_offer_id'] !== (int) ($_POST['offer_id'] ?? 0)) {
            flash('Sorry, this offer has ended.', 'error');
        } else {
            mysqli_begin_transaction($conn);
            if (giveJob($conn, $offer['order_id'], $riderId)) {
                $stmt = mysqli_prepare($conn, "UPDATE job_offers SET status = 'accepted', answered_at = NOW() WHERE job_offer_id = ?");
                mysqli_stmt_bind_param($stmt, 'i', $offer['job_offer_id']);
                mysqli_stmt_execute($stmt);
                mysqli_commit($conn);
                flash('Job accepted! Go to the first shop on the map.');
            } else {
                mysqli_rollback($conn);
                flash('Sorry, this job is not available any more.', 'error');
            }
        }

    // Decline it: it goes to the next nearest rider
    } elseif ($action === 'decline') {
        $offerId = (int) ($_POST['offer_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "UPDATE job_offers SET status = 'declined', answered_at = NOW() WHERE job_offer_id = ? AND user_id = ? AND status = 'waiting'");
        mysqli_stmt_bind_param($stmt, 'ii', $offerId, $riderId);
        mysqli_stmt_execute($stmt);
        sendOffers($conn);
        flash('Job declined.');

    // Give the job back (only before collecting anything). It goes to the next nearest rider.
    } elseif ($action === 'cancel_job' && $job && $job['order_id'] === $orderId) {
        $reason = $_POST['reason'] ?? '';
        if (!in_array($reason, CANCEL_REASONS)) {
            flash('Please choose why you can\'t do this job.', 'error');
        } elseif (cancelJob($conn, $orderId, $riderId, $reason)) {
            flash('You gave back order #' . $orderId . '. It goes to another rider now.');
        } else {
            flash('You have collected from a shop already, so you can\'t give this job back. Please call the customer, or QuickKart, if there is a problem.', 'error');
        }

    // Collected one shop's part. Only when that shop has packed it.
    } elseif ($action === 'pickup' && $job && $job['order_id'] === $orderId) {
        $shopId = (int) ($_POST['shop_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "UPDATE order_shops SET picked_up_at = NOW()
                                       WHERE order_id = ? AND shop_id = ? AND status = 'ready' AND picked_up_at IS NULL");
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $shopId);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) !== 1) {
            flash('That shop has not packed its part yet.', 'error');
        } elseif (checkAllPickedUp($conn, $orderId)) {
            flash('Everything is collected. Now take it to the customer.');
        } else {
            flash('Collected. Go to the next shop.');
        }
    }

    header('Location: index.php');
    exit;
}

$online = $approved && $rider['is_online'];

// ---------- Today ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS trips, COALESCE(SUM(rider_earning), 0) AS earned, COALESCE(SUM(total), 0) AS cash FROM orders
                               WHERE rider_id = ? AND status = 'delivered' AND DATE(delivered_at) = CURDATE()");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$today = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// ---------- A job offer ----------
$offer = null;
$offerStops = [];
$offerKm = null;
$offerMap = [];
$toFirstShop = null;
if (!$job && $online) {
    $offer = waitingOffer($conn, $riderId);
}
if ($offer) {
    [$offerStops, $offerKm] = planTrip(orderStops($conn, $offer['order_id']), $offer['latitude'], $offer['longitude']);
    if ($offerKm !== null) {
        foreach ($offerStops as $n => $stop) {
            $offerMap[] = mapPoint($stop['latitude'], $stop['longitude'], 'S', 'Pickup ' . ($n + 1) . ': ' . $stop['name']);
        }
        $offerMap[] = mapPoint($offer['latitude'], $offer['longitude'], 'H', 'Drop');
        if ($rider['latitude'] !== null) {
            $toFirstShop = distanceKm($rider['latitude'], $rider['longitude'], $offerStops[0]['latitude'], $offerStops[0]['longitude']);
        }
    }
}

// ---------- The job the rider is doing ----------
$stops = [];
$mapPoints = [];
$route = [];          // the stops still to go to (not collected yet), then the customer
$leftKm = null;
$nextStop = null;
if ($job) {
    [$stops, $tripKm] = planTrip(orderStops($conn, $job['order_id']), $job['latitude'], $job['longitude']);

    if ($tripKm !== null) {
        $lastCollected = null;
        foreach ($stops as $n => $stop) {
            $label = ($n + 1) . '. ' . $stop['name'] . ($stop['picked_up_at'] ? ' (collected)' : '');
            $mapPoints[] = mapPoint($stop['latitude'], $stop['longitude'], 'S', $label);
            if ($stop['picked_up_at']) {
                $lastCollected = $mapPoints[$n];
            } else {
                $route[] = $mapPoints[$n];
            }
        }
        $drop = mapPoint($job['latitude'], $job['longitude'], 'H', 'Drop: ' . $job['customer']);
        $mapPoints[] = $drop;
        $route[] = $drop;

        // How far is left: from the rider if they share their location, otherwise from the last shop
        // they collected from (or the first stop), through the stops still to go
        $leftKm = 0;
        if (riderSpotFresh($job)) {
            $from = ['lat' => $job['rider_latitude'], 'lng' => $job['rider_longitude']];
        } else {
            $from = $lastCollected ?? $route[0];
        }
        foreach ($route as $point) {
            $leftKm += distanceKm($from['lat'], $from['lng'], $point['lat'], $point['lng']);
            $from = $point;
        }
    }

    // The next place to go: the first shop not collected yet, or the customer
    foreach ($stops as $stop) {
        if (!$stop['picked_up_at']) {
            $nextStop = $stop['name'];
            break;
        }
    }
}

// ---------- While online and free: a map of the open shops near the rider ----------
$nearMap = [];
if ($online && !$job && !$offer) {
    $lat = $rider['latitude'] ?? DEFAULT_LAT;
    $lng = $rider['longitude'] ?? DEFAULT_LNG;
    $shops = mysqli_fetch_all(mysqli_query($conn, 'SELECT s.name, s.latitude, s.longitude, ' . distanceSql($lat, $lng) . ' AS km
                                                   FROM shops s WHERE ' . SHOP_LIVE_SQL . ' AND ' . OPEN_NOW_SQL . '
                                                   ORDER BY km LIMIT 15'), MYSQLI_ASSOC);
    foreach ($shops as $shop) {
        $nearMap[] = mapPoint($shop['latitude'], $shop['longitude'], 'S', $shop['name'] . ' · ' . kmText($shop['km']));
    }
    if ($rider['latitude'] !== null) {
        $nearMap[] = mapPoint($rider['latitude'], $rider['longitude'], 'R', 'You');
    }
}

// Chat messages from the customer that the rider has not read
$unread = $job ? unreadMessages($conn, $job['order_id'], $riderId) : 0;

// ---------- This week ----------
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS trips, COALESCE(SUM(rider_earning), 0) AS earned FROM orders
                               WHERE rider_id = ? AND status = 'delivered' AND " . weekStartSql('delivered_at') . " = ?");
$thisWeek = weekStart('today');
mysqli_stmt_bind_param($stmt, 'is', $riderId, $thisWeek);
mysqli_stmt_execute($stmt);
$week = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$state = riderState($conn, $riderId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Jobs - Rider - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="rider-body">

    <?php include __DIR__ . '/../includes/top-bar.php'; ?>

    <main class="rider-page" data-state="<?= htmlspecialchars($state) ?>" data-check-url="<?= BASE_URL ?>rider/check.php">
        <?= showFlash() ?>

        <section class="earn-card">
            <div class="earn-top">
                <span>Today's earnings</span>
                <?php if ($approved): ?>
                    <form method="post" action="index.php" class="<?= $online ? '' : 'go-online' ?>">
                        <?= tokenField() ?>
                        <input type="hidden" name="action" value="<?= $online ? 'offline' : 'online' ?>">
                        <input type="hidden" name="latitude" value="">
                        <input type="hidden" name="longitude" value="">
                        <button type="submit" class="online-switch <?= $online ? 'on' : '' ?>" aria-pressed="<?= $online ? 'true' : 'false' ?>"
                                title="<?= $online ? 'Go offline' : 'Go online' ?>">
                            <span class="knob"></span><?= $online ? 'Online' : 'Offline' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            <strong><?= money($today['earned']) ?></strong>
            <div class="earn-row">
                <span><?= $today['trips'] ?> <?= $today['trips'] == 1 ? 'delivery' : 'deliveries' ?></span>
                <span>Cash collected <?= money($today['cash']) ?></span>
            </div>
        </section>

        <?php if (!$approved && !$job): ?>
            <section class="box rider-status status-<?= $rider['status'] ?>">
                <?php if ($rider['status'] === 'waiting'): ?>
                    <h2>We are checking your documents</h2>
                    <p>QuickKart is looking at your vehicle details and documents. You can go online and take jobs after they are approved.</p>
                    <a href="account.php" class="btn btn-outline">See what you sent</a>
                <?php elseif ($rider['status'] === 'rejected'): ?>
                    <h2>Your documents were not approved</h2>
                    <?php if ($rider['admin_note']): ?>
                        <p class="admin-note">QuickKart says: <?= htmlspecialchars($rider['admin_note']) ?></p>
                    <?php endif; ?>
                    <p>Please fix your details and send them again.</p>
                    <a href="account.php" class="btn btn-green">Fix and send again</a>
                <?php else: ?>
                    <h2>Finish your rider profile</h2>
                    <p>Add your vehicle and a photo of your documents. QuickKart checks them, and then you can go online and take jobs.</p>
                    <a href="account.php" class="btn btn-green">Add vehicle and documents</a>
                <?php endif; ?>
            </section>

        <?php elseif ($job): ?>
            <section class="box job">
                <div class="box-head">
                    <h2>Order #<?= $job['order_id'] ?></h2>
                    <?= orderStatus($job['status']) ?>
                </div>

                <?php if ($mapPoints): ?>
                    <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>" data-line="1"></div>
                    <p class="map-key"><span>Shops, in order</span><span class="key-home">Customer</span><span class="key-rider">You</span></p>

                    <div class="eta-row">
                        <div>
                            <span>Next stop</span>
                            <strong><?= htmlspecialchars($nextStop ?? $job['customer']) ?></strong>
                        </div>
                        <div>
                            <span>Time left</span>
                            <strong>About <?= rideMinutes($leftKm, count($route)) ?> min</strong>
                        </div>
                        <div>
                            <span>Distance</span>
                            <strong><?= kmText($leftKm) ?></strong>
                        </div>
                    </div>
                    <a href="<?= htmlspecialchars(directionsLink($route)) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-full directions-btn">Directions in Google Maps</a>

                    <div class="share-location" data-order="<?= $job['order_id'] ?>" data-url="<?= BASE_URL ?>rider/location.php">
                        <?= tokenField() ?>
                        <div class="share-ask">
                            <strong>Share your location for this delivery?</strong>
                            The customer and the shops then see you coming on their map.
                            <ul>
                                <li>Sent every 15 seconds, only while you have this order</li>
                                <li>Stops by itself when the order is delivered</li>
                                <li>Only your last spot is kept, and it is deleted after delivery</li>
                            </ul>
                            <div class="share-buttons">
                                <button type="button" class="btn btn-outline share-later">Not now</button>
                                <button type="button" class="btn btn-green share-start">Allow</button>
                            </div>
                        </div>
                        <div class="share-bar">
                            <span class="share-dot"></span>
                            <span class="share-state">Sharing live location</span>
                            <button type="button" class="link-btn share-stop">Stop</button>
                        </div>
                        <button type="button" class="link-btn share-again">Share my live location</button>
                    </div>
                <?php endif; ?>

                <ol class="stops">
                    <?php foreach ($stops as $n => $stop): ?>
                        <li class="<?= $stop['picked_up_at'] ? 'done' : '' ?>">
                            <span class="stop-tag">Pickup <?= count($stops) > 1 ? $n + 1 : '' ?></span>
                            <strong><?= htmlspecialchars($stop['name']) ?></strong>
                            <span class="muted"><?= htmlspecialchars($stop['address'] ?? '') ?> · <?= $stop['items'] ?> <?= $stop['items'] == 1 ? 'item' : 'items' ?></span>
                            <span class="stop-actions">
                                <?php if ($stop['picked_up_at']): ?>
                                    <span class="status status-green">Collected <?= date('g:i a', strtotime($stop['picked_up_at'])) ?></span>
                                <?php else: ?>
                                    <?= shopPartStatus($stop['status']) ?>
                                <?php endif; ?>
                                <?php if ($stop['phone']): ?>
                                    <a href="tel:<?= htmlspecialchars($stop['phone']) ?>">Call shop</a>
                                <?php endif; ?>
                            </span>
                            <?php if (!$stop['picked_up_at'] && $stop['status'] === 'ready'): ?>
                                <form method="post" action="index.php">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                                    <input type="hidden" name="shop_id" value="<?= $stop['shop_id'] ?>">
                                    <button type="submit" name="action" value="pickup" class="btn btn-green">I have collected it</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>

                    <li class="drop">
                        <span class="stop-tag">Drop</span>
                        <strong><?= htmlspecialchars($job['customer']) ?></strong>
                        <span class="muted"><?= htmlspecialchars($job['address']) ?></span>
                        <?php if ($job['note']): ?>
                            <span class="muted">Note: <?= htmlspecialchars($job['note']) ?></span>
                        <?php endif; ?>
                        <span class="contact-buttons">
                            <a href="tel:<?= htmlspecialchars($job['phone']) ?>" class="btn btn-outline">Call</a>
                            <a href="<?= BASE_URL ?>account/chat.php?order=<?= $job['order_id'] ?>" class="btn btn-outline">
                                Chat<?php if ($unread): ?> <span class="chat-count"><?= $unread ?></span><?php endif; ?>
                            </a>
                        </span>
                    </li>
                </ol>

                <p class="collect">Collect in cash <strong><?= money($job['total']) ?></strong></p>
                <p class="bill-line"><span>You earn for this job</span> <strong><?= money($job['rider_earning']) ?></strong></p>

                <?php if ($job['status'] === 'picked_up'): ?>
                    <a href="deliver.php" class="btn btn-green btn-full">I've arrived · Enter the code</a>
                <?php elseif ($nextStop !== null): ?>
                    <p class="note">Press "I have collected it" at each shop. A shop that is still packing gets the button when it is ready; this page updates by itself.</p>
                <?php endif; ?>

                <?php $collectedAny = count(array_filter($stops, fn($stop) => $stop['picked_up_at'] !== null)) > 0; ?>
                <?php if (!$collectedAny): ?>
                    <details class="cancel-job">
                        <summary>Can't do this job? Cancel it</summary>
                        <form method="post" action="index.php">
                            <?= tokenField() ?>
                            <input type="hidden" name="order_id" value="<?= $job['order_id'] ?>">
                            <p class="note">The job goes to the next rider straight away, and you won't be offered it again. Please only cancel when you really can't do it.</p>
                            <?php foreach (CANCEL_REASONS as $n => $reasonText): ?>
                                <label class="cancel-reason">
                                    <input type="radio" name="reason" value="<?= htmlspecialchars($reasonText) ?>" required>
                                    <?= htmlspecialchars($reasonText) ?>
                                </label>
                            <?php endforeach; ?>
                            <button type="submit" name="action" value="cancel_job" class="btn btn-outline danger btn-full">Cancel this job</button>
                        </form>
                    </details>
                <?php else: ?>
                    <p class="note cancel-note">You have collected from a shop, so this job can't be cancelled now. If there is a problem, call the customer or QuickKart.</p>
                <?php endif; ?>
            </section>

        <?php elseif ($offer): ?>
            <section class="box offer-card">
                <div class="offer-head">
                    <div class="offer-timer" data-seconds="<?= max(0, (int) $offer['seconds_left']) ?>" data-total="<?= OFFER_SECONDS ?>">
                        <svg viewBox="0 0 64 64" aria-hidden="true">
                            <circle class="timer-track" cx="32" cy="32" r="26"/>
                            <circle class="timer-bar" cx="32" cy="32" r="26"/>
                        </svg>
                        <span class="timer-text"><?= max(0, (int) $offer['seconds_left']) ?></span>
                    </div>
                    <div>
                        <h2>New job · Order #<?= $offer['order_id'] ?></h2>
                        <span class="muted"><?= count($offerStops) > 1 ? 'Batched · ' . count($offerStops) . ' shops, one trip' : '1 shop' ?></span>
                    </div>
                </div>

                <div class="offer-numbers">
                    <div><span>You earn</span><strong><?= money(riderEarning(count($offerStops))) ?></strong></div>
                    <div><span>Trip</span><strong><?= $offerKm === null ? '—' : kmText($offerKm) ?></strong></div>
                    <div><span>Collect cash</span><strong><?= money($offer['total']) ?></strong></div>
                </div>

                <?php if ($offerMap): ?>
                    <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($offerMap)) ?>" data-line="1"></div>
                <?php endif; ?>
                <?php if ($toFirstShop !== null): ?>
                    <p class="note">The first shop is <?= kmText($toFirstShop) ?> from where you went online.</p>
                <?php endif; ?>

                <ol class="stops">
                    <?php foreach ($offerStops as $n => $stop): ?>
                        <li>
                            <span class="stop-tag">Pickup <?= count($offerStops) > 1 ? $n + 1 : '' ?></span>
                            <strong><?= htmlspecialchars($stop['name']) ?></strong>
                            <span class="muted"><?= htmlspecialchars($stop['address'] ?? '') ?> · <?= $stop['items'] ?> <?= $stop['items'] == 1 ? 'item' : 'items' ?></span>
                        </li>
                    <?php endforeach; ?>
                    <li class="drop">
                        <span class="stop-tag">Drop</span>
                        <span class="muted"><?= htmlspecialchars($offer['address']) ?></span>
                    </li>
                </ol>

                <div class="offer-buttons">
                    <form method="post" action="index.php">
                        <?= tokenField() ?>
                        <input type="hidden" name="offer_id" value="<?= $offer['job_offer_id'] ?>">
                        <button type="submit" name="action" value="decline" class="btn btn-outline btn-full">Decline</button>
                    </form>
                    <form method="post" action="index.php">
                        <?= tokenField() ?>
                        <input type="hidden" name="offer_id" value="<?= $offer['job_offer_id'] ?>">
                        <button type="submit" name="action" value="accept" class="btn btn-green btn-full">Accept job</button>
                    </form>
                </div>
            </section>

        <?php elseif ($online): ?>
            <section class="box waiting-jobs">
                <span class="pulse"></span>
                <h2>Looking for jobs near you</h2>
                <p>When a shop near you has an order ready, it shows here with a 60 second timer. Keep this page open.</p>
                <?php if ($nearMap): ?>
                    <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($nearMap)) ?>"></div>
                    <p class="map-key"><span>Shops open now</span><?php if ($rider['latitude'] !== null): ?><span class="key-rider">You</span><?php endif; ?></p>
                <?php endif; ?>
            </section>

        <?php else: ?>
            <section class="box waiting-jobs off">
                <h2>You are offline</h2>
                <p>Press <strong>Offline</strong> at the top to go online and get jobs.</p>
                <p class="note">When you go online, your phone's location is saved once (if you allow it), so you get the jobs nearest to you.
                    It is deleted when you go offline.</p>
            </section>
        <?php endif; ?>

        <?php if ($approved): ?>
            <a href="earnings.php" class="box week-link">
                <span>This week · <?= weekLabel($thisWeek) ?></span>
                <strong><?= money($week['earned']) ?> <small class="muted">from <?= $week['trips'] ?> <?= $week['trips'] == 1 ? 'delivery' : 'deliveries' ?></small></strong>
                <span class="week-link-more">Earnings →</span>
            </a>
        <?php endif; ?>
    </main>

    <?= riderTabs('index.php') ?>

<?php if ($mapPoints || $offerMap || $nearMap): ?>
    <?php include __DIR__ . '/../includes/map-scripts.php'; ?>
<?php endif; ?>
<?php if ($mapPoints): ?>
    <script src="<?= asset('js/rider-location.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset('js/rider-jobs.js') ?>"></script>
</body>
</html>
