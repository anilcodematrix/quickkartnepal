<?php
// Admin: new shops and new riders waiting for approval.
// A new shop is hidden from customers until it is approved. A new rider can't go online until they are approved.
// Click one in the list to see its details on the right, then Approve, or Reject with a reason
// (the shop owner or rider sees the reason, fixes it and sends again).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

// ---------- Approve or reject ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $back = backTo($_POST['back'] ?? '', 'approvals.php');

    if (!tokenOk()) {
        flash('Please try again.', 'error');
    } elseif (in_array($action, ['reject_shop', 'reject_rider']) && ($note === '' || mb_strlen($note) > 255)) {
        flash('Please write why (up to 255 letters), so they know what to fix.', 'error');

    } elseif ($action === 'approve_shop') {
        $stmt = mysqli_prepare($conn, "UPDATE shops SET status = 'approved', approved_at = NOW(), admin_note = NULL WHERE shop_id = ? AND status != 'approved'");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) === 1) {
            auditLog($conn, $user['user_id'], 'shop approved', 'Shop #' . $id . ' approved');
            flash('The shop is approved. Customers near it can see it now.');
        } else {
            flash('That shop has changed. Please look again.', 'error');
        }

    } elseif ($action === 'reject_shop') {
        $stmt = mysqli_prepare($conn, "UPDATE shops SET status = 'rejected', admin_note = ? WHERE shop_id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $note, $id);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'shop rejected', 'Shop #' . $id . ': ' . $note);
        flash('Done. The shop is hidden from customers, and the owner sees your note.');

    } elseif ($action === 'approve_rider') {
        $stmt = mysqli_prepare($conn, "UPDATE riders SET status = 'approved', approved_at = NOW(), admin_note = NULL WHERE user_id = ? AND status = 'waiting'");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) === 1) {
            auditLog($conn, $user['user_id'], 'rider approved', 'Rider #' . $id . ' approved');
            flash('The rider is approved. They can go online now.');
        } else {
            flash('That rider has changed. Please look again.', 'error');
        }

    } elseif ($action === 'reject_rider') {
        // A stopped rider goes offline. A job they already have stays with them, so the customer still gets it.
        $stmt = mysqli_prepare($conn, "UPDATE riders SET status = 'rejected', admin_note = ?, is_online = 0, latitude = NULL, longitude = NULL
                                       WHERE user_id = ? AND status IN ('waiting', 'approved')");
        mysqli_stmt_bind_param($stmt, 'si', $note, $id);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'rider rejected', 'Rider #' . $id . ': ' . $note);
        flash('Done. The rider sees your note and can send their details again.');
    }

    header('Location: ' . $back);
    exit;
}

// ---------- The list ----------
$shopSql = "SELECT 'shop' AS type, s.shop_id AS id, s.name, s.address AS place, s.status, s.admin_note, s.created_at AS sent_at,
                   s.latitude IS NOT NULL AS on_map, NULL AS photos
            FROM shops s";
$riderSql = "SELECT 'rider' AS type, u.user_id AS id, u.name, r.vehicle AS place, r.status, r.admin_note, COALESCE(r.sent_at, u.created_at) AS sent_at,
                    NULL AS on_map, (r.citizenship_photo IS NOT NULL) + (r.licence_photo IS NOT NULL) + (r.bluebook_photo IS NOT NULL) AS photos
             FROM riders r JOIN users u ON u.user_id = r.user_id";

