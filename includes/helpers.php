<?php
// Small functions and settings used on many pages.
// Include it after db.php.

// ---------- Settings ----------
// The admin can change these on admin/settings.php. A changed one is saved in the settings table;
// the others use the number written here. Each one becomes a constant, like DELIVERY_FEE.
// name => [what it is, the number to use, smallest allowed, biggest allowed, unit]
const SETTINGS = [
    'commission_percent' => ['QuickKart keeps from each shop', 10, 0, 50, '%'],
    'delivery_fee'       => ['Delivery fee the customer pays', 49, 0, 500, 'NPR'],
    'free_delivery_from' => ['Free delivery when the items cost at least', 1000, 0, 100000, 'NPR'],
    'rider_earning'      => ['Rider earns for each delivery', 49, 0, 1000, 'NPR'],
    'rider_extra_shop'   => ['Rider earns more for each extra shop', 20, 0, 500, 'NPR'],
    'offer_seconds'      => ['Time a rider has to accept a job', 60, 15, 300, 'seconds'],
    'max_offers'         => ['Riders asked before the admin gives the job', 3, 1, 10, 'riders'],
    'low_stock'          => ['Low stock warning (sold by piece)', 5, 0, 1000, 'pieces'],
    'low_stock_grams'    => ['Low stock warning (sold by weight)', 2000, 0, 100000, 'grams'],
    'near_expiry_days'   => ['Near expiry warning', 7, 1, 60, 'days'],
];

// Read the saved settings once, then make the constants (COMMISSION_PERCENT, DELIVERY_FEE ...).
// If the settings table is not there yet (old database), the numbers above are used.
$savedSettings = [];
try {
    foreach (mysqli_fetch_all(mysqli_query($conn, 'SELECT name, value FROM settings')) as [$name, $value]) {
        $savedSettings[$name] = $value;
    }
} catch (mysqli_sql_exception $e) {
    $savedSettings = [];
}
foreach (SETTINGS as $name => $setting) {
    define(strtoupper($name), (int) ($savedSettings[$name] ?? $setting[1]));
}

// The weights a customer can choose for vegetables, fruits and other products sold by weight
const WEIGHTS = [250, 500, 1000];

const CATEGORIES = ['Vegetables', 'Fruits', 'Dairy & Eggs', 'Rice & Dal', 'Kitchen Basics', 'Snacks', 'Household'];
// A real photo for each category, from images/groceries/ (credits are in CREDITS.md there)
const CATEGORY_PHOTOS = [
    'Vegetables' => 'carrot.webp', 'Fruits' => 'banana.webp', 'Dairy & Eggs' => 'milk-packet.webp',
    'Rice & Dal' => 'rice.webp', 'Kitchen Basics' => 'salt.webp', 'Snacks' => 'bread.webp', 'Household' => 'soap.webp',
];

// The small round photo shown before a category name
function categoryIcon($name)
{
    if (!isset(CATEGORY_PHOTOS[$name])) {
        return '';
    }

    return '<img src="' . BASE_URL . 'images/groceries/' . CATEGORY_PHOTOS[$name] . '" alt="" class="cat-icon">';
}

// Parts of SQL for the products table, so every page decides "low" and "out of stock" the same way.
// "Low" uses the product's own reorder point if the vendor set one, otherwise 5 pieces or 2 kg.
// A product sold by weight is out of stock when less than the smallest weight (250 g) is left.
const LOW_STOCK_SQL = 'stock <= COALESCE(reorder_point, IF(by_weight = 1, ' . LOW_STOCK_GRAMS . ', ' . LOW_STOCK . '))';
const OUT_OF_STOCK_SQL = 'stock < IF(by_weight = 1, ' . WEIGHTS[0] . ', 1)';

// Stock that goes bad within NEAR_EXPIRY_DAYS days (a setting) shows as "Near expiry"
const NEAR_EXPIRY_SQL = 'expiry_date IS NOT NULL AND expiry_date <= CURDATE() + INTERVAL ' . NEAR_EXPIRY_DAYS . ' DAY';

// ---------- Map settings ----------

// Tokha-8, Kathmandu (the demo area). Used when a customer has not put their spot on the map yet.
const DEFAULT_LAT = 27.7525;
const DEFAULT_LNG = 85.3266;
const DEFAULT_PLACE = 'Tokha-8, Kathmandu';

// A spot must be inside Nepal (a box around the country), so a wrong click far away is not saved
const NEPAL_BOX = ['lat' => [26.3, 30.5], 'lng' => [80.0, 88.3]];

// A shop can choose to deliver up to 1 to 10 km away
const DELIVERY_KM_CHOICES = [1, 2, 3, 4, 5, 6, 8, 10];

// ---------- Logged in user ----------

