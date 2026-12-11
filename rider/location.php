<?php
// The rider's phone sends its location here every 15 seconds while it shares it (js/rider-location.js).
// Only the last spot is kept, on the order, and it is wiped when the order is delivered or cancelled.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';

$user = requireRole($conn, 'rider');

$orderId = (int) ($_POST['order_id'] ?? 0);
$lat = $_POST['latitude'] ?? '';
$lng = $_POST['longitude'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !tokenOk() || !validSpot($lat, $lng)) {
    http_response_code(400);
    exit('Bad request');
}

$lat = round($lat, 6);
$lng = round($lng, 6);

// Only for an order this rider has now
$stmt = mysqli_prepare($conn, "UPDATE orders SET rider_latitude = ?, rider_longitude = ?, rider_seen_at = NOW()
                               WHERE order_id = ? AND rider_id = ? AND status IN ('placed', 'preparing', 'ready', 'picked_up')");
mysqli_stmt_bind_param($stmt, 'ddii', $lat, $lng, $orderId, $user['user_id']);
mysqli_stmt_execute($stmt);

// While online, the next job is offered from where the rider is now
if (mysqli_stmt_affected_rows($stmt) === 1) {
    $stmt = mysqli_prepare($conn, 'UPDATE riders SET latitude = ?, longitude = ?, active_at = NOW() WHERE user_id = ? AND is_online = 1');
    mysqli_stmt_bind_param($stmt, 'ddi', $lat, $lng, $user['user_id']);
    mysqli_stmt_execute($stmt);
}

echo 'ok';
