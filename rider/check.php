<?php
// The rider's Jobs page asks this every 10 seconds (js/rider-jobs.js).
// It marks the rider as active, hands out job offers, and answers with a short text about the rider's
// state (see riderState). When the text is different from the page's, the page loads again.
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, 'rider');

$stmt = mysqli_prepare($conn, 'UPDATE riders SET active_at = NOW() WHERE user_id = ?');
mysqli_stmt_bind_param($stmt, 'i', $user['user_id']);
mysqli_stmt_execute($stmt);

sendOffers($conn);

header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo riderState($conn, $user['user_id']);