// Only lets in a logged in user with this role (or one of these roles).
// Returns their row from the users table.
function requireRole($conn, $roles)
{
    // Not logged in: go to the login page, and come back to this page after logging in
    if (!isset($_SESSION['user_id'])) {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $here = stripos($uri, BASE_URL) === 0 ? substr($uri, strlen(BASE_URL)) : '';
        header('Location: ' . BASE_URL . 'account/login.php' . ($here !== '' ? '?next=' . urlencode($here) : ''));
        exit;
    }

    // Someone with another role is sent to their own dashboard
    if (!in_array($_SESSION['role'], (array) $roles)) {
        header('Location: ' . BASE_URL . 'account/dashboard.php');
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, email, phone, address, latitude, longitude, photo, role, blocked_at FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // The account was deleted while still logged in
    if (!$user) {
        header('Location: ' . BASE_URL . 'account/logout.php');
        exit;
    }

    // The admin blocked the account while it was logged in: log it out
    if ($user['blocked_at'] !== null) {
        session_destroy();
        header('Location: ' . BASE_URL . 'account/login.php?blocked=1');
        exit;
    }

    return $user;
}

// ---------- Forms ----------

// A random token in every form, so other websites can't send our forms for you
function tokenField()
{
    if (empty($_SESSION['token'])) {
        $_SESSION['token'] = bin2hex(random_bytes(16));
    }

    return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">';
}

function tokenOk()
{
    return !empty($_SESSION['token']) && hash_equals($_SESSION['token'], $_POST['token'] ?? '');
}

// Where to go back to after a form. Only our own pages, like "shop.php?id=2#p5".
function backTo($url, $default)
{
    return preg_match('/^[a-z-]+\.php(\?[\w=&%+.-]*)?(#[\w-]*)?$/', $url) ? $url : $default;
}

// A message shown once on the next page, e.g. flash('Order placed') or flash('Shop is closed', 'error')
function flash($message, $type = 'success')
{
    $_SESSION['flash'] = [$message, $type];
}

// Shows the message saved by flash() (if there is one) and forgets it
function showFlash()
{
    if (empty($_SESSION['flash'])) {
        return '';
    }

    [$message, $type] = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return '<p class="msg ' . $type . '">' . htmlspecialchars($message) . '</p>';
}

// ---------- Showing things ----------

// Money in Nepali rupees, e.g. "NPR 1,165"
function money($amount)
{
    return 'NPR ' . number_format($amount);
}

// Coloured label for an order's status
function orderStatus($status)
{
    $labels = [
        'placed'    => ['Waiting for shops', 'yellow'],
        'preparing' => ['Being packed', 'blue'],
        'ready'     => ['Ready for pickup', 'blue'],
        'picked_up' => ['On the way', 'green'],
        'delivered' => ['Delivered', 'green'],
        'cancelled' => ['Cancelled', 'red'],
    ];
    [$text, $colour] = $labels[$status] ?? [$status, 'grey'];

    return '<span class="status status-' . $colour . '">' . $text . '</span>';
}

// Coloured label for one shop's part of an order
function shopPartStatus($status)
{
    $labels = [
        'new'      => ['New', 'yellow'],
        'accepted' => ['Packing', 'blue'],
        'ready'    => ['Packed', 'green'],
        'rejected' => ['Not available', 'red'],
    ];
    [$text, $colour] = $labels[$status] ?? [$status, 'grey'];

    return '<span class="status status-' . $colour . '">' . $text . '</span>';
}

// Product photo, or a coloured box with its first letter
function productImage($product, $class = 'product-img')
{
    if ($product['photo'] && file_exists(dirname(__DIR__) . '/' . $product['photo'])) {
        return '<img src="' . BASE_URL . htmlspecialchars($product['photo']) . '" alt="" class="' . $class . '">';
    }

    $colours = ['green-bg', 'yellow-bg', 'blue-bg', 'purple-bg'];
    $colour = $colours[crc32($product['name']) % 4];
    $letter = mb_strtoupper(mb_substr($product['name'], 0, 1));

    return '<span class="' . $class . ' letter ' . $colour . '">' . htmlspecialchars($letter) . '</span>';
}

// ---------- Weight ----------

// "250 g", "500 g", "1 kg", "1.5 kg"
function weightLabel($grams)
{
    return $grams >= 1000 ? round($grams / 1000, 2) . ' kg' : $grams . ' g';
}

// Price of a weight, from the price of 1 kg. 1 kg for NPR 95: 500 g is NPR 48 (rounded).
function weightPrice($pricePerKg, $grams)
{
    return (int) round($pricePerKg * $grams / 1000);
}

// How much is left: "12.5 kg" for products sold by weight, "25" for the others
function stockText($product)
{
    return $product['by_weight'] ? round($product['stock'] / 1000, 2) . ' kg' : (string) $product['stock'];
}

function inStock($product)
{
    return $product['by_weight'] ? $product['stock'] >= WEIGHTS[0] : $product['stock'] > 0;
}

// The stock level at which a product needs more: its own reorder point, or 5 pieces / 2 kg
function reorderPoint($product)
{
    if (isset($product['reorder_point']) && $product['reorder_point'] !== null) {
        return (int) $product['reorder_point'];
    }

    return $product['by_weight'] ? LOW_STOCK_GRAMS : LOW_STOCK;
}

function isLowStock($product)
{
    return $product['stock'] <= reorderPoint($product);
}

// 'expired', 'near' (within 7 days) or '' when the product has no expiry problem
function expiryStatus($product)
{
    if (empty($product['expiry_date'])) {
        return '';
    }

    $daysLeft = (strtotime($product['expiry_date']) - strtotime(date('Y-m-d'))) / 86400;
    if ($daysLeft < 0) {
        return 'expired';
    }

    return $daysLeft <= NEAR_EXPIRY_DAYS ? 'near' : '';
}

// Coloured label for the expiry date: "Expired 3 Dec", "Expires 12 Dec"
function expiryLabel($product)
{
    $status = expiryStatus($product);
    $date = date('j M', strtotime($product['expiry_date'] ?? 'now'));

    if ($status === 'expired') {
        return '<span class="status status-red">Expired ' . $date . '</span>';
    }
    if ($status === 'near') {
        return '<span class="status status-yellow">Expires ' . $date . '</span>';
    }

    return empty($product['expiry_date']) ? '' : '<span class="muted">Expires ' . $date . '</span>';
}

// ---------- Weeks (for payouts) ----------

// The Sunday a week starts on (in Nepal the week starts on Sunday), as 'Y-m-d'
function weekStart($date)
{
    $time = strtotime(date('Y-m-d', strtotime($date)));
    return date('Y-m-d', $time - date('w', $time) * 86400);
}

// "8 – 14 Dec" for the week that starts on $start
function weekLabel($start)
{
    $from = strtotime($start);
    $to = $from + 6 * 86400;
    return date('M', $from) === date('M', $to)
        ? date('j', $from) . ' – ' . date('j M', $to)
        : date('j M', $from) . ' – ' . date('j M', $to);
}

// The same Sunday-start week in SQL, for a DATETIME column
function weekStartSql($column)
{
    return "DATE_SUB(DATE($column), INTERVAL DAYOFWEEK($column) - 1 DAY)";
}

// ---------- Photos ----------

// Saves an uploaded photo into a folder in uploads/.
// Returns [path, error]: the new file's path, or an error message.
function savePhoto($file, $folder, $prefix)
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['size'] > 2 * 1024 * 1024) {
        return [null, 'The photo must be smaller than 2 MB.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Upload failed. Please try again.'];
    }

    // Check that the file really is a picture, and which kind
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $image = getimagesize($file['tmp_name']);
    $mime = $image['mime'] ?? '';

    if (!isset($types[$mime])) {
        return [null, 'Please choose a JPG, PNG or WEBP picture.'];
    }

    // A new random file name, e.g. uploads/products/product_3_a3f9c2d1.jpg
    $path = 'uploads/' . $folder . '/' . $prefix . '_' . bin2hex(random_bytes(4)) . '.' . $types[$mime];

    if (!move_uploaded_file($file['tmp_name'], dirname(__DIR__) . '/' . $path)) {
        return [null, 'Could not save the photo. Please try again.'];
    }

    return [$path, ''];
}

