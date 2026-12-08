<?php
session_start();
session_destroy();

// Back to the home (landing) page
header('Location: index.php');
exit;
