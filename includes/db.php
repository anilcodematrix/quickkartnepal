<?php
// Database connection. Every page includes this file first.

// The web address of the project folder. Links to pages, CSS, JS and photos start with it,
// so they work from every folder (account/, customer/, vendor/ ...).
// If you rename the project folder, change this too.
define('BASE_URL', '/QuickKartNepal/');

$conn = mysqli_connect('localhost', 'root', '', 'quickkart_nepal');

if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');

session_start();
