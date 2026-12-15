<?php
// Admin overview: QuickKart in the last 30 days, a chart, where orders come from, orders waiting for a rider
// (with Give job), what needs the admin, and a health check of the system.
// The other admin pages are in this folder: orders, approvals, riders, shops, users, reviews,
// coupons, payouts, reports, audit and settings.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/charts.php';

$user = requireRole($conn, 'admin');

// Old links (index.php?tab=riders) go to the page that has that part now
$oldTabs = ['orders' => 'orders.php', 'users' => 'users.php', 'shops' => 'shops.php', 'riders' => 'riders.php', 'payouts' => 'payouts.php'];
if (isset($oldTabs[$_GET['tab'] ?? ''])) {
    header('Location: ' . $oldTabs[$_GET['tab']]);
    exit;
}

// Keep job offers moving (an offer that ran out goes to the next rider)
sendOffers($conn);

// ---------- Give a waiting order to a rider by hand ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $riderId = (int) ($_POST['user_id'] ?? 0);

    // The rider must be approved, not blocked, and not on another delivery
    $stmt = mysqli_prepare($conn, "SELECT u.name FROM riders r JOIN users u ON u.user_id = r.user_id
                                   WHERE r.user_id = ? AND r.status = 'approved' AND u.blocked_at IS NULL
                                     AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = r.user_id AND o." . ACTIVE_JOB_SQL . ")");
    mysqli_stmt_bind_param($stmt, 'i', $riderId);
    mysqli_stmt_execute($stmt);
    $rider = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (!$rider) {
        flash('Please choose an approved rider who is not on another delivery.', 'error');
    } elseif (giveJob($conn, $orderId, $riderId)) {
        sendOffers($conn);   // an offer that was waiting for this order is closed
        auditLog($conn, $user['user_id'], 'job given', 'Order #' . $orderId . ' given to rider ' . $rider['name']);
        flash('Order #' . $orderId . ' is now ' . $rider['name'] . "'s job. It shows on their Jobs page.");
    } else {
        flash('That order does not need a rider any more.', 'error');
    }

    header('Location: ' . backTo($_POST['back'] ?? '', 'index.php'));
    exit;
}

// ---------- The last 30 days ----------
$from = date('Y-m-d', strtotime('-29 days'));

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS orders, COALESCE(SUM(subtotal), 0) AS sales, COALESCE(SUM(delivery_fee), 0) AS fees,
                                      COALESCE(SUM(discount), 0) AS discounts, COALESCE(SUM(rider_earning), 0) AS rider_pay,
                                      AVG(TIMESTAMPDIFF(MINUTE, created_at, delivered_at)) AS minutes
                               FROM orders WHERE status = 'delivered' AND delivered_at >= ?");
mysqli_stmt_bind_param($stmt, 's', $from);
mysqli_stmt_execute($stmt);
$month = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(os.commission), 0) FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE o.status = 'delivered' AND os.status = 'ready' AND o.delivered_at >= ?");
mysqli_stmt_bind_param($stmt, 's', $from);
mysqli_stmt_execute($stmt);
$commission = (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];

// QuickKart keeps the commission and the delivery fees, and pays the riders and the coupons
$keeps = $commission + $month['fees'] - $month['discounts'] - $month['rider_pay'];

