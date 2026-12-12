<header class="navbar">
    <a class="brand" href="<?= BASE_URL ?>/dashboard/index.php">📚 Library Management</a>
    <div class="navbar-user">
        <?php if (!empty($_SESSION['username'])): ?>
            <span><?= e($_SESSION['username']) ?> (<?= e($_SESSION['role'] ?? '') ?>)</span>
            <a href="<?= BASE_URL ?>/auth/logout.php">Logout</a>
        <?php endif; ?>
    </div>
</header>
