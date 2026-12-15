<?php
// Shared by the admin pages (admin/*.php): the menu, and the lists more than one page needs.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/riders.php';
require_once __DIR__ . '/avatar.php';

// Words that flag a review for the admin to look at (rude, or saying it was a cheat). Roman Nepali too.
const FLAG_WORDS = ['stupid', 'idiot', 'useless', 'worst', 'fraud', 'scam', 'cheat', 'fake', 'rotten', 'rude', 'chor', 'thag', 'bekar', 'pagal'];

// A review is flagged when it has 1 or 2 stars, or one of the words above, and the admin has not looked at it yet.
// The same rule in SQL is flaggedReviewSql() (for a review called rv).
function flaggedReviewSql()
{
    return "(rv.checked_at IS NULL AND (rv.rider_stars <= 2 OR rv.shop_stars <= 2 OR LOWER(rv.comment) REGEXP '" . implode('|', FLAG_WORDS) . "'))";
}

// Why a review is flagged: a list like ['2 stars for the rider', 'The word "fake"']
function flagReasons($review)
{
    $reasons = [];
    if ($review['rider_stars'] <= 2) {
        $reasons[] = $review['rider_stars'] . ' star' . ($review['rider_stars'] == 1 ? '' : 's') . ' for the rider';
    }
    if ($review['shop_stars'] <= 2) {
        $reasons[] = $review['shop_stars'] . ' star' . ($review['shop_stars'] == 1 ? '' : 's') . ' for the shop';
    }
    foreach (FLAG_WORDS as $word) {
        if ($review['comment'] && stripos($review['comment'], $word) !== false) {
            $reasons[] = 'The word "' . $word . '"';
        }
    }

    return $reasons;
}

// Shops' finished weeks that QuickKart has not paid yet, one row per shop and week, oldest first
function unpaidShopWeeks($conn)
{
    $week = weekStartSql('o.delivered_at');
    $thisWeek = weekStart('today');
    $stmt = mysqli_prepare($conn, "SELECT os.shop_id, s.name AS shop, u.name AS owner, $week AS week_start, COUNT(*) AS orders,
                                          SUM(os.subtotal) AS gross, SUM(os.commission) AS commission, SUM(os.subtotal - os.commission) AS net
                                   FROM order_shops os
                                   JOIN orders o ON o.order_id = os.order_id
                                   JOIN shops s ON s.shop_id = os.shop_id
                                   LEFT JOIN users u ON u.user_id = s.user_id
                                   LEFT JOIN payouts p ON p.shop_id = os.shop_id AND p.week_start = $week
                                   WHERE os.status = 'ready' AND o.status = 'delivered' AND p.payout_id IS NULL AND $week < ?
                                   GROUP BY os.shop_id, s.name, u.name, $week
                                   ORDER BY week_start, s.name");
    mysqli_stmt_bind_param($stmt, 's', $thisWeek);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// Riders' finished weeks that are not settled yet, one row per rider and week, oldest first.
// With $riderId and $weekStart: only that week (to settle it).
function unsettledRiderWeeks($conn, $riderId = null, $weekStart = null)
{
    $week = weekStartSql('o.delivered_at');
    $thisWeek = weekStart('today');
    $sql = "SELECT o.rider_id AS user_id, u.name, $week AS week_start, COUNT(*) AS deliveries,
                   SUM(o.rider_earning) AS earnings, SUM(o.total) AS cash,
                   MAX(rd.payout_method) AS payout_method, MAX(rd.payout_account) AS payout_account, MAX(rd.payout_name) AS payout_name
            FROM orders o
            JOIN users u ON u.user_id = o.rider_id
            LEFT JOIN riders rd ON rd.user_id = o.rider_id
            LEFT JOIN rider_payouts rp ON rp.user_id = o.rider_id AND rp.week_start = $week
            WHERE o.status = 'delivered' AND rp.rider_payout_id IS NULL AND $week < ?"
         . ($riderId === null ? '' : " AND o.rider_id = ? AND $week = ?")
         . " GROUP BY o.rider_id, u.name, $week ORDER BY week_start, u.name";
    $stmt = mysqli_prepare($conn, $sql);
    if ($riderId === null) {
        mysqli_stmt_bind_param($stmt, 's', $thisWeek);
    } else {
        mysqli_stmt_bind_param($stmt, 'sis', $thisWeek, $riderId, $weekStart);
    }
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// The green menu on the left, with red numbers for what needs the admin
function adminMenu($conn)
{
    $count = function ($sql) use ($conn) {
        return (int) mysqli_fetch_row(mysqli_query($conn, $sql))[0];
    };

    $noRider = $count("SELECT COUNT(*) FROM orders WHERE rider_id IS NULL AND status IN ('preparing', 'ready')");
    $approvals = $count("SELECT (SELECT COUNT(*) FROM shops WHERE status = 'waiting') + (SELECT COUNT(*) FROM riders WHERE status = 'waiting')");
    $noOwner = $count('SELECT COUNT(*) FROM shops WHERE user_id IS NULL');
    $flagged = $count('SELECT COUNT(*) FROM reviews rv WHERE rv.hidden_at IS NULL AND ' . flaggedReviewSql());

    return [
        ['admin/index.php', 'Overview', 0],
        ['admin/orders.php', 'Live orders', $noRider],
        ['admin/approvals.php', 'Approvals', $approvals],
        ['admin/riders.php', 'Riders', count(unsettledRiderWeeks($conn))],
        ['admin/shops.php', 'Shops', $noOwner],
        ['admin/users.php', 'Users', 0],
        ['admin/reviews.php', 'Reviews', $flagged],
        [null, 'Platform', 0],
        ['admin/coupons.php', 'Coupons', 0],
        ['admin/payouts.php', 'Payouts', count(unpaidShopWeeks($conn))],
        ['admin/reports.php', 'Reports', 0],
        ['admin/audit.php', 'Audit log', 0],
        ['admin/settings.php', 'Settings', 0],
    ];
}
