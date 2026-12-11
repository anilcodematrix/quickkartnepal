<?php
// Shows one of a rider's document photos (citizenship card, licence, blue book).
// The photos are in uploads/riders/, which the browser can't open, so they are sent from here:
// a rider sees only their own, the admin sees every rider's.
//   rider/document.php?doc=licence_photo            (the rider's own)
//   rider/document.php?doc=licence_photo&user=12    (the admin, for rider 12)
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/riders.php';

$user = requireRole($conn, ['rider', 'admin']);
$doc = $_GET['doc'] ?? '';
$riderId = $user['role'] === 'admin' ? (int) ($_GET['user'] ?? 0) : $user['user_id'];

if (!isset(RIDER_DOCUMENTS[$doc])) {
    http_response_code(404);
    exit('Not found');
}

$stmt = mysqli_prepare($conn, "SELECT $doc FROM riders WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $riderId);
mysqli_stmt_execute($stmt);
$path = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0] ?? null;

$file = $path ? dirname(__DIR__) . '/' . $path : '';
if (!$path || strpos($path, 'uploads/riders/') !== 0 || strpos($path, '..') !== false || !is_file($file)) {
    http_response_code(404);
    exit('Not found');
}

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
