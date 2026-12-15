<?php
// Admin: customers' reviews of riders and shops.
// A review is flagged when it has 1 or 2 stars, or a rude word (see FLAG_WORDS in includes/admin.php).
// The admin can Keep it (it stops being flagged), Hide it (it no longer counts in ratings), or email the customer.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/admin.php';

$user = requireRole($conn, 'admin');

// ---------- Keep / hide / show again ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $back = backTo($_POST['back'] ?? '', 'reviews.php');
    $sql = [
        'keep' => 'UPDATE reviews SET checked_at = NOW() WHERE review_id = ?',
        'hide' => 'UPDATE reviews SET checked_at = NOW(), hidden_at = NOW() WHERE review_id = ?',
        'show' => 'UPDATE reviews SET hidden_at = NULL WHERE review_id = ?',
    ];
    $messages = ['keep' => 'The review stays and is no longer flagged.', 'hide' => 'The review is hidden. It no longer counts in ratings.', 'show' => 'The review is shown again.'];

    if (!tokenOk() || !isset($sql[$action])) {
        flash('Please try again.', 'error');
    } else {
        $stmt = mysqli_prepare($conn, $sql[$action]);
        mysqli_stmt_bind_param($stmt, 'i', $reviewId);
        mysqli_stmt_execute($stmt);
        auditLog($conn, $user['user_id'], 'review ' . ($action === 'keep' ? 'kept' : ($action === 'hide' ? 'hidden' : 'shown')), 'Review #' . $reviewId);
        flash($messages[$action]);
    }

    header('Location: ' . $back);
    exit;
}

// ---------- Numbers ----------
$stats = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS reviews, AVG(rider_stars) AS rider, AVG(shop_stars) AS shop,
                                                        SUM((rider_stars + shop_stars) / 2 >= 4) AS good,
                                                        SUM((rider_stars + shop_stars) / 2 > 2 AND (rider_stars + shop_stars) / 2 < 4) AS okay,
                                                        SUM((rider_stars + shop_stars) / 2 <= 2) AS bad
                                                 FROM reviews WHERE hidden_at IS NULL"));
