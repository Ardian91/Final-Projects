<?php
$menu = [
    'dashboard'    => ['Dashboard',    '/dashboard/index.php'],
    'books'        => ['Books',        '/books/index.php'],
    'members'      => ['Members',      '/members/index.php'],
    'loans'        => ['Loans',        '/loans/index.php'],
    'loan_history' => ['Loan History', '/loans/history.php'],
    'reservations' => ['Reservations', '/reservations/index.php'],
    'fines'        => ['Fines',        '/fines/index.php'],
];
?>
<nav class="sidebar">
    <ul>
        <?php foreach ($menu as $key => [$label, $path]): ?>
            <li>
                <a href="<?= BASE_URL . $path ?>" class="<?= $activeMenu === $key ? 'active' : '' ?>">
                    <?= e($label) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
