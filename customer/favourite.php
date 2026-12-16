<?php
// The heart on a shop: saves the shop to the customer's favourites, or takes it off.
// The form sends shop_id and back (the page to go back to).
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'customer');
$back = backTo($_POST['back'] ?? '', 'shops.php');
$shopId = (int) ($_POST['shop_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !tokenOk()) {
    flash('Please try again.', 'error');
    header('Location: ' . $back);
    exit;
}

// Already saved: take it off
$stmt = mysqli_prepare($conn, 'DELETE FROM favourite_shops WHERE user_id = ? AND shop_id = ?');
mysqli_stmt_bind_param($stmt, 'ii', $user['user_id'], $shopId);
mysqli_stmt_execute($stmt);

if (mysqli_stmt_affected_rows($stmt) === 1) {
    flash('Taken off your favourite shops.');
} else {
    // Not saved yet: save it, if customers can see the shop
    $stmt = mysqli_prepare($conn, 'INSERT INTO favourite_shops (user_id, shop_id) SELECT ?, s.shop_id FROM shops s WHERE s.shop_id = ? AND ' . SHOP_LIVE_SQL);
    mysqli_stmt_bind_param($stmt, 'ii', $user['user_id'], $shopId);
    mysqli_stmt_execute($stmt);

    if (mysqli_stmt_affected_rows($stmt) === 1) {
        flash('Saved to your favourite shops.');
    } else {
        flash('That shop was not found.', 'error');
    }
}

header('Location: ' . $back);
exit;
