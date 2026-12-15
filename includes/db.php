<?php
// Database connection. Every page includes this file first.

// The web address of the project folder. Links to pages, CSS, JS and photos start with it,
// so they work from every folder (account/, customer/, vendor/ ...).
// If you rename the project folder, change this too.
define('BASE_URL', '/QuickKartNepal/');

// A link to one of our CSS or JS files with the time the file last changed on the end,
// like /QuickKartNepal/css/panel.css?v=1796900000. When the file changes, the link changes too,
// so the browser downloads the new file instead of using an old copy it saved before.
function asset($path)
{
    $file = __DIR__ . '/../' . $path;
    return BASE_URL . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

$conn = mysqli_connect('localhost', 'root', '', 'quickkart_nepal');

if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');

// Use Nepal time in both PHP and MySQL, so "today", weeks and "waiting 5 min" are the same in both.
// (XAMPP's php.ini says Europe/Berlin, which is 4 h 45 min behind Nepal.)
date_default_timezone_set('Asia/Kathmandu');
mysqli_query($conn, "SET time_zone = '+05:45'");

session_start();

// Where to go after logging in: the page that asked for a login (login.php?next=customer/shop.php?id=5).
// Only our own pages are allowed, never logout. Gives back the full address, or '' for the dashboard.
function loginNext()
{
    $next = $_SESSION['login_next'] ?? '';
    unset($_SESSION['login_next']);

    return $next !== '' ? BASE_URL . $next : '';
}
