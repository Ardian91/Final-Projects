<?php
require_once __DIR__ . '/roles.php';

// [label, path, who may see it]  ('staff' = admin + librarian, 'admin' = admins only)
// Hiding a link does not protect the page: every page still has its own require_role().
$menu = [
    'dashboard'    => ['Dashboard',    '/dashboard/index.php',    'staff'],
    'books'        => ['Books',        '/books/index.php',        'staff'],
    'members'      => ['Members',      '/members/index.php',      'admin'],
    'loans'        => ['Loans',        '/loans/index.php',        'staff'],
    'loan-history' => ['Loan History',  '/loans/history.php',     'staff'],
    'reservations' => ['Reservations', '/reservations/index.php', 'staff'],
    'fines'        => ['Fines',        '/fines/index.php',        'staff'],
    'staff'        => ['Staff',        '/staff/index.php',        'admin'],
];
?>
<nav class="sidebar">
    <ul>
        <?php foreach ($menu as $key => [$label, $path, $who]): ?>
            <?php if ($who === 'admin' && !user_is_admin()) { continue; } ?>
            <li>
                <a href="<?= BASE_URL . $path ?>" class="<?= $activeMenu === $key ? 'active' : '' ?>">
                    <?= e($label) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>