// Deletes a photo we saved before. Only files inside uploads/ are touched.
function deleteUpload($path)
{
    if ($path && strpos($path, 'uploads/') === 0 && strpos($path, '..') === false && is_file(dirname(__DIR__) . '/' . $path)) {
        unlink(dirname(__DIR__) . '/' . $path);
    }
}

// ---------- Cart ----------
// The cart is kept in the session as "line" => quantity.
// A line is the product id and the weight in grams, e.g. "10-500" is Tomato 500 g.
// Products sold by piece have weight 0, e.g. "5-0" is Eggs.

function cartKey($productId, $grams)
{
    return $productId . '-' . $grams;
}

// Splits a line back into [product id, grams]. Old carts used only the product id.
function splitCartKey($key)
{
    $parts = explode('-', (string) $key);

    return [(int) $parts[0], (int) ($parts[1] ?? 0)];
}

function cartCount()
{
    return array_sum($_SESSION['cart'] ?? []);
}

// How much of a product is in the cart: grams for products sold by weight, pieces for the others
function cartAmount($productId)
{
    $amount = 0;

    foreach ($_SESSION['cart'] ?? [] as $key => $quantity) {
        [$id, $grams] = splitCartKey($key);
        if ($id === (int) $productId) {
            $amount += $quantity * ($grams ?: 1);
        }
    }

    return $amount;
}

function deliveryFee($subtotal)
{
    return $subtotal >= FREE_DELIVERY_FROM ? 0 : DELIVERY_FEE;
}

