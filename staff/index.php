<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/flash.php';

require_role(['admin']);

$search = trim($_GET['search'] ?? '');

// Only staff accounts: members' logins are managed with the members module.
$sql    = "SELECT id, username, role, is_active, created_at FROM users WHERE role IN ('admin', 'librarian')";
$params = [];
if ($search !== '') {
    $sql     .= " AND username LIKE ?";
    $params[] = '%' . $search . '%';
}
$sql .= " ORDER BY FIELD(role, 'admin', 'librarian'), username";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$staff = $stmt->fetchAll();

$myId = (int) ($_SESSION['user_id'] ?? 0);

$pageTitle  = 'Staff';
$activeMenu = 'staff';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Staff accounts</h1>
    <a class="btn" href="<?= BASE_URL ?>/staff/create.php">+ Add staff</a>
</div>

<?php flash_render(); ?>

<section class="panel">
    <p class="muted">
        Admins can do everything. Librarians can do everything except manage members, waive fines, and manage staff.
        Changes to a role or status apply the next time that person logs in.
    </p>

    <form method="get" class="toolbar">
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search username..." maxlength="50">
        <button type="submit">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-secondary" href="<?= BASE_URL ?>/staff/index.php">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (!$staff): ?>
        <p class="empty">No staff accounts found.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Username</th><th>Role</th><th>Status</th><th>Created</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($staff as $row): ?>
                <tr>
                    <td>
                        <?= e($row['username']) ?>
                        <?php if ((int) $row['id'] === $myId): ?><span class="muted">(you)</span><?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?= $row['role'] === 'admin' ? 'badge-warn' : 'badge-muted' ?>"><?= e(ucfirst($row['role'])) ?></span>
                    </td>
                    <td>
                        <?php if ((int) $row['is_active'] === 1): ?>
                            <span class="badge badge-ok">Active</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Disabled</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($row['created_at'] ? date('d M Y', strtotime($row['created_at'])) : '-') ?></td>
                    <td><a href="<?= BASE_URL ?>/staff/edit.php?id=<?= (int) $row['id'] ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
