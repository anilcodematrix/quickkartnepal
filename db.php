<?php
// Database connection. Every page includes this file first.

$conn = mysqli_connect('localhost', 'root', '', 'quickkart_nepal');

if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');

session_start();
