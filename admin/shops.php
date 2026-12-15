<?php
// Admin: every kirana shop, on a map and in a table: approved or not, open or closed, rating, products, orders and owner.
// The admin can give a shop with no owner to a vendor, and stop a shop (it is hidden from customers until approved again).
// New shops are approved on admin/approvals.php.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

// ---------- Give a shop to a vendor ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'owner') {
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    $ownerId = (int) ($_POST['user_id'] ?? 0);

    // The new owner must be a vendor with no other shop
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE user_id = ? AND role = 'vendor'
                                   AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL AND shop_id != ?)");
    mysqli_stmt_bind_param($stmt, 'ii', $ownerId, $shopId);
    mysqli_stmt_execute($stmt);
    $vendor = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif ($ownerId !== 0 && !$vendor) {
        flash('Please choose a vendor who has no other shop.', 'error');
    } else {
        $owner = $ownerId === 0 ? null : $ownerId;
        $stmt = mysqli_prepare($conn, 'UPDATE shops SET user_id = ? WHERE shop_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $owner, $shopId);
        mysqli_stmt_execute($stmt);

        auditLog($conn, $user['user_id'], 'shop owner changed', 'Shop #' . $shopId . ' now belongs to ' . ($vendor['name'] ?? 'nobody'));
        flash($vendor ? 'The shop now belongs to ' . $vendor['name'] . '.' : 'The shop has no owner now.');
    }

    header('Location: shops.php');
    exit;
}

$filters = ['all' => 'All', 'approved' => 'Approved', 'waiting' => 'Waiting', 'rejected' => 'Not approved', 'no_owner' => 'No owner'];
$filter = isset($filters[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';
$where = match ($filter) {
    'approved', 'waiting', 'rejected' => "WHERE s.status = '$filter'",
    'no_owner' => 'WHERE s.user_id IS NULL',
    default => '',
};

$shops = mysqli_fetch_all(mysqli_query($conn, "SELECT s.*, u.name AS owner,
                                                      (SELECT COUNT(*) FROM products p WHERE p.shop_id = s.shop_id) AS products,
                                                      (SELECT COUNT(*) FROM order_shops os WHERE os.shop_id = s.shop_id) AS orders,
                                                      (SELECT AVG(rv.shop_stars) FROM reviews rv JOIN order_shops os ON os.order_id = rv.order_id AND os.status != 'rejected'
                                                       WHERE os.shop_id = s.shop_id AND rv.hidden_at IS NULL) AS stars,
                                                      (SELECT COUNT(*) FROM reviews rv JOIN order_shops os ON os.order_id = rv.order_id AND os.status != 'rejected'
                                                       WHERE os.shop_id = s.shop_id AND rv.hidden_at IS NULL) AS reviews
                                               FROM shops s LEFT JOIN users u ON u.user_id = s.user_id $where ORDER BY s.name"), MYSQLI_ASSOC);

// Vendors who don't have a shop yet
$freeVendors = mysqli_fetch_all(mysqli_query($conn, "SELECT user_id, name, email FROM users
                                                     WHERE role = 'vendor' AND user_id NOT IN (SELECT user_id FROM shops WHERE user_id IS NOT NULL)
                                                     ORDER BY name"), MYSQLI_ASSOC);

// Every shop that is on the map
$mapPoints = [];
foreach ($shops as $shop) {
    if ($shop['latitude'] !== null) {
        $mapPoints[] = mapPoint($shop['latitude'], $shop['longitude'], 'S', $shop['name'] . ' · delivers up to ' . (float) $shop['delivery_km'] . ' km'
            . ($shop['status'] !== 'approved' ? ' · not approved' : ''));
    }
}

$page = 'admin/shops.php';
$title = 'Shops';
$subtitle = 'Kirana shops, who owns them, and whether customers can see them.';
$hasMap = (bool) $mapPoints;
include __DIR__ . '/../includes/admin-top.php';
?>
        <nav class="tabs">
            <?php foreach ($filters as $key => $label): ?>
                <a href="shops.php?show=<?= $key ?>" class="<?= $filter === $key ? 'active' : '' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($mapPoints): ?>
            <section class="box">
                <div class="map map-show" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
            </section>
        <?php endif; ?>

        <section class="box table-box">
            <?php if (!$shops): ?>
                <p class="empty">No shops here.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Shop</th><th>Status</th><th>Rating</th><th>Products</th><th>Orders</th><th>Owner</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shops as $shop): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($shop['name']) ?></strong>
                                    <small><?= htmlspecialchars($shop['address'] ?? '') ?> · <?= shopHours($shop) ?></small>
                                </td>
                                <td>
                                    <?php if ($shop['status'] === 'waiting'): ?>
                                        <a href="approvals.php?tab=shops&amp;type=shop&amp;id=<?= $shop['shop_id'] ?>" class="status status-yellow">Waiting for approval</a>
                                    <?php elseif ($shop['status'] === 'rejected'): ?>
                                        <a href="approvals.php?tab=rejected&amp;type=shop&amp;id=<?= $shop['shop_id'] ?>" class="status status-red" title="<?= htmlspecialchars($shop['admin_note'] ?? '') ?>">Not approved</a>
                                    <?php elseif ($shop['latitude'] === null): ?>
                                        <span class="status status-yellow">Not on the map</span>
                                    <?php elseif (shopOpenNow($shop)): ?>
                                        <span class="status status-green">Open</span>
                                    <?php else: ?>
                                        <span class="status status-grey"><?= closedText($shop) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= ratingText([$shop['stars'] === null ? null : round($shop['stars'], 1), $shop['reviews']]) ?></td>
                                <td><?= $shop['products'] ?></td>
                                <td><?= $shop['orders'] ?></td>
                                <td>
                                    <form method="post" action="shops.php" class="owner-form">
                                        <?= tokenField() ?>
                                        <input type="hidden" name="action" value="owner">
                                        <input type="hidden" name="shop_id" value="<?= $shop['shop_id'] ?>">
                                        <select name="user_id" aria-label="Owner of <?= htmlspecialchars($shop['name']) ?>">
                                            <option value="0">No owner</option>
                                            <?php if ($shop['user_id']): ?>
                                                <option value="<?= $shop['user_id'] ?>" selected><?= htmlspecialchars($shop['owner']) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($freeVendors as $vendor): ?>
                                                <option value="<?= $vendor['user_id'] ?>"><?= htmlspecialchars($vendor['name'] . ' (' . $vendor['email'] . ')') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-outline">Save</button>
                                    </form>
                                </td>
                                <td>
                                    <?php if ($shop['status'] === 'approved'): ?>
                                        <details class="stop-rider">
                                            <summary>Stop</summary>
                                            <form method="post" action="approvals.php">
                                                <?= tokenField() ?>
                                                <input type="hidden" name="id" value="<?= $shop['shop_id'] ?>">
                                                <input type="hidden" name="back" value="shops.php">
                                                <input type="text" name="note" maxlength="255" placeholder="Why?" required>
                                                <button type="submit" name="action" value="reject_shop" class="btn btn-outline danger">Stop shop</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <p class="note">A vendor can own one shop. A new shop is hidden from customers until it is approved on <a href="approvals.php">Approvals</a>. A stopped shop is hidden again until it is approved.</p>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