// Reads the products in the cart from the database, grouped by shop.
// Takes out products that were deleted, and lowers amounts that are more than the stock.
// Each item it gives back is one line: the product, plus grams, quantity, price (of one), unit and line_total.
function loadCart($conn)
{
    $cart = ['shops' => [], 'count' => 0, 'subtotal' => 0, 'changed' => false];
    $saved = $_SESSION['cart'] ?? [];

    // The lines of each product, smallest weight first
    $lines = [];
    foreach ($saved as $key => $quantity) {
        [$id, $grams] = splitCartKey($key);
        $lines[$id][$grams] = (int) $quantity;
    }

    if (!$lines) {
        $cart['delivery_fee'] = 0;
        $cart['total'] = 0;
        return $cart;
    }

    // The keys are product ids. intval makes sure they are only numbers.
    $ids = implode(',', array_map('intval', array_keys($lines)));
    $result = mysqli_query($conn, "SELECT p.*, s.name AS shop_name, s.name_np AS shop_name_np, s.is_open, s.open_time, s.close_time,
                                          s.latitude, s.longitude, s.delivery_km, s.status
                                   FROM products p JOIN shops s ON s.shop_id = p.shop_id
                                   WHERE p.product_id IN ($ids) ORDER BY s.name, p.name");
    $_SESSION['cart'] = [];

    while ($product = mysqli_fetch_assoc($result)) {
        $id = $product['product_id'];
        $stockLeft = $product['stock'];
        ksort($lines[$id]);

        foreach ($lines[$id] as $grams => $quantity) {
            // A weight that doesn't fit how the product is sold now (the vendor changed it)
            if ($product['by_weight'] ? !in_array($grams, WEIGHTS) : $grams !== 0) {
                $cart['changed'] = true;
                continue;
            }

            // Not more than the shop has. One of this line uses $each of the stock.
            $each = $product['by_weight'] ? $grams : 1;
            $fits = min($quantity, intdiv(max($stockLeft, 0), $each));

            if ($fits < $quantity) {
                $cart['changed'] = true;
            }
            if ($fits <= 0) {
                continue;
            }

            $stockLeft -= $fits * $each;
            $_SESSION['cart'][cartKey($id, $grams)] = $fits;

            $item = $product;
            $item['open_now'] = shopOpenNow($product);
            $item['grams'] = $grams;
            $item['quantity'] = $fits;
            $item['price'] = $product['by_weight'] ? weightPrice($product['price'], $grams) : $product['price'];
            $item['unit'] = $product['by_weight'] ? weightLabel($grams) : $product['unit'];
            $item['line_total'] = $fits * $item['price'];

            $shopId = $product['shop_id'];
            if (!isset($cart['shops'][$shopId])) {
                $cart['shops'][$shopId] = [
                    'name' => $product['shop_name'],
                    'name_np' => $product['shop_name_np'],
                    'is_open' => $product['is_open'],
                    'open_time' => $product['open_time'],
                    'close_time' => $product['close_time'],
                    'open_now' => shopOpenNow($product),
                    'latitude' => $product['latitude'],
                    'longitude' => $product['longitude'],
                    'delivery_km' => $product['delivery_km'],
                    'status' => $product['status'],
                    'items' => [],
                    'subtotal' => 0,
                ];
            }

            $cart['shops'][$shopId]['items'][] = $item;
            $cart['shops'][$shopId]['subtotal'] += $item['line_total'];
            $cart['count'] += $fits;
            $cart['subtotal'] += $item['line_total'];
        }

        unset($lines[$id]);
    }

    // Products that no longer exist
    if ($lines) {
        $cart['changed'] = true;
    }

    $cart['delivery_fee'] = deliveryFee($cart['subtotal']);
    $cart['total'] = $cart['subtotal'] + $cart['delivery_fee'];

    return $cart;
}

// ---------- Shops: shown to customers ----------

// Customers see a shop when the admin has approved it and it has a spot on the map.
// The same rule in SQL is SHOP_LIVE_SQL (for a shop called s).
const SHOP_LIVE_SQL = "(s.status = 'approved' AND s.latitude IS NOT NULL)";

function shopLive($shop)
{
    return ($shop['status'] ?? '') === 'approved' && $shop['latitude'] !== null;
}

// ---------- Shops: opening hours ----------

// Can customers order from the shop right now? The vendor has not pressed "Close the shop",
// and the time now is inside the opening hours. The same rule in SQL is OPEN_NOW_SQL (for a shop called s).
function shopOpenNow($shop)
{
    $now = date('H:i:s');
    return $shop['is_open'] && $now >= $shop['open_time'] && $now < $shop['close_time'];
}

const OPEN_NOW_SQL = '(s.is_open = 1 AND CURTIME() >= s.open_time AND CURTIME() < s.close_time)';

// "7:00 am" from "07:00:00"
function timeText($time)
{
    return date('g:i a', strtotime($time));
}

// "7:00 am – 9:00 pm"
function shopHours($shop)
{
    return timeText($shop['open_time']) . ' – ' . timeText($shop['close_time']);
}

// Why a shop is closed now: "Closed today", "Opens at 7:00 am" or "Closed · opens 7:00 am tomorrow"
function closedText($shop)
{
    if (!$shop['is_open']) {
        return 'Closed today';
    }

    return date('H:i:s') < $shop['open_time'] ? 'Opens at ' . timeText($shop['open_time']) : 'Closed · opens ' . timeText($shop['open_time']) . ' tomorrow';
}

// ---------- Map: spots and distances ----------
// A spot is a latitude and longitude, like 27.7525, 85.3266 (picked on a map, see js/map.js).

// Is this a real spot inside Nepal? (numbers from a form)
function validSpot($lat, $lng)
{
    return is_numeric($lat) && is_numeric($lng)
        && $lat >= NEPAL_BOX['lat'][0] && $lat <= NEPAL_BOX['lat'][1]
        && $lng >= NEPAL_BOX['lng'][0] && $lng <= NEPAL_BOX['lng'][1];
}

// The customer's delivery spot: [latitude, longitude, true], or Tokha-8 and false if they have not picked one
function customerSpot($user)
{
    if ($user['latitude'] !== null && $user['longitude'] !== null) {
        return [(float) $user['latitude'], (float) $user['longitude'], true];
    }

    return [DEFAULT_LAT, DEFAULT_LNG, false];
}

// Distance in km between two spots, in a straight line over the earth (the haversine formula).
// Roads are longer, so this is the shortest the trip can be.
function distanceKm($lat1, $lng1, $lat2, $lng2)
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

    return 6371 * 2 * asin(sqrt($a));   // 6371 km is the radius of the earth
}

