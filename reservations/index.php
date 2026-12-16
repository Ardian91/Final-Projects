<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reservation_functions.php';

require_role(['admin', 'librarian']);

// No background job exists, so expire overdue pickups whenever this page opens.
$expiredCount = expire_reservations($pdo);
if ($expiredCount > 0) {
    flash(
        $expiredCount . ' reservation(s) were not picked up in time and expired. '
        . 'The member(s) are suspended for ' . RESERVATION_SUSPEND_DAYS . ' days.',
        'warning'
    );
}

// ---- Filter ---------------------------------------------------------------
$statuses = ['pending', 'ready', 'fulfilled', 'expired', 'cancelled'];
$filter   = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) {
    $filter = '';
}

$sql = "
    SELECT r.id, r.status, r.reserved_at, r.expires_at,
           m.full_name, m.member_code, b.title,
           (SELECT COUNT(*) FROM reservations r2
             WHERE r2.book_id = r.book_id AND r2.status = 'pending'
               AND (r2.reserved_at < r.reserved_at
                    OR (r2.reserved_at = r.reserved_at AND r2.id <= r.id))) AS queue_pos
    FROM reservations r
    JOIN members m ON m.id = r.member_id
    JOIN books b   ON b.id = r.book_id
";
$params = [];
if ($filter !== '') {
    $sql .= " WHERE r.status = ?";
    $params[] = $filter;
}
$sql .= " ORDER BY FIELD(r.status, 'ready', 'pending', 'fulfilled', 'expired', 'cancelled'), r.reserved_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

$badgeClass = [
    'pending'   => 'badge-warn',
    'ready'     => 'badge-ok',
    'fulfilled' => 'badge-muted',
    'expired'   => 'badge-danger',
    'cancelled' => 'badge-muted',
];

function fmt_datetime(?string $value): string
{
    return $value ? date('d M Y H:i', strtotime($value)) : '-';
}

$pageTitle  = 'Reservations';
$activeMenu = 'reservations';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Reservations</h1>
    <a class="btn" href="<?= BASE_URL ?>/reservations/create.php">+ New reservation</a>
</div>

<?php flash_render(); ?>

<div class="filters">
    <a href="index.php" class="<?= $filter === '' ? 'active' : '' ?>">All</a>
    <?php foreach ($statuses as $s): ?>
        <a href="index.php?status=<?= e($s) ?>" class="<?= $filter === $s ? 'active' : '' ?>"><?= e(ucfirst($s)) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel">
    <?php if (!$reservations): ?>
        <p class="empty">No reservations found.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Member</th><th>Book</th><th>Reserved</th>
                    <th>Pickup deadline</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($reservations as $row): ?>
                <tr>
                    <td><?= (int) $row['id'] ?></td>
                    <td><?= e($row['full_name']) ?> <span class="muted">(<?= e($row['member_code']) ?>)</span></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(fmt_datetime($row['reserved_at'])) ?></td>
                    <td><?= e(fmt_datetime($row['expires_at'])) ?></td>
                    <td>
                        <span class="badge <?= e($badgeClass[$row['status']] ?? 'badge-muted') ?>"><?= e(ucfirst($row['status'])) ?></span>
                        <?php if ($row['status'] === 'pending'): ?>
                            <span class="muted">#<?= (int) $row['queue_pos'] ?> in queue</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (in_array($row['status'], ['pending', 'ready'], true)): ?>
                            <form method="post" action="cancel.php" class="inline-form"
                                  onsubmit="return confirm('Cancel this reservation?');">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-small btn-danger">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