$flaggedCount = (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM reviews rv WHERE rv.hidden_at IS NULL AND ' . flaggedReviewSql()))[0];
$hiddenCount = (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM reviews WHERE hidden_at IS NOT NULL'))[0];

$tabs = [
    'flagged' => ['Flagged', 'rv.hidden_at IS NULL AND ' . flaggedReviewSql(), $flaggedCount],
    'all'     => ['All', 'rv.hidden_at IS NULL', (int) $stats['reviews']],
    'hidden'  => ['Hidden', 'rv.hidden_at IS NOT NULL', $hiddenCount],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'flagged';

$reviews = mysqli_fetch_all(mysqli_query($conn, "SELECT rv.*, o.user_id AS customer_id, c.name AS customer, c.email AS customer_email, r.name AS rider,
                                                        (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM order_shops os JOIN shops s ON s.shop_id = os.shop_id
                                                         WHERE os.order_id = rv.order_id AND os.status != 'rejected') AS shops
                                                 FROM reviews rv
                                                 JOIN orders o ON o.order_id = rv.order_id
                                                 JOIN users c ON c.user_id = o.user_id
                                                 LEFT JOIN users r ON r.user_id = o.rider_id
                                                 WHERE {$tabs[$tab][1]}
                                                 ORDER BY rv.review_id DESC LIMIT 100"), MYSQLI_ASSOC);

function starsText($stars)
{
    return str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
}

$page = 'admin/reviews.php';
$title = 'Reviews';
$subtitle = 'What customers say about riders and shops. Hidden reviews don\'t count in ratings.';
include __DIR__ . '/../includes/admin-top.php';
?>
        <div class="stat-grid five">
            <div class="stat">
                <span>Reviews</span>
                <strong><?= (int) $stats['reviews'] ?></strong>
                <small><?= $hiddenCount ?> hidden</small>
            </div>
            <div class="stat">
                <span>Riders</span>
                <strong><?= $stats['rider'] === null ? '—' : '★ ' . number_format($stats['rider'], 1) ?></strong>
                <small>Average stars</small>
            </div>
            <div class="stat">
                <span>Shops</span>
                <strong><?= $stats['shop'] === null ? '—' : '★ ' . number_format($stats['shop'], 1) ?></strong>
                <small>Average stars</small>
            </div>
            <div class="stat">
                <span>Good · okay · bad</span>
                <strong><?= (int) $stats['good'] ?> · <?= (int) $stats['okay'] ?> · <?= (int) $stats['bad'] ?></strong>
                <small>4–5 stars · 3 · 1–2</small>
            </div>
            <div class="stat">
                <span>Flagged</span>
                <strong><?= $flaggedCount ?></strong>
                <small>Waiting for you to look</small>
            </div>
        </div>

        <nav class="tabs">
            <?php foreach ($tabs as $key => [$label, $where, $count]): ?>
                <a href="reviews.php?tab=<?= $key ?>" class="<?= $tab === $key ? 'active' : '' ?>"><?= $label ?> <span><?= $count ?></span></a>
            <?php endforeach; ?>
        </nav>

        <div class="panel-grid">
            <div>
                <?php if (!$reviews): ?>
                    <section class="box"><p class="empty"><?= $tab === 'flagged' ? 'No flagged reviews. Everything looks fine.' : 'No reviews here.' ?></p></section>
                <?php endif; ?>

                <?php foreach ($reviews as $review): ?>
                    <?php $reasons = $review['checked_at'] ? [] : flagReasons($review); ?>
                    <section class="box review-card <?= $reasons ? 'flagged' : '' ?>">
                        <div class="box-head">
                            <div>
                                <strong><?= htmlspecialchars($review['customer']) ?></strong>
                                <span class="muted">· <a href="<?= BASE_URL ?>customer/order.php?id=<?= $review['order_id'] ?>">Order #<?= $review['order_id'] ?></a> · <?= date('j M Y', strtotime($review['created_at'])) ?></span>
                            </div>
                            <?php if ($review['hidden_at']): ?>
                                <span class="status status-grey">Hidden</span>
                            <?php elseif ($reasons): ?>
                                <span class="status status-red">Flagged</span>
                            <?php endif; ?>
                        </div>
                        <p class="bill-line"><span>Rider · <?= htmlspecialchars($review['rider'] ?? '—') ?></span> <span class="stars-text"><?= starsText($review['rider_stars']) ?></span></p>
                        <p class="bill-line"><span>Shop · <?= htmlspecialchars($review['shops'] ?? '—') ?></span> <span class="stars-text"><?= starsText($review['shop_stars']) ?></span></p>
                        <?php if ($review['tags']): ?>
                            <div class="review-tags">
                                <?php foreach (explode(',', $review['tags']) as $tagName): ?>
                                    <span class="tag-chip on"><?= htmlspecialchars($tagName) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($review['comment']): ?>
                            <p class="review-comment">"<?= htmlspecialchars($review['comment']) ?>"</p>
                        <?php endif; ?>
                        <?php if ($reasons): ?>
                            <p class="flag-reasons">Flagged because: <?= htmlspecialchars(implode(', ', $reasons)) ?></p>
                        <?php endif; ?>

                        <form method="post" action="reviews.php" class="review-actions">
                            <?= tokenField() ?>
                            <input type="hidden" name="review_id" value="<?= $review['review_id'] ?>">
                            <input type="hidden" name="back" value="reviews.php?tab=<?= $tab ?>">
                            <?php if ($review['hidden_at']): ?>
                                <button type="submit" name="action" value="show" class="btn btn-outline">Show again</button>
                            <?php else: ?>
                                <?php if ($reasons): ?>
                                    <button type="submit" name="action" value="keep" class="btn btn-outline">Keep visible</button>
                                <?php endif; ?>
                                <button type="submit" name="action" value="hide" class="btn btn-outline danger">Hide</button>
                            <?php endif; ?>
                            <a href="mailto:<?= htmlspecialchars($review['customer_email']) ?>?subject=<?= rawurlencode('Your QuickKart review of order #' . $review['order_id']) ?>" class="btn btn-outline">Email the customer</a>
                        </form>
                    </section>
                <?php endforeach; ?>
            </div>

            <aside>
                <section class="box">
                    <h2>How flagging works</h2>
                    <p class="note">A review is flagged for you to look at when:</p>
                    <ul class="plain-list">
                        <li>it gives 1 or 2 stars to the rider or the shop, or</li>
                        <li>the comment has a rude or "cheat" word, like <?= htmlspecialchars(implode(', ', array_slice(FLAG_WORDS, 0, 6))) ?>.</li>
                    </ul>
                    <p class="note"><strong>Keep visible</strong> if it is fair (a bad review can be true). <strong>Hide</strong> it if it is rude, fake or about something else;
                        a hidden review no longer counts in the rider's or shop's rating. You can show it again later.</p>
                </section>
            </aside>
        </div>
<?php include __DIR__ . '/../includes/admin-bottom.php'; ?>
