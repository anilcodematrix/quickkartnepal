<?php
// After login everyone comes here, and goes on to the dashboard for their role.
require __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pages = [
    'customer' => BASE_URL . 'customer/index.php',
    'vendor'   => BASE_URL . 'vendor/index.php',
    'rider'    => BASE_URL . 'rider/index.php',
    'admin'    => BASE_URL . 'admin/index.php',
];

header('Location: ' . ($pages[$_SESSION['role']] ?? 'logout.php'));
exit;
