<?php
// Rider settings and functions. Used by the rider pages, the admin console and the vendor orders page.
//
// How a job finds a rider:
// 1. When every shop has accepted an order, it needs a rider.
// 2. sendOffers() offers it to the nearest online rider who is free. They have 60 seconds to accept or decline.
// 3. If they decline or the time runs out, it is offered to the next nearest rider.
// 4. After 3 riders said no, nobody is offered it any more: the admin gives it to a rider by hand.
require_once __DIR__ . '/helpers.php';

// RIDER_EXTRA_SHOP (NPR more for each extra shop), OFFER_SECONDS (time to accept a job) and
// MAX_OFFERS (riders asked before the admin gives the job) are settings: see SETTINGS in helpers.php.
const OFFLINE_AFTER_MINUTES = 10;   // an online rider whose page has been closed this long goes offline
const CODE_TRIES = 5;               // wrong delivery codes in a row before the rider has to wait 10 minutes

const VEHICLES = ['bike' => 'Motorbike', 'scooter' => 'Scooter', 'bicycle' => 'Bicycle'];

// The photos a rider sends to be approved. A bicycle needs no licence or blue book.
const RIDER_DOCUMENTS = [
    'citizenship_photo' => 'Citizenship card',
    'licence_photo'     => 'Driving licence',
    'bluebook_photo'    => 'Bike blue book',
];

// Where QuickKart can send a rider money
const PAYOUT_METHODS = ['esewa' => 'eSewa', 'khalti' => 'Khalti', 'bank' => 'Bank account'];

// The 4 steps of becoming a rider (rider/account.php)
const RIDER_STEPS = [1 => 'You', 2 => 'Vehicle', 3 => 'Documents', 4 => 'Payouts'];

// Which steps of becoming a rider are finished: [1 => true, 2 => false, ...]
function riderStepsDone($user, $rider)
{
    $documents = true;
    foreach (neededDocuments($rider['vehicle']) as $column => $label) {
        if (!$rider[$column]) {
            $documents = false;
        }
    }

    return [
        1 => $user['name'] !== '' && preg_match('/^9\d{9}$/', $user['phone'] ?? '') === 1 && !empty($user['photo']),
        2 => $rider['vehicle'] === 'bicycle' || (!empty($rider['vehicle_number']) && !empty($rider['licence_number'])),
        3 => $documents,
        4 => !empty($rider['payout_method']) && !empty($rider['payout_account']) && !empty($rider['payout_name']),
    ];
}

// "eSewa · 9812345678 (Ram Thapa)"
function payoutText($rider)
{
    if (!$rider['payout_method']) {
        return 'Not added yet';
    }
    return PAYOUT_METHODS[$rider['payout_method']] . ' · ' . $rider['payout_account'] . ' (' . $rider['payout_name'] . ')';
}

// The orders a rider is busy with (they have taken it and it is not finished)
const ACTIVE_JOB_SQL = "status IN ('placed', 'preparing', 'ready', 'picked_up')";

// What a rider earns for one order: more when they collect from more shops
function riderEarning($shopCount)
{
    return RIDER_EARNING + max(0, $shopCount - 1) * RIDER_EXTRA_SHOP;
}

// The documents this rider needs, for their vehicle
function neededDocuments($vehicle)
{
    return $vehicle === 'bicycle' ? ['citizenship_photo' => RIDER_DOCUMENTS['citizenship_photo']] : RIDER_DOCUMENTS;
}

