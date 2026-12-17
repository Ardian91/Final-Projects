<?php
/**
 * Opens a member page. Set before including:
 *   $pageTitle  = 'My loans';
 *   $activeMenu = 'home';   // home | loans | reservations | fines
 * Close the page with includes/member_footer.php.
 */
require_once __DIR__ . '/../config/config.php';
$pageTitle  = $pageTitle  ?? 'My account';
$activeMenu = $activeMenu ?? '';
$memberMenu = [
    'home'         => ['Home',            '/account/index.php'],
    'loans'        => ['My loans',        '/account/loans.php'],
    'reservations' => ['My reservations', '/account/reservations.php'],
    'fines'        => ['My fines',        '/account/fines.php'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - Library Management</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>
        .navbar { flex-wrap: wrap; height: auto; min-height: 56px; padding-top: 6px; padding-bottom: 6px; }
        .navbar-left { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        .member-nav { display: flex; gap: 4px; flex-wrap: wrap; }
        .member-nav a { padding: 6px 12px; border-radius: 6px; opacity: .85; font-size: 14px; }
        .member-nav a.active { background: rgba(255,255,255,.18); opacity: 1; font-weight: 600; }
        .action-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
    </style>
</head>
<body>
<header class="navbar">
    <div class="navbar-left">
        <a class="brand" href="<?= BASE_URL ?>/account/index.php">📚 Library Management</a>
        <nav class="member-nav">
            <?php foreach ($memberMenu as $key => [$label, $path]): ?>
                <a href="<?= BASE_URL . $path ?>" class="<?= $activeMenu === $key ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="navbar-user">
        <span><?= e($_SESSION['username'] ?? '') ?></span>
        <a href="<?= BASE_URL ?>/auth/logout.php">Logout</a>
    </div>
</header>
<main class="content" style="max-width:1000px; margin:0 auto;">
