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

        /* Pick-a-book grid (account/reservations.php) */
        .pick-search { width: 100%; max-width: 420px; padding: 9px 12px; border: 1px solid var(--border); border-radius: 6px; font-size: 14px; font-family: inherit; background: #fff; margin: 4px 0 14px; display: block; }
        .pick-search:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(47,93,158,.12); }
        .panel .pick-form { max-width: none; }
        .pick-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 14px; margin: 0 0 16px; }
        .panel .pick-card { position: relative; display: block; margin: 0; font-weight: 400; cursor: pointer; }
        .pick-radio { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .pick-body { display: flex; flex-direction: column; align-items: center; gap: 8px; text-align: center; padding: 12px 8px; height: 100%; border: 2px solid var(--border); border-radius: 8px; background: #fff; }
        .pick-card:hover .pick-body { border-color: #b8c4d4; }
        .pick-radio:checked + .pick-body { border-color: var(--primary); background: #f0f5fc; box-shadow: 0 0 0 3px rgba(47,93,158,.15); }
        .pick-radio:focus-visible + .pick-body { outline: 2px solid var(--primary); outline-offset: 2px; }
        .pick-title { font-weight: 600; font-size: 14px; line-height: 1.3; }
        .pick-author { color: var(--muted); font-size: 12px; }
        .pick-card .book-cover { margin: 0 auto; }
        .pick-actions { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
        .pick-actions .btn[disabled] { opacity: .45; cursor: not-allowed; }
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
