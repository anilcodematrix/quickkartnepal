<?php
// Small functions and settings used on many pages.
// Include it after db.php.

// ---------- Settings (from the Figma admin screen) ----------

const DELIVERY_FEE = 49;          // NPR the customer pays for delivery
const FREE_DELIVERY_FROM = 1000;  // orders of NPR 1,000 or more have free delivery
const COMMISSION_PERCENT = 10;    // QuickKart keeps 10% of each shop's part of an order
const RIDER_EARNING = 49;         // NPR a rider earns for each delivery
const LOW_STOCK = 5;              // a product with this many or fewer is "low on stock"
const LOW_STOCK_GRAMS = 2000;     // for products sold by weight: 2 kg or less is "low on stock"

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

// Stock that goes bad within this many days shows as "Near expiry"
const NEAR_EXPIRY_DAYS = 7;
const NEAR_EXPIRY_SQL = 'expiry_date IS NOT NULL AND expiry_date <= CURDATE() + INTERVAL ' . NEAR_EXPIRY_DAYS . ' DAY';

// ---------- Logged in user ----------

// Only lets in a logged in user with this role (or one of these roles).
// Returns their row from the users table.
function requireRole($conn, $roles)
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . 'account/login.php');
        exit;
    }

    // Someone with another role is sent to their own dashboard
    if (!in_array($_SESSION['role'], (array) $roles)) {
        header('Location: ' . BASE_URL . 'account/dashboard.php');
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, email, phone, address, photo, role FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // The account was deleted while still logged in
    if (!$user) {
        header('Location: ' . BASE_URL . 'account/logout.php');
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
    $result = mysqli_query($conn, "SELECT p.*, s.name AS shop_name, s.name_np AS shop_name_np, s.is_open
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

// ---------- Orders ----------

// Puts the stock back for the items of an order (or one shop's items in it)
function returnStock($conn, $orderId, $shopId = null)
{
    // For products sold by weight the stock is in grams: 2 x 500 g gives back 1000.
    // One product can have many lines (250 g and 500 g), so add them up first.
    $sql = 'UPDATE products p
            JOIN (SELECT product_id, SUM(quantity * COALESCE(grams, 1)) AS amount
                  FROM order_items WHERE order_id = ?' . ($shopId === null ? '' : ' AND shop_id = ?') . '
                  GROUP BY product_id) i ON i.product_id = p.product_id
            SET p.stock = p.stock + i.amount';

    $stmt = mysqli_prepare($conn, $sql);
    if ($shopId === null) {
        mysqli_stmt_bind_param($stmt, 'i', $orderId);
    } else {
        mysqli_stmt_bind_param($stmt, 'ii', $orderId, $shopId);
    }

    mysqli_stmt_execute($stmt);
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
    $total = $subtotal + $fee;

    // Only orders that the rider has not picked up yet can change like this
    $stmt = mysqli_prepare($conn, "UPDATE orders SET status = ?, subtotal = ?, delivery_fee = ?, total = ?
                                   WHERE order_id = ? AND status IN ('placed', 'preparing', 'ready')");
    mysqli_stmt_bind_param($stmt, 'siiii', $status, $subtotal, $fee, $total, $orderId);
    mysqli_stmt_execute($stmt);
}