// The same formula in SQL: km from a spot to the shop s, e.g. "ORDER BY " . distanceSql($lat, $lng).
// (float) makes sure only numbers go into the SQL.
function distanceSql($lat, $lng)
{
    $lat = (float) $lat;
    $lng = (float) $lng;

    return "(6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(s.latitude - $lat) / 2), 2)
            + COS(RADIANS($lat)) * COS(RADIANS(s.latitude)) * POWER(SIN(RADIANS(s.longitude - $lng) / 2), 2))))";
}

// "850 m" or "2.4 km"
function kmText($km)
{
    return $km < 1 ? round($km * 1000 / 10) * 10 . ' m' : round($km, 1) . ' km';
}

// Rough delivery time: about 15 minutes to pack the order, then about 6 minutes for each km on a bike
function deliveryMinutes($km)
{
    return (int) round(15 + $km * 6);
}

// Adds distance (km from the customer), too_far (the shop does not deliver that far) and open_now to a shop row
function addShopInfo($shop, $lat, $lng)
{
    $shop['distance'] = distanceKm($lat, $lng, $shop['latitude'], $shop['longitude']);
    $shop['too_far'] = $shop['distance'] > $shop['delivery_km'];
    $shop['open_now'] = shopOpenNow($shop);

    return $shop;
}

// What stops a cart from being ordered to this delivery spot: shops that are closed now,
// or that don't deliver that far. Gives back a list of messages (empty = everything is fine).
function cartProblems($cart, $lat, $lng)
{
    $problems = [];

    foreach ($cart['shops'] as $shop) {
        if (!shopLive($shop)) {
            $problems[] = $shop['name'] . ' is not taking orders yet.';
        } elseif (!$shop['open_now']) {
            $problems[] = $shop['name'] . ' is closed now (' . closedText($shop) . ').';
        } else {
            $km = distanceKm($lat, $lng, $shop['latitude'], $shop['longitude']);
            if ($km > $shop['delivery_km']) {
                $problems[] = $shop['name'] . ' delivers up to ' . (float) $shop['delivery_km'] . ' km away, and your delivery spot is ' . kmText($km) . ' away.';
            }
        }
    }

    return $problems;
}

// The rider's phone sends its spot every 15 seconds while it shares it (rider/location.php).
// Show it only if it came in the last 2 minutes, so an old spot is not shown as if the rider is there now.
function riderSpotFresh($order)
{
    return $order['rider_seen_at'] !== null && $order['rider_latitude'] !== null && strtotime($order['rider_seen_at']) >= time() - 120;
}

// A spot for a map, written as data for js/map.js. Letters: S = shop, H = home (delivery spot), R = rider.
function mapPoint($lat, $lng, $letter, $label, $link = '')
{
    return ['lat' => (float) $lat, 'lng' => (float) $lng, 'letter' => $letter, 'label' => $label, 'link' => $link];
}

// Google Maps directions through the spots in order (the last one is where the trip ends).
// Opens the Google Maps app on a phone. The start is where the phone is now.
function directionsLink($points)
{
    $last = array_pop($points);
    $url = 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . $last['lat'] . ',' . $last['lng'];

    if ($points) {
        $url .= '&waypoints=' . implode('|', array_map(fn($p) => $p['lat'] . ',' . $p['lng'], $points));
    }

    return $url;
}

// ---------- Vendors ----------