$stmt = mysqli_prepare($conn, "SELECT
    (SELECT COUNT(*) FROM shops WHERE status = 'approved') AS shops,
    (SELECT COUNT(DISTINCT os.shop_id) FROM order_shops os JOIN orders o ON o.order_id = os.order_id WHERE o.created_at >= ?) AS active_shops,
    (SELECT COUNT(*) FROM riders WHERE status = 'approved') AS riders,
    (SELECT COUNT(*) FROM riders WHERE status = 'approved' AND is_online = 1) AS riders_online,
    (SELECT COUNT(*) FROM orders WHERE " . ACTIVE_JOB_SQL . ") AS active_orders,
    (SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()) AS orders_today");
mysqli_stmt_bind_param($stmt, 's', $from);
mysqli_stmt_execute($stmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// ---------- Chart: sales and what QuickKart keeps, day by day (last 14 days) ----------
$chartFrom = date('Y-m-d', strtotime('-13 days'));
$daySales = [];
$dayKeeps = [];
$stmt = mysqli_prepare($conn, "SELECT DATE(delivered_at) AS day, SUM(subtotal) AS sales, SUM(delivery_fee - discount - COALESCE(rider_earning, 0)) AS keeps
                               FROM orders WHERE status = 'delivered' AND delivered_at >= ? GROUP BY DATE(delivered_at)");
mysqli_stmt_bind_param($stmt, 's', $chartFrom);
mysqli_stmt_execute($stmt);
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $daySales[$row['day']] = (int) $row['sales'];
    $dayKeeps[$row['day']] = (int) $row['keeps'];
}
$stmt = mysqli_prepare($conn, "SELECT DATE(o.delivered_at) AS day, SUM(os.commission) AS commission FROM order_shops os JOIN orders o ON o.order_id = os.order_id
                               WHERE o.status = 'delivered' AND os.status = 'ready' AND o.delivered_at >= ? GROUP BY DATE(o.delivered_at)");
mysqli_stmt_bind_param($stmt, 's', $chartFrom);
mysqli_stmt_execute($stmt);
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $dayKeeps[$row['day']] = ($dayKeeps[$row['day']] ?? 0) + (int) $row['commission'];
}
$labels = [];
$salesLine = [];
$keepsLine = [];
for ($day = $chartFrom; $day <= date('Y-m-d'); $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
    $labels[] = date('j M', strtotime($day));
    $salesLine[] = $daySales[$day] ?? 0;
    $keepsLine[] = $dayKeeps[$day] ?? 0;
}

// ---------- Where orders come from (last 30 days), and the shops ----------
$mapPoints = [];
$stmt = mysqli_prepare($conn, 'SELECT order_id, latitude, longitude FROM orders WHERE latitude IS NOT NULL AND created_at >= ? ORDER BY order_id DESC LIMIT 400');
mysqli_stmt_bind_param($stmt, 's', $from);
mysqli_stmt_execute($stmt);
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
    $mapPoints[] = mapPoint($row['latitude'], $row['longitude'], 'dot', 'Order #' . $row['order_id']);
}
foreach (mysqli_fetch_all(mysqli_query($conn, 'SELECT s.name, s.latitude, s.longitude FROM shops s WHERE ' . SHOP_LIVE_SQL), MYSQLI_ASSOC) as $shop) {
    $mapPoints[] = mapPoint($shop['latitude'], $shop['longitude'], 'S', $shop['name']);
}

// ---------- Orders waiting for a rider ----------
$orderSql = "SELECT o.order_id, o.status, o.total, o.created_at, u.name AS customer,
                    (SELECT COUNT(*) FROM order_shops os WHERE os.order_id = o.order_id AND os.status != 'rejected') AS shops
             FROM orders o JOIN users u ON u.user_id = o.user_id";
$noRider = mysqli_fetch_all(mysqli_query($conn, "$orderSql WHERE o.rider_id IS NULL AND o.status IN ('preparing', 'ready') ORDER BY o.order_id"), MYSQLI_ASSOC);

// Who each waiting order has been offered to
$offerInfo = [];
$rows = mysqli_query($conn, "SELECT jo.order_id, COUNT(*) AS tries, MAX(IF(jo.status = 'waiting', u.name, NULL)) AS asking,
                                    MAX(IF(jo.status = 'cancelled', CONCAT(u.name, ' gave it back: ', jo.reason), NULL)) AS gave_back
                             FROM job_offers jo JOIN users u ON u.user_id = jo.user_id GROUP BY jo.order_id");
foreach (mysqli_fetch_all($rows, MYSQLI_ASSOC) as $row) {
    $offerInfo[$row['order_id']] = $row;
}

// Riders the admin can give a job to: approved, not blocked and not on a delivery (online ones first)
$freeRiders = mysqli_fetch_all(mysqli_query($conn, "SELECT u.user_id, u.name, r.is_online FROM riders r JOIN users u ON u.user_id = r.user_id
                                                    WHERE r.status = 'approved' AND u.blocked_at IS NULL
                                                      AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.rider_id = r.user_id AND o." . ACTIVE_JOB_SQL . ")
                                                    ORDER BY r.is_online DESC, u.name"), MYSQLI_ASSOC);

$latest = mysqli_fetch_all(mysqli_query($conn, "$orderSql ORDER BY o.order_id DESC LIMIT 6"), MYSQLI_ASSOC);

// ---------- What needs the admin ----------
$needs = [];
$approvals = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT (SELECT COUNT(*) FROM shops WHERE status = 'waiting') + (SELECT COUNT(*) FROM riders WHERE status = 'waiting')"))[0];
if ($approvals) {
    $needs[] = ['approvals.php', $approvals . ($approvals == 1 ? ' shop or rider waits' : ' shops and riders wait') . ' for approval'];
}
$flagged = (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM reviews rv WHERE rv.hidden_at IS NULL AND ' . flaggedReviewSql()))[0];
if ($flagged) {
    $needs[] = ['reviews.php', $flagged . ($flagged == 1 ? ' review is' : ' reviews are') . ' flagged'];
}
$unpaid = count(unpaidShopWeeks($conn));
if ($unpaid) {
    $needs[] = ['payouts.php', $unpaid . ($unpaid == 1 ? ' shop week' : ' shop weeks') . ' to pay'];
}
$unsettled = count(unsettledRiderWeeks($conn));
if ($unsettled) {
    $needs[] = ['riders.php', $unsettled . ($unsettled == 1 ? ' rider week' : ' rider weeks') . ' of cash to settle'];
}
$noOwner = (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM shops WHERE user_id IS NULL'))[0];
if ($noOwner) {
    $needs[] = ['shops.php', $noOwner . ($noOwner == 1 ? ' shop has' : ' shops have') . ' no owner'];
}

// ---------- System health ----------
// Each check: [fine or not, what it is, what we found]. Secrets are never shown, only whether they are set.
function configSet($file, $constant)
{
    $path = __DIR__ . '/../config/' . $file;
    if (!is_file($path)) {
        return false;
    }
    require_once $path;
    return defined($constant) && constant($constant) !== '';
}
$health = [];
$health[] = [true, 'Database', 'Connected · MySQL ' . mysqli_get_server_info($conn)];
$health[] = [version_compare(PHP_VERSION, '8.0', '>='), 'PHP', 'Version ' . PHP_VERSION];
$google = configSet('google-config.php', 'GOOGLE_CLIENT_ID');
$health[] = [$google, 'Sign in with Google', $google ? 'Keys are set' : 'Keys are missing (see README)'];
$mail = configSet('mail-config.php', 'MAIL_PASSWORD');
$health[] = [$mail, 'Forgot password emails', $mail ? 'Gmail app password is set' : 'Not set up (see README)'];
$folders = [];
foreach (['profile', 'shops', 'products', 'riders'] as $folder) {
    if (!is_writable(__DIR__ . '/../uploads/' . $folder)) {
        $folders[] = $folder;
    }
}
$health[] = [!$folders, 'Photo uploads', $folders ? 'Can\'t save in uploads/' . implode(', uploads/', $folders) : 'All upload folders can be written'];
$lateOrders = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM orders WHERE rider_id IS NULL AND status IN ('preparing', 'ready') AND created_at < NOW() - INTERVAL 20 MINUTE"))[0];
$health[] = [$lateOrders === 0, 'Riders', $counts['riders_online'] . ' online now' . ($lateOrders ? ' · ' . $lateOrders . ' order(s) waiting over 20 min' : '')];

$page = 'admin/index.php';
$title = 'Overview';
$subtitle = 'QuickKart Nepal at a glance · last 30 days · ' . date('l, j M Y');
$hasMap = (bool) $mapPoints;
$hasChart = true;
include __DIR__ . '/../includes/admin-top.php';
?>
        <div class="stat-grid five">
            <div class="stat">
                <span>Sales (GMV)</span>
                <strong><?= money($month['sales']) ?></strong>
                <small><?= $month['orders'] ?> delivered orders</small>
            </div>
            <div class="stat">
                <span>QuickKart keeps</span>
                <strong><?= money($keeps) ?></strong>
                <small>Commission + delivery − riders − coupons</small>
            </div>
            <div class="stat">
                <span>Active shops</span>
                <strong><?= $counts['active_shops'] ?> / <?= $counts['shops'] ?></strong>
                <small>Shops with orders</small>
            </div>
            <div class="stat">
                <span>Riders online</span>
                <strong><?= $counts['riders_online'] ?> / <?= $counts['riders'] ?></strong>
                <small><?= $counts['active_orders'] ?> orders in progress now</small>
            </div>
            <div class="stat">
                <span>Average delivery</span>
                <strong><?= $month['minutes'] === null ? '—' : max(1, round($month['minutes'])) . ' min' ?></strong>
                <small>From order to door</small>
            </div>
        </div>

        <div class="panel-grid">
            <div>
                <section class="box">
                    <div class="box-head">
                        <h2>Sales and what QuickKart keeps</h2>
                        <a href="reports.php">Reports →</a>
                    </div>
                    <?php lineChart($labels, [['name' => 'Sales', 'values' => $salesLine], ['name' => 'QuickKart keeps', 'values' => $keepsLine]], 'money', 'Sales and what QuickKart keeps, last 14 days', 1000); ?>
                </section>

                <section class="box">
                    <div class="box-head">
                        <h2>Waiting for a rider</h2>
                        <a href="orders.php?tab=no_rider">Live orders →</a>
                    </div>
                    <?php if (!$noRider): ?>
                        <p class="empty">Every packed order has a rider.</p>
                    <?php endif; ?>
                    <?php foreach ($noRider as $order): ?>
                        <?php $info = $offerInfo[$order['order_id']] ?? ['tries' => 0, 'asking' => null, 'gave_back' => null]; ?>
                        <div class="waiting-order">
                            <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="order-row">
                                <span>
                                    <strong>Order #<?= $order['order_id'] ?></strong>
                                    <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= $order['shops'] ?> <?= $order['shops'] == 1 ? 'shop' : 'shops' ?> · <?= date('g:i a', strtotime($order['created_at'])) ?></span>
                                </span>
                                <?= orderStatus($order['status']) ?>
                                <strong><?= money($order['total']) ?></strong>
                            </a>
                            <?php if ($info['gave_back']): ?>
                                <p class="offer-info too-far"><?= htmlspecialchars($info['gave_back']) ?>.</p>
                            <?php endif; ?>
                            <p class="offer-info">
                                <?php if ($info['asking']): ?>
                                    Offered to <?= htmlspecialchars($info['asking']) ?> now (try <?= $info['tries'] ?> of <?= MAX_OFFERS ?>).
                                <?php elseif ($info['tries'] >= MAX_OFFERS): ?>
                                    <span class="too-far"><?= MAX_OFFERS ?> riders said no. Please give it to a rider.</span>
                                <?php elseif ($info['tries'] > 0): ?>
                                    <?= $info['tries'] ?> <?= $info['tries'] == 1 ? 'rider' : 'riders' ?> said no. Waiting for another rider to come online.
                                <?php else: ?>
                                    No rider online and free yet.
                                <?php endif; ?>
                            </p>
                            <?php if ($freeRiders): ?>
                                <form method="post" action="index.php" class="assign-form">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                    <select name="user_id" aria-label="Rider for order #<?= $order['order_id'] ?>">
                                        <?php foreach ($freeRiders as $free): ?>
                                            <option value="<?= $free['user_id'] ?>"><?= htmlspecialchars($free['name']) ?><?= $free['is_online'] ? ' (online)' : ' (offline)' ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="action" value="assign" class="btn btn-outline">Give job</button>
                                </form>
                            <?php else: ?>
                                <p class="note">No approved rider is free. <a href="riders.php">See riders →</a></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>

                <section class="box">
                    <div class="box-head">
                        <h2>Where orders come from</h2>
                        <span class="muted">Last 30 days</span>
                    </div>
                    <?php if ($mapPoints): ?>
                        <div class="map map-show" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
                        <p class="map-key"><span>Shops</span><span class="key-home">Orders (darker = more orders)</span></p>
                    <?php else: ?>
                        <p class="empty">No orders on the map yet.</p>
                    <?php endif; ?>
                </section>
            </div>

            <aside>
                <section class="box">
                    <h2>Needs you</h2>
                    <?php if (!$needs): ?>
                        <p class="empty">Nothing waiting. Everything is up to date.</p>
                    <?php endif; ?>
                    <?php foreach ($needs as [$link, $text]): ?>
                        <a href="<?= $link ?>" class="need-row"><?= htmlspecialchars($text) ?> <span>→</span></a>
                    <?php endforeach; ?>
                </section>

                <section class="box">
                    <h2>System health</h2>
                    <?php foreach ($health as [$ok, $name, $text]): ?>
                        <p class="health-row <?= $ok ? 'ok' : 'warn' ?>">
                            <span class="health-dot"></span>
                            <span><strong><?= htmlspecialchars($name) ?></strong><small><?= htmlspecialchars($text) ?></small></span>
                        </p>
                    <?php endforeach; ?>
                </section>

                <section class="box">
                    <div class="box-head">
                        <h2>Latest orders</h2>
                        <a href="orders.php?tab=all">All →</a>
                    </div>
                    <p class="note"><?= $counts['orders_today'] ?> today · <?= $counts['active_orders'] ?> in progress now</p>
                    <?php if (!$latest): ?>
                        <p class="empty">No orders yet.</p>
                    <?php endif; ?>
                    <?php foreach ($latest as $order): ?>
                        <a href="<?= BASE_URL ?>customer/order.php?id=<?= $order['order_id'] ?>" class="mini-order">
                            <span class="mini-order-top"><strong>#<?= $order['order_id'] ?> · <?= money($order['total']) ?></strong> <?= orderStatus($order['status']) ?></span>
                            <span class="muted"><?= htmlspecialchars($order['customer']) ?> · <?= date('j M, g:i a', strtotime($order['created_at'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </section>
            </aside>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
