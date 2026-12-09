<?php
require __DIR__ . '/../includes/db.php';   // starts the session and has BASE_URL
session_destroy();

// Back to the home (landing) page
header('Location: ' . BASE_URL . 'index.php');
exit;