// The shop that belongs to a vendor, or null if they have not set one up yet
function findShop($conn, $userId)
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM shops WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// Menu of the vendor pages, with red numbers for new orders and for products that need attention
// (low stock, or near / past their expiry date)
function vendorMenu($conn, $shop)
{
    $stmt = mysqli_prepare($conn, "SELECT
            (SELECT COUNT(*) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
             WHERE os.shop_id = ? AND os.status = 'new' AND o.status != 'cancelled'),
            (SELECT COUNT(*) FROM products WHERE shop_id = ? AND (" . LOW_STOCK_SQL . " OR " . NEAR_EXPIRY_SQL . "))");
    mysqli_stmt_bind_param($stmt, 'ii', $shop['shop_id'], $shop['shop_id']);
    mysqli_stmt_execute($stmt);
    [$newOrders, $attention] = mysqli_fetch_row(mysqli_stmt_get_result($stmt));

    return [
        ['vendor/index.php', 'Dashboard', 0],
        ['vendor/orders.php', 'Orders', $newOrders],
        ['vendor/products.php', 'Products', $attention],
        ['vendor/forecast.php', 'Demand forecast', 0],
        ['vendor/analytics.php', 'Sales & payouts', 0],
        ['vendor/shop.php', 'My shop', 0],
    ];
}

// ---------- Payouts ----------

// A shop's money by week: its delivered orders minus the commission, newest week first.
// Each row: week_start, orders, gross, commission, net, paid_at (NULL = QuickKart has not paid it yet).
// Note: GROUP BY uses $week, not the name week_start. MySQL would read that name as the
// payouts.week_start column (empty for unpaid weeks) and put every unpaid week in one row.
function shopPayouts($conn, $shopId, $limit = 8)
{
    $week = weekStartSql('o.delivered_at');
    $stmt = mysqli_prepare($conn, "SELECT $week AS week_start, COUNT(*) AS orders, SUM(os.subtotal) AS gross,
                                          SUM(os.commission) AS commission, SUM(os.subtotal - os.commission) AS net,
                                          MAX(p.paid_at) AS paid_at
                                   FROM order_shops os
                                   JOIN orders o ON o.order_id = os.order_id
                                   LEFT JOIN payouts p ON p.shop_id = os.shop_id AND p.week_start = $week
                                   WHERE os.shop_id = ? AND os.status = 'ready' AND o.status = 'delivered'
                                   GROUP BY $week
                                   ORDER BY week_start DESC
                                   LIMIT ?");
    mysqli_stmt_bind_param($stmt, 'ii', $shopId, $limit);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// Money QuickKart still has to pay the shop (every week that is not paid yet)
function unpaidAmount($conn, $shopId)
{
    $week = weekStartSql('o.delivered_at');
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(os.subtotal - os.commission), 0)
                                   FROM order_shops os
                                   JOIN orders o ON o.order_id = os.order_id
                                   LEFT JOIN payouts p ON p.shop_id = os.shop_id AND p.week_start = $week
                                   WHERE os.shop_id = ? AND os.status = 'ready' AND o.status = 'delivered' AND p.payout_id IS NULL");
    mysqli_stmt_bind_param($stmt, 'i', $shopId);
    mysqli_stmt_execute($stmt);
    return (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
}

// ---------- Stock batches ----------
// Stock comes in batches, each with its own expiry date (the product_batches table).
// products.stock is the total. The batch that expires first is sold first (FEFO).
// Amounts are grams for products sold by weight, pieces for the others.

// The batches of a product that are still left, in the order they are sold (earliest expiry first, no date last)
function productBatches($conn, $productId)
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM product_batches WHERE product_id = ? AND quantity > 0
                                   ORDER BY expiry_date IS NULL, expiry_date, product_batch_id');
    mysqli_stmt_bind_param($stmt, 'i', $productId);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// products.expiry_date is the earliest date of the batches that are left,
// so "Near expiry" and "Expired" are about the stock that is on the shelf now
function updateExpiry($conn, $productId)
{
    $stmt = mysqli_prepare($conn, 'UPDATE products SET expiry_date = (SELECT MIN(expiry_date) FROM product_batches WHERE product_id = ? AND quantity > 0)
                                   WHERE product_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $productId, $productId);
    mysqli_stmt_execute($stmt);
}

// New stock arrived: adds it as a batch and to the product's stock. $expiry is 'Y-m-d' or null.
function addBatch($conn, $productId, $amount, $expiry)
{
    $stmt = mysqli_prepare($conn, 'INSERT INTO product_batches (product_id, quantity, expiry_date) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'iis', $productId, $amount, $expiry);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn, 'UPDATE products SET stock = stock + ? WHERE product_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $amount, $productId);
    mysqli_stmt_execute($stmt);

    updateExpiry($conn, $productId);
}

// Takes an amount out of the batches, starting with the batch that expires first.
// Used when a customer buys and when the vendor lowers the stock.
// Only the batches change here: the caller changes products.stock.
function takeFromBatches($conn, $productId, $amount)
{
    foreach (productBatches($conn, $productId) as $batch) {
        if ($amount <= 0) {
            break;
        }

        $take = min($amount, $batch['quantity']);
        $stmt = mysqli_prepare($conn, 'UPDATE product_batches SET quantity = quantity - ? WHERE product_batch_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $take, $batch['product_batch_id']);
        mysqli_stmt_execute($stmt);
        $amount -= $take;
    }

    // Batches that are used up are not needed any more
    $stmt = mysqli_prepare($conn, 'DELETE FROM product_batches WHERE product_id = ? AND quantity <= 0');
    mysqli_stmt_bind_param($stmt, 'i', $productId);
    mysqli_stmt_execute($stmt);

    updateExpiry($conn, $productId);
}

// Stock comes back (an order was cancelled, or a shop said no). It goes into the batch that expires first,
// because that is the batch it was taken from. If that batch is used up already, it becomes a batch with no date.
// Only the batches change here: the caller changes products.stock.
function returnToBatch($conn, $productId, $amount)
{
    $batches = productBatches($conn, $productId);

    if ($batches) {
        $stmt = mysqli_prepare($conn, 'UPDATE product_batches SET quantity = quantity + ? WHERE product_batch_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $amount, $batches[0]['product_batch_id']);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO product_batches (product_id, quantity) VALUES (?, ?)');
        mysqli_stmt_bind_param($stmt, 'ii', $productId, $amount);
    }
    mysqli_stmt_execute($stmt);

    updateExpiry($conn, $productId);
}

// ---------- Orders ----------

// Puts the stock back for the items of an order (or one shop's items in it)
function returnStock($conn, $orderId, $shopId = null)
{
    // For products sold by weight the stock is in grams: 2 x 500 g gives back 1000.
    // One product can have many lines (250 g and 500 g), so add them up first.
    $sql = 'SELECT product_id, SUM(quantity * COALESCE(grams, 1)) AS amount FROM order_items
            WHERE order_id = ? AND product_id IS NOT NULL' . ($shopId === null ? '' : ' AND shop_id = ?') . '
            GROUP BY product_id';

    $stmt = mysqli_prepare($conn, $sql);
    if ($shopId === null) {
        mysqli_stmt_bind_param($stmt, 'i', $orderId);
    } else {
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $shopId);
    }
    mysqli_stmt_execute($stmt);

    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $line) {
        $amount = (int) $line['amount'];

        $stmt = mysqli_prepare($conn, 'UPDATE products SET stock = stock + ? WHERE product_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $amount, $line['product_id']);
        mysqli_stmt_execute($stmt);

        returnToBatch($conn, $line['product_id'], $amount);
    }
}

// After a shop accepts, rejects or packs its part, work out the status of the whole order.
// Also works out the money again, because a rejected shop's items are not charged.
function updateOrderStatus($conn, $orderId)
{
    $stmt = mysqli_prepare($conn, 'SELECT status, subtotal FROM order_shops WHERE order_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $orderId);
    mysqli_stmt_execute($stmt);
    $parts = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    $subtotal = 0;
    $active = 0;
    $new = 0;
    $ready = 0;

    foreach ($parts as $part) {
        if ($part['status'] === 'rejected') {
            continue;
        }

        $active++;
        $subtotal += $part['subtotal'];

        if ($part['status'] === 'new') {
            $new++;
        } elseif ($part['status'] === 'ready') {
            $ready++;
        }
    }

    if ($active === 0) {
        $status = 'cancelled';     // every shop said no
    } elseif ($ready === $active) {
        $status = 'ready';         // every shop has packed its part
    } elseif ($new === 0) {
        $status = 'preparing';     // every shop has accepted
    } else {
        $status = 'placed';        // still waiting for a shop
    }

    $fee = $active === 0 ? 0 : deliveryFee($subtotal);

    // A coupon is worked out again on the new subtotal (it can be less, or nothing below its minimum)
    $stmt = mysqli_prepare($conn, 'SELECT c.* FROM orders o JOIN coupons c ON c.coupon_id = o.coupon_id WHERE o.order_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $orderId);
    mysqli_stmt_execute($stmt);
    $coupon = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $discount = $coupon && $active > 0 ? couponDiscount($coupon, $subtotal) : 0;

    $total = $subtotal + $fee - $discount;

    // Only orders that the rider has not picked up yet can change like this
    $stmt = mysqli_prepare($conn, "UPDATE orders SET status = ?, subtotal = ?, delivery_fee = ?, discount = ?, total = ?
                                   WHERE order_id = ? AND status IN ('placed', 'preparing', 'ready')");
    mysqli_stmt_bind_param($stmt, 'siiiii', $status, $subtotal, $fee, $discount, $total, $orderId);
    mysqli_stmt_execute($stmt);
}

// ---------- Chat and reviews ----------

// How many chat messages on an order this person has not seen yet (written by the other person)
function unreadMessages($conn, $orderId, $userId)
{
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM messages WHERE order_id = ? AND user_id != ? AND read_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'ii', $orderId, $userId);
    mysqli_stmt_execute($stmt);

    return (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
}

// The chips a customer can pick when they rate an order
const REVIEW_TAGS = ['On time', 'Friendly rider', 'Well packed', 'Fresh items', 'Good prices'];

// A rider's stars from customers: [average, how many reviews]. The average is null with no reviews.
// Reviews the admin hid don't count.
function riderRating($conn, $riderId)
{
    $stmt = mysqli_prepare($conn, 'SELECT AVG(rv.rider_stars), COUNT(*) FROM reviews rv JOIN orders o ON o.order_id = rv.order_id WHERE o.rider_id = ? AND rv.hidden_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);
    [$average, $count] = mysqli_fetch_row(mysqli_stmt_get_result($stmt));

    return [$average === null ? null : round($average, 1), (int) $count];
}

// A shop's stars from customers (orders it was part of and did not reject): [average, how many]
function shopRating($conn, $shopId)
{
    $stmt = mysqli_prepare($conn, "SELECT AVG(rv.shop_stars), COUNT(*) FROM reviews rv
                                   JOIN order_shops os ON os.order_id = rv.order_id AND os.status != 'rejected'
                                   WHERE os.shop_id = ? AND rv.hidden_at IS NULL");
    mysqli_stmt_bind_param($stmt, 'i', $shopId);
    mysqli_stmt_execute($stmt);
    [$average, $count] = mysqli_fetch_row(mysqli_stmt_get_result($stmt));

    return [$average === null ? null : round($average, 1), (int) $count];
}

// "★ 4.8 (12)", or "No ratings yet"
function ratingText($rating)
{
    [$average, $count] = $rating;
    return $average === null ? 'No ratings yet' : '★ ' . number_format($average, 1) . ' (' . $count . ')';
}

// ---------- Coupons ----------

// What a coupon takes off items that cost $subtotal (never more than the items cost)
function couponDiscount($coupon, $subtotal)
{
    if ($subtotal < $coupon['min_order']) {
        return 0;
    }
    if ($coupon['kind'] === 'percent') {
        $discount = (int) floor($subtotal * $coupon['value'] / 100);
        if ($coupon['max_discount']) {
            $discount = min($discount, (int) $coupon['max_discount']);
        }
    } else {
        $discount = (int) $coupon['value'];
    }

    return min($discount, $subtotal);
}

// Can this customer use the coupon on items that cost $subtotal? Gives back [the coupon, ''] or [null, why not].
function findCoupon($conn, $code, $userId, $subtotal)
{
    $code = strtoupper(trim($code));
    $stmt = mysqli_prepare($conn, "SELECT c.*,
                                          (SELECT COUNT(*) FROM orders o WHERE o.coupon_id = c.coupon_id AND o.status != 'cancelled') AS used,
                                          (SELECT COUNT(*) FROM orders o WHERE o.coupon_id = c.coupon_id AND o.status != 'cancelled' AND o.user_id = ?) AS used_by_me
                                   FROM coupons c WHERE c.code = ?");
    mysqli_stmt_bind_param($stmt, 'is', $userId, $code);
    mysqli_stmt_execute($stmt);
    $coupon = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $today = date('Y-m-d');

    if (!$coupon || !$coupon['is_active']) {
        return [null, 'That coupon code is not valid.'];
    }
    if ($today < $coupon['starts_on']) {
        return [null, 'That coupon starts on ' . date('j M', strtotime($coupon['starts_on'])) . '.'];
    }
    if ($today > $coupon['ends_on']) {
        return [null, 'That coupon has ended.'];
    }
    if ($coupon['max_uses'] !== null && $coupon['used'] >= $coupon['max_uses']) {
        return [null, 'That coupon has been used up.'];
    }
    if ($coupon['used_by_me'] > 0) {
        return [null, 'You have used that coupon already.'];
    }
    if ($subtotal < $coupon['min_order']) {
        return [null, 'That coupon needs items worth at least ' . money($coupon['min_order']) . '.'];
    }

    return [$coupon, ''];
}

// "10% off (up to NPR 100)" or "NPR 50 off", plus the minimum order
function couponText($coupon)
{
    $text = $coupon['kind'] === 'percent'
        ? $coupon['value'] . '% off' . ($coupon['max_discount'] ? ' (up to ' . money($coupon['max_discount']) . ')' : '')
        : money($coupon['value']) . ' off';

    return $text . ($coupon['min_order'] > 0 ? ' on ' . money($coupon['min_order']) . ' or more' : '');
}

// The coupon in the customer's cart (kept in the session), checked again: [coupon or null, discount, message]
function cartCoupon($conn, $cart, $userId)
{
    if (empty($_SESSION['coupon'])) {
        return [null, 0, ''];
    }
    [$coupon, $error] = findCoupon($conn, $_SESSION['coupon'], $userId, $cart['subtotal']);
    if (!$coupon) {
        return [null, 0, $error];
    }

    return [$coupon, couponDiscount($coupon, $cart['subtotal']), ''];
}

// ---------- Audit log ----------

// Remembers what an admin did, for admin/audit.php. $action is short, like 'rider approved'.
function auditLog($conn, $adminId, $action, $details)
{
    $details = mb_substr($details, 0, 255);
    $stmt = mysqli_prepare($conn, 'INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'iss', $adminId, $action, $details);
    mysqli_stmt_execute($stmt);
}

// ---------- Notifications (the bell on the customer pages) ----------

// Tells the customer of an order that something happened to it. It shows under the bell
// (customer/notifications.php) with a link to the order. $anchor can add a place on that page, like '#review'.
function notifyCustomer($conn, $orderId, $message, $anchor = '')
{
    $link = 'customer/order.php?id=' . (int) $orderId . $anchor;
    $stmt = mysqli_prepare($conn, 'INSERT INTO notifications (user_id, order_id, message, link) SELECT user_id, order_id, ?, ? FROM orders WHERE order_id = ?');
    mysqli_stmt_bind_param($stmt, 'ssi', $message, $link, $orderId);
    mysqli_stmt_execute($stmt);
}

// How many notifications the customer has not seen yet (the red number on the bell)
function unreadNotifications($conn, $userId)
{
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    return (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
}

// Which customer menu item is open on this page: 'home', 'shops', 'cart', 'orders', 'account' or ''.
// The top bar and the menu at the bottom (footer.php) colour that item green.
function customerTab()
{
    $tabs = [
        'index.php'    => 'home',
        'shops.php'    => 'shops',
        'shop.php'     => 'shops',
        'product.php'  => 'shops',
        'cart.php'     => 'cart',
        'checkout.php' => 'cart',
        'orders.php'   => 'orders',
        'order.php'    => 'orders',
        'chat.php'     => 'orders',
        'account.php'  => 'account',
        'location.php' => 'account',
        'profile.php'  => 'account',
    ];

    return $tabs[basename($_SERVER['SCRIPT_NAME'])] ?? '';
}
