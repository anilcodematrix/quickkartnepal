<?php
// Admin: every account (customers, vendors, riders, admins). Search, filter, and block or unblock an account.
// A blocked account is logged out at once and can't log in (password or Google).
// Admin accounts can't be blocked here. Blocking a vendor also closes their shop.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

// ---------- Block / unblock ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);
    $back = backTo($_POST['back'] ?? '', 'users.php');

    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, role FROM users WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // Is the rider on a delivery right now?
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM orders WHERE rider_id = ? AND ' . ACTIVE_JOB_SQL);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $onDelivery = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] > 0;

    if (!tokenOk() || !$target) {
        flash('Please try again.', 'error');
    } elseif ($target['role'] === 'admin') {
        flash('Admin accounts can\'t be blocked here.', 'error');
    } elseif ($action === 'block' && $onDelivery) {
        flash($target['name'] . ' is on a delivery now. Block them after it is finished.', 'error');
    } elseif ($action === 'block') {
        $stmt = mysqli_prepare($conn, 'UPDATE users SET blocked_at = NOW() WHERE user_id = ? AND blocked_at IS NULL');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);

        // A blocked rider goes offline; a blocked vendor's shop closes
        $stmt = mysqli_prepare($conn, 'UPDATE riders SET is_online = 0, latitude = NULL, longitude = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $stmt = mysqli_prepare($conn, 'UPDATE shops SET is_open = 0 WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);

        auditLog($conn, $user['user_id'], 'user blocked', $target['name'] . ' (' . $target['role'] . ', #' . $userId . ')');
        flash($target['name'] . ' is blocked and can\'t log in.' . ($target['role'] === 'vendor' ? ' Their shop is closed.' : ''));
    } elseif ($action === 'verify') {
        // For someone whose "Verify your email" email never arrived
        $stmt = mysqli_prepare($conn, 'UPDATE users SET email_verified_at = NOW(), verify_code_hash = NULL WHERE user_id = ? AND email_verified_at IS NULL');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'email verified by admin', $target['name'] . ' (' . $target['role'] . ', #' . $userId . ')');
        flash($target['name'] . '\'s email is marked as verified. They can log in now.');
    } elseif ($action === 'unblock') {
        $stmt = mysqli_prepare($conn, 'UPDATE users SET blocked_at = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'user unblocked', $target['name'] . ' (' . $target['role'] . ', #' . $userId . ')');
        flash($target['name'] . ' can log in again.' . ($target['role'] === 'vendor' ? ' They can open their shop again on My shop.' : ''));
    }

    header('Location: ' . $back);
    exit;
}

// ---------- The list ----------
$roles = ['customer', 'vendor', 'rider', 'admin'];
$search = trim($_GET['q'] ?? '');
$role = in_array($_GET['role'] ?? '', $roles) ? $_GET['role'] : '';
$show = in_array($_GET['show'] ?? '', ['blocked', 'unverified']) ? $_GET['show'] : '';
$blockedOnly = $show === 'blocked';
$like = '%' . $search . '%';
$roleFilter = $role === '' ? '%' : $role;

$stmt = mysqli_prepare($conn, 'SELECT u.user_id, u.name, u.email, u.phone, u.photo, u.role, u.google_id, u.blocked_at, u.email_verified_at, u.created_at,
                                      (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.user_id) AS orders,
                                      (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.user_id = u.user_id AND o.status = \'delivered\') AS spent,
                                      (SELECT COUNT(*) FROM orders o WHERE o.rider_id = u.user_id AND o.status = \'delivered\') AS deliveries,
                                      (SELECT s.name FROM shops s WHERE s.user_id = u.user_id) AS shop
                               FROM users u
                               WHERE (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?) AND u.role LIKE ?'
                                   . ($show === 'blocked' ? ' AND u.blocked_at IS NOT NULL' : '') . ($show === 'unverified' ? ' AND u.email_verified_at IS NULL' : '') . '
                               ORDER BY u.user_id DESC LIMIT 200');
mysqli_stmt_bind_param($stmt, 'ssss', $like, $like, $like, $roleFilter);
mysqli_stmt_execute($stmt);
$users = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$totals = mysqli_fetch_all(mysqli_query($conn, 'SELECT role, COUNT(*) AS people, SUM(blocked_at IS NOT NULL) AS blocked FROM users GROUP BY role'), MYSQLI_ASSOC);
$byRole = array_column($totals, null, 'role');
$here = 'users.php?' . http_build_query(['q' => $search, 'role' => $role, 'show' => $show]);

$page = 'admin/users.php';
$title = 'Users';
$subtitle = 'Customers, vendors, riders and admins. Block an account that breaks the rules.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <div class="stat-grid">
            <?php foreach (['customer' => 'Customers', 'vendor' => 'Vendors', 'rider' => 'Riders', 'admin' => 'Admins'] as $key => $label): ?>
                <a href="users.php?role=<?= $key ?>" class="stat stat-link">
                    <span><?= $label ?></span>
                    <strong><?= (int) ($byRole[$key]['people'] ?? 0) ?></strong>
                    <small><?= (int) ($byRole[$key]['blocked'] ?? 0) ?> blocked</small>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" action="users.php" class="filter-bar">
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, email or phone">
            <select name="role" aria-label="Role">
                <option value="">All roles</option>
                <?php foreach ($roles as $name): ?>
                    <option value="<?= $name ?>" <?= $role === $name ? 'selected' : '' ?>><?= ucfirst($name) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="show" aria-label="Status">
                <option value="">Everyone</option>
                <option value="blocked" <?= $show === 'blocked' ? 'selected' : '' ?>>Blocked only</option>
                <option value="unverified" <?= $show === 'unverified' ? 'selected' : '' ?>>Email not verified</option>
            </select>
            <button type="submit" class="btn btn-green">Search</button>
        </form>

        <section class="box table-box">
            <?php if (!$users): ?>
                <p class="empty">No users found.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Activity</th><th>Joined</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $row): ?>
                            <tr class="<?= $row['blocked_at'] ? 'row-blocked' : '' ?>">
                                <td>
                                    <div class="who-cell">
                                        <?php showAvatar($row['name'], $row['photo']); ?>
                                        <strong><?= htmlspecialchars($row['name']) ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <?= htmlspecialchars($row['email']) ?><?= $row['google_id'] ? ' <small>Google</small>' : '' ?>
                                    <?php if ($row['email_verified_at'] === null): ?>
                                        <form method="post" action="users.php" class="verify-form">
                                            <?= tokenField() ?>
                                            <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                                            <input type="hidden" name="back" value="<?= htmlspecialchars($here) ?>">
                                            <span class="status status-yellow">Not verified</span>
                                            <button type="submit" name="action" value="verify" class="link-btn">Mark email verified</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($row['phone'] ?? '') ?></td>
                                <td><span class="status status-grey"><?= ucfirst($row['role']) ?></span></td>
                                <td>
                                    <?php if ($row['role'] === 'customer'): ?>
                                        <?= $row['orders'] ?> <?= $row['orders'] == 1 ? 'order' : 'orders' ?><small>Spent <?= money($row['spent']) ?></small>
                                    <?php elseif ($row['role'] === 'vendor'): ?>
                                        <?= $row['shop'] ? htmlspecialchars($row['shop']) : '<span class="muted">No shop yet</span>' ?>
                                    <?php elseif ($row['role'] === 'rider'): ?>
                                        <?= $row['deliveries'] ?> <?= $row['deliveries'] == 1 ? 'delivery' : 'deliveries' ?>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('j M Y', strtotime($row['created_at'])) ?></td>
                                <td>
                                    <?php if ($row['role'] !== 'admin'): ?>
                                        <form method="post" action="users.php">
                                            <?= tokenField() ?>
                                            <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">
                                            <input type="hidden" name="back" value="<?= htmlspecialchars($here) ?>">
                                            <?php if ($row['blocked_at']): ?>
                                                <span class="status status-red">Blocked <?= date('j M', strtotime($row['blocked_at'])) ?></span>
                                                <button type="submit" name="action" value="unblock" class="link-btn">Unblock</button>
                                            <?php else: ?>
                                                <button type="submit" name="action" value="block" class="link-btn danger-link"
                                                        onclick="return confirm('Block <?= htmlspecialchars(addslashes($row['name'])) ?>? They will be logged out and can\'t log in.')">Block</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
