<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fine_functions.php';
require_once __DIR__ . '/../includes/roles.php';

require_role(['admin', 'librarian']);

// ---- Filters --------------------------------------------------------------
$statuses = ['unpaid', 'paid', 'waived'];
$filter   = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) {
    $filter = '';
}
$search = trim($_GET['search'] ?? '');

// ---- Summary cards ----------------------------------------------------------
$stats = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN status = 'unpaid' THEN amount END), 0) AS unpaid_total,
        COALESCE(SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END), 0) AS unpaid_count,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount END), 0)   AS paid_total
    FROM fines
")->fetch();

// ---- Fines table ----------------------------------------------------------------
$sql = "
    SELECT f.id, f.status, f.days_overdue, f.amount, f.issued_at, f.paid_at,
           l.due_date, l.return_date,
           m.full_name, m.member_code, b.title
    FROM fines f
    JOIN loans l        ON l.id  = f.loan_id
    JOIN members m      ON m.id  = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
";
$where  = [];
$params = [];
if ($filter !== '') {
    $where[]  = "f.status = ?";
    $params[] = $filter;
}
if ($search !== '') {
    $where[] = "(m.full_name LIKE ? OR m.member_code LIKE ? OR b.title LIKE ?)";
    $kw      = '%' . $search . '%';
    array_push($params, $kw, $kw, $kw);
}
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY FIELD(f.status, 'unpaid', 'paid', 'waived'), f.issued_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$fines = $stmt->fetchAll();

// ---- Accruing: still out and already late (estimate only, nothing saved) -------
$accruing = $pdo->query("
    SELECT l.id AS loan_id, m.full_name, m.member_code, b.title, l.due_date,
           DATEDIFF(CURRENT_DATE, l.due_date) AS days_overdue
    FROM loans l
    JOIN members m      ON m.id  = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
    WHERE l.return_date IS NULL AND l.due_date < CURRENT_DATE
    ORDER BY days_overdue DESC
")->fetchAll();

$badgeClass = [
    'unpaid' => 'badge-warn',
    'paid'   => 'badge-ok',
    'waived' => 'badge-muted',
];

$pageTitle  = 'Fines';
$activeMenu = 'fines';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Fines</h1>
</div>

<?php flash_render(); ?>

<section class="cards">
    <div class="card card-danger">
        <div class="card-number"><?= e(fmt_rupiah($stats['unpaid_total'])) ?></div>
        <div class="card-label">Unpaid fines (<?= (int) $stats['unpaid_count'] ?>)</div>
    </div>
    <div class="card">
        <div class="card-number"><?= e(fmt_rupiah($stats['paid_total'])) ?></div>
        <div class="card-label">Collected so far</div>
    </div>
    <div class="card">
        <div class="card-number"><?= count($accruing) ?></div>
        <div class="card-label">Overdue books still out</div>
    </div>
</section>

<div class="filters">
    <a href="index.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>" class="<?= $filter === '' ? 'active' : '' ?>">All</a>
    <?php foreach ($statuses as $s): ?>
        <a href="index.php?status=<?= e($s) ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
           class="<?= $filter === $s ? 'active' : '' ?>"><?= e(ucfirst($s)) ?></a>
    <?php endforeach; ?>
</div>

<form method="get" style="display:flex; gap:8px; margin-bottom:16px;">
    <?php if ($filter !== ''): ?>
        <input type="hidden" name="status" value="<?= e($filter) ?>">
    <?php endif; ?>
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by member, member code, or book..."
           style="padding:8px 10px; border:1px solid var(--border); border-radius:6px; min-width:280px;">
    <button type="submit" class="btn">Search</button>
    <?php if ($search !== ''): ?>
        <a class="btn btn-secondary" href="index.php<?= $filter !== '' ? '?status=' . e($filter) : '' ?>">Clear</a>
    <?php endif; ?>
</form>

<section class="panel">
    <h2>Fine records</h2>
    <?php if (!$fines): ?>
        <p class="empty">No fines found.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Member</th><th>Book</th><th>Due</th><th>Returned</th>
                    <th class="num">Days late</th><th class="num">Amount</th>
                    <th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($fines as $row): ?>
                <tr>
                    <td><?= e($row['full_name']) ?> <span class="muted">(<?= e($row['member_code']) ?>)</span></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(fine_fmt_date($row['due_date'])) ?></td>
                    <td><?= e(fine_fmt_date($row['return_date'])) ?></td>
                    <td class="num"><?= (int) $row['days_overdue'] ?></td>
                    <td class="num"><?= e(fmt_rupiah($row['amount'])) ?></td>
                    <td>
                        <span class="badge <?= e($badgeClass[$row['status']] ?? 'badge-muted') ?>"><?= e(ucfirst($row['status'])) ?></span>
                        <?php if ($row['status'] === 'paid' && $row['paid_at']): ?>
                            <span class="muted"><?= e(fine_fmt_date($row['paid_at'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['status'] === 'unpaid'): ?>
                            <form method="post" action="pay.php" class="inline-form"
                                  onsubmit="return confirm('Mark this fine as paid?');">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-small">Mark paid</button>
                            </form>
                            <?php if (user_is_admin()): ?>
                                <form method="post" action="waive.php" class="inline-form"
                                      onsubmit="return confirm('Waive (forgive) this fine?');">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button type="submit" class="btn btn-small btn-secondary">Waive</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Accruing (not returned yet)</h2>
    <p class="muted">
        These books are overdue and still out. The fine is created when the book is returned;
        the amount below is only an estimate at <?= e(fmt_rupiah(FINE_RATE_PER_DAY)) ?> per day.
    </p>
    <?php if (!$accruing): ?>
        <p class="empty">No overdue books right now.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Member</th><th>Book</th><th>Due</th><th class="num">Days late</th><th class="num">Estimated fine</th></tr>
            </thead>
            <tbody>
            <?php foreach ($accruing as $row): ?>
                <tr>
                    <td><?= e($row['full_name']) ?> <span class="muted">(<?= e($row['member_code']) ?>)</span></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(fine_fmt_date($row['due_date'])) ?></td>
                    <td class="num"><span class="badge badge-danger"><?= (int) $row['days_overdue'] ?></span></td>
                    <td class="num"><?= e(fmt_rupiah(calculate_fine_amount((int) $row['days_overdue']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
