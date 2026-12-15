<?php
// Admin: what admins did, newest first (approvals, payouts, blocking, coupons, settings ...).
// The list is written by auditLog() in includes/helpers.php. It can't be changed from here.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

$actions = array_column(mysqli_fetch_all(mysqli_query($conn, 'SELECT DISTINCT action FROM audit_logs ORDER BY action'), MYSQLI_ASSOC), 'action');
$action = in_array($_GET['action'] ?? '', $actions) ? $_GET['action'] : '';
$pageNumber = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($pageNumber - 1) * $perPage;
$actionFilter = $action === '' ? '%' : $action;

$stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM audit_logs WHERE action LIKE ?');
mysqli_stmt_bind_param($stmt, 's', $actionFilter);
mysqli_stmt_execute($stmt);
$total = (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
$pages = max(1, (int) ceil($total / $perPage));

$stmt = mysqli_prepare($conn, 'SELECT a.*, u.name AS admin FROM audit_logs a LEFT JOIN users u ON u.user_id = a.user_id
                               WHERE a.action LIKE ? ORDER BY a.audit_log_id DESC LIMIT ? OFFSET ?');
mysqli_stmt_bind_param($stmt, 'sii', $actionFilter, $perPage, $offset);
mysqli_stmt_execute($stmt);
$logs = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$page = 'admin/audit.php';
$title = 'Audit log';
$subtitle = 'Everything admins did, newest first. Nobody can change it here.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <form method="get" action="audit.php" class="filter-bar">
            <select name="action" aria-label="What was done" onchange="this.form.submit()">
                <option value="">Everything</option>
                <?php foreach ($actions as $name): ?>
                    <option value="<?= htmlspecialchars($name) ?>" <?= $action === $name ? 'selected' : '' ?>><?= htmlspecialchars(ucfirst($name)) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-green">Show</button></noscript>
            <span class="muted"><?= $total ?> <?= $total == 1 ? 'entry' : 'entries' ?></span>
        </form>

        <section class="box table-box">
            <?php if (!$logs): ?>
                <p class="empty">Nothing yet. Approvals, payouts, blocking, coupons and settings changes show up here.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr><th>When</th><th>Admin</th><th>What</th><th>Details</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= date('j M Y, g:i a', strtotime($log['created_at'])) ?></td>
                                <td><?= $log['admin'] ? htmlspecialchars($log['admin']) : '<span class="muted">Deleted account</span>' ?></td>
                                <td><span class="status status-grey"><?= htmlspecialchars(ucfirst($log['action'])) ?></span></td>
                                <td><?= htmlspecialchars($log['details']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <?php if ($pages > 1): ?>
            <nav class="pager">
                <?php if ($pageNumber > 1): ?>
                    <a href="audit.php?action=<?= urlencode($action) ?>&amp;page=<?= $pageNumber - 1 ?>" class="btn btn-outline">← Newer</a>
                <?php endif; ?>
                <span>Page <?= $pageNumber ?> of <?= $pages ?></span>
                <?php if ($pageNumber < $pages): ?>
                    <a href="audit.php?action=<?= urlencode($action) ?>&amp;page=<?= $pageNumber + 1 ?>" class="btn btn-outline">Older →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
