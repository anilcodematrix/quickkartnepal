<?php
// The start of every admin page: <head>, the green menu, and the page title.
// Needs $conn, $user, $page (like 'admin/orders.php'), $title and $subtitle.
// Optional: $refresh (load the page again every this many seconds).
$menu = adminMenu($conn);
$roleLabel = 'Admin console';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (!empty($refresh)): ?>
        <meta http-equiv="refresh" content="<?= (int) $refresh ?>">
    <?php endif; ?>
    <title><?= htmlspecialchars($title) ?> - Admin - QuickKart Nepal</title>
    <link rel="stylesheet" href="<?= asset('css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/customer.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/panel.css') ?>">
</head>
<body class="panel-page">
<div class="panel-layout">

    <?php include __DIR__ . '/sidebar.php'; ?>

    <main class="panel-main">
        <header class="panel-top">
            <div>
                <h1><?= htmlspecialchars($title) ?></h1>
                <p><?= htmlspecialchars($subtitle) ?></p>
            </div>
        </header>

        <?= showFlash() ?>