$tabs = [
    'all'      => ['All waiting', "($shopSql WHERE s.status = 'waiting') UNION ALL ($riderSql WHERE r.status = 'waiting')"],
    'shops'    => ['Shops', "$shopSql WHERE s.status = 'waiting'"],
    'riders'   => ['Riders', "$riderSql WHERE r.status = 'waiting'"],
    'rejected' => ['Not approved', "($shopSql WHERE s.status = 'rejected') UNION ALL ($riderSql WHERE r.status = 'rejected')"],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'all';

$counts = [];
foreach ($tabs as $key => [$label, $sql]) {
    $counts[$key] = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM ($sql) AS t"))[0];
}
$items = mysqli_fetch_all(mysqli_query($conn, "SELECT * FROM ({$tabs[$tab][1]}) AS t ORDER BY sent_at"), MYSQLI_ASSOC);

// ---------- The one that is open (right side) ----------
$type = ($_GET['type'] ?? '') === 'rider' ? 'rider' : 'shop';
$openId = (int) ($_GET['id'] ?? 0);
$open = null;
$mapPoints = [];
if ($openId) {
    if ($type === 'shop') {
        $stmt = mysqli_prepare($conn, 'SELECT s.*, u.name AS owner, u.email AS owner_email, u.phone AS owner_phone,
                                              (SELECT COUNT(*) FROM products p WHERE p.shop_id = s.shop_id) AS products
                                       FROM shops s LEFT JOIN users u ON u.user_id = s.user_id WHERE s.shop_id = ?');
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT u.user_id, u.name, u.email, u.phone, u.photo, u.created_at, r.*
                                       FROM riders r JOIN users u ON u.user_id = r.user_id WHERE r.user_id = ?');
    }
    mysqli_stmt_bind_param($stmt, 'i', $openId);
    mysqli_stmt_execute($stmt);
    $open = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($open && $type === 'shop' && $open['latitude'] !== null) {
        $mapPoints[] = mapPoint($open['latitude'], $open['longitude'], 'S', $open['name']);
    }
}
$here = 'approvals.php?tab=' . $tab . ($open ? '&type=' . $type . '&id=' . $openId : '');

$statusLabel = ['waiting' => ['status-yellow', 'Waiting'], 'approved' => ['status-green', 'Approved'], 'rejected' => ['status-red', 'Not approved'], 'new' => ['status-grey', 'Not sent yet']];

$page = 'admin/approvals.php';
$title = 'Approvals';
$subtitle = 'New shops and riders. Customers only see approved shops, and only approved riders can go online.';
$hasMap = (bool) $mapPoints;
include __DIR__ . '/../includes/admin-top.php';
?>
        <nav class="tabs">
            <?php foreach ($tabs as $key => [$label]): ?>
                <a href="approvals.php?tab=<?= $key ?>" class="<?= $tab === $key ? 'active' : '' ?>"><?= $label ?> <span><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </nav>

        <div class="panel-grid">
            <section class="box table-box">
                <?php if (!$items): ?>
                    <p class="empty"><?= $tab === 'rejected' ? 'Nobody here.' : 'Nothing is waiting. New shops and riders show up here.' ?></p>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr><th>Who</th><th>Type</th><th>Place / vehicle</th><th>Documents</th><th>Sent</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr class="<?= $open && $item['type'] === $type && (int) $item['id'] === $openId ? 'selected' : '' ?>">
                                    <td>
                                        <a href="approvals.php?tab=<?= $tab ?>&amp;type=<?= $item['type'] ?>&amp;id=<?= $item['id'] ?>"><strong><?= htmlspecialchars($item['name']) ?></strong></a>
                                        <?php if ($item['admin_note']): ?><small>Note: <?= htmlspecialchars($item['admin_note']) ?></small><?php endif; ?>
                                    </td>
                                    <td><span class="status status-grey"><?= $item['type'] === 'shop' ? 'Shop' : 'Rider' ?></span></td>
                                    <td><?= htmlspecialchars($item['type'] === 'shop' ? ($item['place'] ?? '—') : (VEHICLES[$item['place']] ?? '—')) ?></td>
                                    <td>
                                        <?php if ($item['type'] === 'shop'): ?>
                                            <?= $item['on_map'] ? 'On the map' : '<span class="too-far">No map pin yet</span>' ?>
                                        <?php else: ?>
                                            <?= $item['photos'] ?> <?= $item['photos'] == 1 ? 'photo' : 'photos' ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('j M Y', strtotime($item['sent_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <aside>
                <?php if (!$open): ?>
                    <section class="box">
                        <h2>Check and approve</h2>
                        <p class="note">Click a shop or a rider in the list to see their details here.</p>
                        <p class="note"><strong>A shop</strong>: check the name, owner and that the pin is on the real shop.<br>
                            <strong>A rider</strong>: check the photo, the bike number and that the document photos are clear and match the name.</p>
                    </section>

                <?php elseif ($type === 'shop'): ?>
                    <section class="box approve-panel">
                        <div class="box-head">
                            <h2><?= htmlspecialchars($open['name']) ?></h2>
                            <span class="status <?= $statusLabel[$open['status']][0] ?>"><?= $statusLabel[$open['status']][1] ?></span>
                        </div>
                        <?php if ($open['name_np']): ?><p class="muted"><?= htmlspecialchars($open['name_np']) ?></p><?php endif; ?>
                        <?php if ($mapPoints): ?>
                            <div class="map map-show small" data-points="<?= htmlspecialchars(json_encode($mapPoints)) ?>"></div>
                        <?php else: ?>
                            <p class="msg error">The shop is not on the map yet. Customers can't see it, even after approval, until the owner puts the pin on the map.</p>
                        <?php endif; ?>
                        <p class="bill-line"><span>Owner</span> <strong><?= htmlspecialchars($open['owner'] ?? 'No owner') ?></strong></p>
                        <?php if ($open['owner']): ?>
                            <p class="bill-line"><span>Owner contact</span> <strong><?= htmlspecialchars(($open['owner_phone'] ?? '—') . ' · ' . $open['owner_email']) ?></strong></p>
                        <?php endif; ?>
                        <p class="bill-line"><span>Address</span> <strong><?= htmlspecialchars($open['address'] ?? '—') ?></strong></p>
                        <p class="bill-line"><span>Shop phone</span> <strong><?= htmlspecialchars($open['phone'] ?? '—') ?></strong></p>
                        <p class="bill-line"><span>Hours</span> <strong><?= shopHours($open) ?></strong></p>
                        <p class="bill-line"><span>Delivers up to</span> <strong><?= (float) $open['delivery_km'] ?> km</strong></p>
                        <p class="bill-line"><span>Products</span> <strong><?= $open['products'] ?></strong></p>
                        <p class="bill-line"><span>Made on</span> <strong><?= date('j M Y', strtotime($open['created_at'])) ?></strong></p>

                        <div class="approve-buttons">
                            <?php if ($open['status'] !== 'approved'): ?>
                                <form method="post" action="approvals.php">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="id" value="<?= $open['shop_id'] ?>">
                                    <input type="hidden" name="back" value="approvals.php?tab=<?= $tab ?>">
                                    <button type="submit" name="action" value="approve_shop" class="btn btn-green">Approve shop</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($open['status'] !== 'rejected'): ?>
                                <form method="post" action="approvals.php" class="reject-form">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="id" value="<?= $open['shop_id'] ?>">
                                    <input type="hidden" name="back" value="approvals.php?tab=<?= $tab ?>">
                                    <input type="text" name="note" maxlength="255" placeholder="Why not? e.g. The pin is not on the shop" required>
                                    <button type="submit" name="action" value="reject_shop" class="btn btn-outline danger">Reject</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </section>

                <?php else: ?>
                    <section class="box approve-panel">
                        <div class="box-head">
                            <div class="approve-who">
                                <?php showAvatar($open['name'], $open['photo'], 'avatar avatar-big'); ?>
                                <h2><?= htmlspecialchars($open['name']) ?></h2>
                            </div>
                            <span class="status <?= $statusLabel[$open['status']][0] ?>"><?= $statusLabel[$open['status']][1] ?></span>
                        </div>
                        <p class="bill-line"><span>Mobile</span> <strong><?= htmlspecialchars($open['phone'] ?? '—') ?></strong></p>
                        <p class="bill-line"><span>Email</span> <strong><?= htmlspecialchars($open['email']) ?></strong></p>
                        <p class="bill-line"><span>Vehicle</span> <strong><?= htmlspecialchars(vehicleText($open)) ?></strong></p>
                        <p class="bill-line"><span>Licence number</span> <strong><?= htmlspecialchars($open['licence_number'] ?? '—') ?></strong></p>
                        <p class="bill-line"><span>Payouts</span> <strong><?= htmlspecialchars(payoutText($open)) ?></strong></p>
                        <div class="doc-grid">
                            <?php foreach (neededDocuments($open['vehicle']) as $column => $label): ?>
                                <a href="<?= BASE_URL ?>rider/document.php?doc=<?= $column ?>&amp;user=<?= $open['user_id'] ?>" target="_blank" rel="noopener" class="doc-box">
                                    <span class="doc-label"><?= $label ?></span>
                                    <?php if ($open[$column]): ?>
                                        <img src="<?= BASE_URL ?>rider/document.php?doc=<?= $column ?>&amp;user=<?= $open['user_id'] ?>" alt="<?= $label ?>">
                                    <?php else: ?>
                                        <span class="doc-empty">Missing</span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <div class="approve-buttons">
                            <?php if ($open['status'] === 'waiting'): ?>
                                <form method="post" action="approvals.php">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="id" value="<?= $open['user_id'] ?>">
                                    <input type="hidden" name="back" value="approvals.php?tab=<?= $tab ?>">
                                    <button type="submit" name="action" value="approve_rider" class="btn btn-green">Approve rider</button>
                                </form>
                            <?php endif; ?>
                            <?php if (in_array($open['status'], ['waiting', 'approved'])): ?>
                                <form method="post" action="approvals.php" class="reject-form">
                                    <?= tokenField() ?>
                                    <input type="hidden" name="id" value="<?= $open['user_id'] ?>">
                                    <input type="hidden" name="back" value="approvals.php?tab=<?= $tab ?>">
                                    <input type="text" name="note" maxlength="255" placeholder="Why not? e.g. The licence photo is blurry" required>
                                    <button type="submit" name="action" value="reject_rider" class="btn btn-outline danger">Reject</button>
                                </form>
                            <?php elseif ($open['status'] === 'rejected'): ?>
                                <p class="note">The rider sees your note and can send their details again. They come back to "All waiting" then.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
