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

// Use Nepal time in both PHP and MySQL, so "today", weeks and "waiting 5 min" are the same in both.
// (XAMPP's php.ini says Europe/Berlin, which is 4 h 45 min behind Nepal.)
date_default_timezone_set('Asia/Kathmandu');
mysqli_query($conn, "SET time_zone = '+05:45'");

session_start();
