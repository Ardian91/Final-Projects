<?php
/**
 * Opens the page. Set these BEFORE including it:
 *   $pageTitle  = 'Dashboard';
 *   $activeMenu = 'dashboard';   // dashboard | books | members | loans | reservations | fines
 * Close the page with includes/footer.php.
 */
require_once __DIR__ . '/../config/config.php';
$pageTitle  = $pageTitle  ?? 'Library Management';
$activeMenu = $activeMenu ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - Library Management</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>
<div class="layout">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main class="content">