// The rider's row in the riders table. Made here if it is missing (an account from before riders had one).
function riderProfile($conn, $userId)
{
    $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO riders (user_id) VALUES (?)');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT * FROM riders WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// "Motorbike · BA 12 PA 3456"
function vehicleText($rider)
{
    $text = VEHICLES[$rider['vehicle']] ?? 'Motorbike';
    return $rider['vehicle_number'] ? $text . ' · ' . $rider['vehicle_number'] : $text;
}

// The job the rider is doing now, with the customer's name, or null
function activeJob($conn, $riderId)
{
    $stmt = mysqli_prepare($conn, 'SELECT o.*, u.name AS customer, u.photo AS customer_photo FROM orders o JOIN users u ON u.user_id = o.user_id
                                   WHERE o.rider_id = ? AND o.' . ACTIVE_JOB_SQL . ' ORDER BY o.order_id LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// The shops of an order (not the ones that said no), with how many items each one has
function orderStops($conn, $orderId)
{
    $stmt = mysqli_prepare($conn, "SELECT os.shop_id, os.status, os.picked_up_at, s.name, s.address, s.phone, s.latitude, s.longitude,
                                          (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = os.order_id AND i.shop_id = os.shop_id) AS items
                                   FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                   WHERE os.order_id = ? AND os.status != 'rejected' ORDER BY s.name");
    mysqli_stmt_bind_param($stmt, 'i', $orderId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// The order of the trip: the shop farthest from the customer first, the nearest shop last, then the customer.
// Gives back [the shops in that order, km for the whole trip in straight lines].
// Orders from before the map have no delivery spot: then the shops stay as they are and the km is null.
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

// Minutes for a trip on a bike in town: about 20 km an hour (3 minutes a km), plus 2 minutes at each stop
function rideMinutes($km, $stops)
{
    return (int) round($km * 3) + 2 * $stops;
}

// Gives a waiting order to a rider: saves what they earn and how long the trip is.
// Only works if the order still needs a rider. Returns true if the rider got it.
function giveJob($conn, $orderId, $riderId)
{
    $stmt = mysqli_prepare($conn, 'SELECT latitude, longitude FROM orders WHERE order_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $orderId);
    mysqli_stmt_execute($stmt);
    $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$order) {
        return false;
    }

    [$stops, $km] = planTrip(orderStops($conn, $orderId), $order['latitude'], $order['longitude']);
    $earning = riderEarning(count($stops));
    $km = $km === null ? null : round($km, 2);

    $stmt = mysqli_prepare($conn, "UPDATE orders SET rider_id = ?, rider_earning = ?, trip_km = ?, rider_at = NOW()
                                   WHERE order_id = ? AND rider_id IS NULL AND status IN ('preparing', 'ready')");
    mysqli_stmt_bind_param($stmt, 'iidi', $riderId, $earning, $km, $orderId);
    mysqli_stmt_execute($stmt);
    $given = mysqli_stmt_affected_rows($stmt) === 1;

    // A rider with a job can't answer another offer: it goes to the next rider
    if ($given) {
        $stmt = mysqli_prepare($conn, 'SELECT name FROM users WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $riderId);
        mysqli_stmt_execute($stmt);
        $riderName = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] ?? 'A rider';
        notifyCustomer($conn, $orderId, $riderName . ' is your rider for order #' . $orderId . '.');

        $stmt = mysqli_prepare($conn, "UPDATE job_offers SET status = 'missed', answered_at = NOW() WHERE user_id = ? AND status = 'waiting' AND order_id != ?");
        mysqli_stmt_bind_param($stmt, 'ii', $riderId, $orderId);
        mysqli_stmt_execute($stmt);
    }

    return $given;
}

// Why a rider can give a job back
const CANCEL_REASONS = ['My bike broke down', 'I am too far away', 'I have an emergency', 'Something else'];

// The rider gives a job back, before they have collected anything from a shop.
// The order needs a rider again and goes to the next nearest one; this rider is not asked again.
// Returns true if it worked (false: they have collected something already, or it is not their job).
function cancelJob($conn, $orderId, $riderId, $reason)
{
    $stmt = mysqli_prepare($conn, "UPDATE orders SET rider_id = NULL, rider_earning = NULL, trip_km = NULL, rider_at = NULL,
                                          rider_latitude = NULL, rider_longitude = NULL, rider_seen_at = NULL, code_tries = 0, code_tried_at = NULL
                                   WHERE order_id = ? AND rider_id = ? AND status IN ('placed', 'preparing', 'ready')
                                     AND NOT EXISTS (SELECT 1 FROM order_shops os WHERE os.order_id = ? AND os.picked_up_at IS NOT NULL)");
    mysqli_stmt_bind_param($stmt, 'iii', $orderId, $riderId, $orderId);
    mysqli_stmt_execute($stmt);
    if (mysqli_stmt_affected_rows($stmt) !== 1) {
        return false;
    }

    // Remember it on the offer (a job the admin gave by hand has no offer yet, so one is made)
    $stmt = mysqli_prepare($conn, "INSERT INTO job_offers (order_id, user_id, status, reason, answered_at) VALUES (?, ?, 'cancelled', ?, NOW())
                                   ON DUPLICATE KEY UPDATE status = 'cancelled', reason = VALUES(reason), answered_at = NOW()");
    mysqli_stmt_bind_param($stmt, 'iis', $orderId, $riderId, $reason);
    mysqli_stmt_execute($stmt);

    notifyCustomer($conn, $orderId, 'Your rider had to give order #' . $orderId . ' back. We are finding another rider.');
    sendOffers($conn);
    return true;
}

// Riders who can get an offer now: approved, online, page open in the last 2 minutes,
// not on a delivery and not looking at another offer
function freeRiders($conn)
{
    return mysqli_fetch_all(mysqli_query($conn, "SELECT r.user_id, r.latitude, r.longitude, u.name
        FROM riders r JOIN users u ON u.user_id = r.user_id
        WHERE r.status = 'approved' AND r.is_online = 1 AND r.active_at >= NOW() - INTERVAL 2 MINUTE
          AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = r.user_id AND o." . ACTIVE_JOB_SQL . ")
          AND NOT EXISTS (SELECT 1 FROM job_offers jo WHERE jo.user_id = r.user_id AND jo.status = 'waiting')"), MYSQLI_ASSOC);
}

// Hands out job offers. Called whenever a rider page, the admin console or a vendor's orders page is used,
// so offers keep moving without a timer on the server.
function sendOffers($conn)
{
    // Only one page at a time does this, so a job is never offered to two riders at once
    if (!mysqli_fetch_row(mysqli_query($conn, "SELECT GET_LOCK('quickkart_offers', 5)"))[0]) {
        return;
    }

    // Offers nobody answered in time
    mysqli_query($conn, "UPDATE job_offers SET status = 'missed', answered_at = NOW()
                         WHERE status = 'waiting' AND offered_at < NOW() - INTERVAL " . OFFER_SECONDS . " SECOND");

    // Offers for orders that don't need a rider any more (cancelled, or the admin gave it to someone)
    mysqli_query($conn, "UPDATE job_offers jo JOIN orders o ON o.order_id = jo.order_id
                         SET jo.status = 'missed', jo.answered_at = NOW()
                         WHERE jo.status = 'waiting' AND (o.rider_id IS NOT NULL OR o.status NOT IN ('preparing', 'ready'))");

    // Offers to riders who are busy now (the admin gave them a job): they go to the next rider
    mysqli_query($conn, "UPDATE job_offers jo SET jo.status = 'missed', jo.answered_at = NOW()
                         WHERE jo.status = 'waiting'
                           AND EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = jo.user_id AND o." . ACTIVE_JOB_SQL . ")");

    // Riders who closed the page a while ago go offline, unless they are on a delivery
    mysqli_query($conn, "UPDATE riders SET is_online = 0, latitude = NULL, longitude = NULL
                         WHERE is_online = 1 AND (active_at IS NULL OR active_at < NOW() - INTERVAL " . OFFLINE_AFTER_MINUTES . " MINUTE)
                           AND user_id NOT IN (SELECT rider_id FROM orders WHERE rider_id IS NOT NULL AND " . ACTIVE_JOB_SQL . ")");

    // Orders that need a rider, have no offer waiting, and have not been offered to 3 riders yet (oldest first)
    $orders = mysqli_fetch_all(mysqli_query($conn, "SELECT o.order_id, o.latitude, o.longitude FROM orders o
        WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready')
          AND NOT EXISTS (SELECT 1 FROM job_offers jo WHERE jo.order_id = o.order_id AND jo.status = 'waiting')
          AND (SELECT COUNT(*) FROM job_offers jo WHERE jo.order_id = o.order_id) < " . MAX_OFFERS . "
        ORDER BY o.order_id"), MYSQLI_ASSOC);

    $riders = $orders ? freeRiders($conn) : [];

    foreach ($orders as $order) {
        if (!$riders) {
            break;
        }

        // Riders who already said no to this order are not asked again
        $stmt = mysqli_prepare($conn, 'SELECT user_id FROM job_offers WHERE order_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $order['order_id']);
        mysqli_stmt_execute($stmt);
        $askedBefore = array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), 'user_id');

        // The first shop of the trip is where the rider has to go first
        [$stops] = planTrip(orderStops($conn, $order['order_id']), $order['latitude'], $order['longitude']);
        if (!$stops) {
            continue;
        }
        $first = $stops[0];

        // The nearest free rider. Riders with no saved spot come after the others.
        $best = null;
        $bestKm = INF;
        foreach ($riders as $n => $rider) {
            if (in_array($rider['user_id'], $askedBefore)) {
                continue;
            }
            $km = ($rider['latitude'] === null || $first['latitude'] === null)
                ? 1000
                : distanceKm($rider['latitude'], $rider['longitude'], $first['latitude'], $first['longitude']);
            if ($best === null || $km < $bestKm) {
                $best = $n;
                $bestKm = $km;
            }
        }

        if ($best !== null) {
            $stmt = mysqli_prepare($conn, 'INSERT IGNORE INTO job_offers (order_id, user_id) VALUES (?, ?)');
            mysqli_stmt_bind_param($stmt, 'ii', $order['order_id'], $riders[$best]['user_id']);
            mysqli_stmt_execute($stmt);
            unset($riders[$best]);   // one offer at a time for each rider
        }
    }

    mysqli_query($conn, "SELECT RELEASE_LOCK('quickkart_offers')");
}

// The offer this rider can answer now, with the order's details and the seconds left, or null.
// $extraSeconds gives a little more time when they press Accept, for a slow phone.
function waitingOffer($conn, $riderId, $extraSeconds = 0)
{
    $seconds = OFFER_SECONDS + $extraSeconds;
    $stmt = mysqli_prepare($conn, "SELECT jo.job_offer_id, jo.order_id, o.address, o.total, o.latitude, o.longitude,
                                          TIMESTAMPDIFF(SECOND, NOW(), jo.offered_at + INTERVAL " . OFFER_SECONDS . " SECOND) AS seconds_left
                                   FROM job_offers jo JOIN orders o ON o.order_id = jo.order_id
                                   WHERE jo.user_id = ? AND jo.status = 'waiting' AND jo.offered_at >= NOW() - INTERVAL $seconds SECOND
                                     AND o.rider_id IS NULL AND o.status IN ('preparing', 'ready')
                                   LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// If the rider has collected from every shop, the order is on the way. Returns true if that happened now.
function checkAllPickedUp($conn, $orderId)
{
    $stmt = mysqli_prepare($conn, "UPDATE orders SET status = 'picked_up', picked_up_at = NOW()
                                   WHERE order_id = ? AND status = 'ready' AND rider_id IS NOT NULL
                                     AND NOT EXISTS (SELECT 1 FROM order_shops os
                                                     WHERE os.order_id = ? AND os.status != 'rejected' AND os.picked_up_at IS NULL)");
    mysqli_stmt_bind_param($stmt, 'ii', $orderId, $orderId);
    mysqli_stmt_execute($stmt);
    $onTheWay = mysqli_stmt_affected_rows($stmt) === 1;

    if ($onTheWay) {
        notifyCustomer($conn, $orderId, 'Order #' . $orderId . ' is on the way! Keep your delivery code ready.');
    }

    return $onTheWay;
}

// A short text that changes whenever the rider's page should change: online or not, a new offer,
// a new job, a shop packing or being collected, or a new chat message. js/rider-jobs.js asks rider/check.php for it
// every 10 seconds and loads the page again when it is different.
function riderState($conn, $riderId)
{
    $job = activeJob($conn, $riderId);
    if ($job) {
        $stmt = mysqli_prepare($conn, "SELECT SUM(status = 'ready'), SUM(picked_up_at IS NOT NULL), COUNT(*) FROM order_shops
                                       WHERE order_id = ? AND status != 'rejected'");
        mysqli_stmt_bind_param($stmt, 'i', $job['order_id']);
        mysqli_stmt_execute($stmt);
        [$ready, $picked, $shops] = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
        $unread = unreadMessages($conn, $job['order_id'], $riderId);
        return 'job-' . $job['order_id'] . '-' . $job['status'] . '-' . $ready . '-' . $picked . '-' . $shops . '-' . $unread;
    }

    $offer = waitingOffer($conn, $riderId);
    if ($offer) {
        return 'offer-' . $offer['job_offer_id'];
    }

    $stmt = mysqli_prepare($conn, 'SELECT is_online FROM riders WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));

    return $row && $row[0] ? 'online' : 'offline';
}

// The rider's money by week, newest first: deliveries, what they earned, the cash they collected,
// and settled_at (NULL = not settled with QuickKart yet).
// The rider keeps their earnings from the cash and hands in the rest.
function riderWeeks($conn, $riderId, $limit = 8)
{
    $week = weekStartSql('o.delivered_at');
    $stmt = mysqli_prepare($conn, "SELECT $week AS week_start, COUNT(*) AS deliveries, SUM(o.rider_earning) AS earnings,
                                          SUM(o.total) AS cash, MAX(p.settled_at) AS settled_at
                                   FROM orders o
                                   LEFT JOIN rider_payouts p ON p.user_id = o.rider_id AND p.week_start = $week
                                   WHERE o.rider_id = ? AND o.status = 'delivered'
                                   GROUP BY $week
                                   ORDER BY week_start DESC
                                   LIMIT ?");
    mysqli_stmt_bind_param($stmt, 'ii', $riderId, $limit);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// "Hand in NPR 760" or "QuickKart pays you NPR 40" for a week's cash minus earnings
function handInText($cash, $earnings)
{
    $left = $cash - $earnings;
    return $left >= 0 ? 'Hand in ' . money($left) : 'QuickKart pays you ' . money(-$left);
}

// A private folder for the riders' document photos: the .htaccess file stops the browser opening them
function riderDocumentsFolder()
{
    $folder = dirname(__DIR__) . '/uploads/riders';
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }
    if (!is_file($folder . '/.htaccess')) {
        // uploads/.htaccess lets pictures be opened, so this folder says no again for every file
        file_put_contents($folder . '/.htaccess', "# Riders' document photos. Only rider/document.php shows them.\n"
            . "# uploads/.htaccess lets pictures be opened, so this folder says no again for every file.\n"
            . "Require all denied\n\n<FilesMatch \".\">\n    Require all denied\n</FilesMatch>\n");
    }
}

// The rider bottom menu: Jobs, Earnings, History, Account. $page is the file name of the page that is open.
function riderTabs($page)
{
    $tabs = [
        'index.php'    => ['Jobs', '<path d="M3 7h18v12H3z"/><path d="M8 7V5h8v2"/>'],
        'earnings.php' => ['Earnings', '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'],
        'history.php'  => ['History', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>'],
        'account.php'  => ['Account', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>'],
    ];

    $html = '<nav class="rider-tabs">';
    foreach ($tabs as $file => [$label, $icon]) {
        $html .= '<a href="' . BASE_URL . 'rider/' . $file . '"' . ($file === $page ? ' class="active"' : '') . '>'
               . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $icon . '</svg>'
               . $label . '</a>';
    }

    return $html . '</nav>';
}
