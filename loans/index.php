<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_role(['admin', 'librarian']);

// ---- Filters ---------------------------------------------------------------
$statuses = ['active', 'overdue', 'returned', 'lost'];
$filter   = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) {
    $filter = '';
}
$search = trim($_GET['search'] ?? '');

// ---- Summary cards ---------------------------------------------------------
$stats = $pdo->query("
    SELECT
        COALESCE(SUM(CASE
            WHEN l.return_date IS NULL AND l.status <> 'lost' THEN 1
            ELSE 0
        END), 0) AS outstanding_count,
        COALESCE(SUM(CASE
            WHEN l.return_date IS NULL
             AND l.status <> 'lost'
             AND l.due_date < CURRENT_DATE THEN 1
            ELSE 0
        END), 0) AS overdue_count,
        COALESCE(SUM(CASE
            WHEN l.return_date IS NOT NULL OR l.status = 'returned' THEN 1
            ELSE 0
        END), 0) AS returned_count
    FROM loans l
")->fetch();

// ---- Loan records ----------------------------------------------------------
$sql = "
    SELECT
        l.id,
        l.loan_date,
        l.due_date,
        l.return_date,
        l.renewal_count,
        DATEDIFF(CURRENT_DATE, l.due_date) AS overdue_days,
        l.status AS loan_status,
        m.full_name,
        m.member_code,
        b.title,
        bc.barcode,
        f.amount AS fine_amount,
        f.status AS fine_status,
        CASE
            WHEN l.status = 'lost' THEN 'lost'
            WHEN l.return_date IS NOT NULL OR l.status = 'returned' THEN 'returned'
            WHEN l.due_date < CURRENT_DATE THEN 'overdue'
            ELSE 'active'
        END AS display_status
    FROM loans l
    JOIN members m      ON m.id = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id = bc.book_id
    LEFT JOIN fines f   ON f.loan_id = l.id
";

$where  = [];
$params = [];

if ($filter === 'active') {
    $where[] = "l.return_date IS NULL AND l.status <> 'lost' AND l.due_date >= CURRENT_DATE";
} elseif ($filter === 'overdue') {
    $where[] = "l.return_date IS NULL AND l.status <> 'lost' AND l.due_date < CURRENT_DATE";
} elseif ($filter === 'returned') {
    $where[] = "(l.return_date IS NOT NULL OR l.status = 'returned')";
} elseif ($filter === 'lost') {
    $where[] = "l.status = 'lost'";
}

if ($search !== '') {
    $where[] = "(
        CAST(l.id AS CHAR) LIKE ?
        OR m.full_name LIKE ?
        OR m.member_code LIKE ?
        OR b.title LIKE ?
        OR bc.barcode LIKE ?
    )";

    $keyword = '%' . $search . '%';
    array_push($params, $keyword, $keyword, $keyword, $keyword, $keyword);
}

if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY
    CASE
        WHEN l.status = 'lost' THEN 3
        WHEN l.return_date IS NOT NULL OR l.status = 'returned' THEN 2
        WHEN l.due_date < CURRENT_DATE THEN 0
        ELSE 1
    END,
    l.due_date ASC,
    l.loan_date DESC,
    l.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll();

$badgeClass = [
    'active'   => 'badge-ok',
    'overdue'  => 'badge-danger',
    'returned' => 'badge-muted',
    'lost'     => 'badge-warn',
];

$pageTitle  = 'Borrowing & Returning';
$activeMenu = 'loans';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Borrowing &amp; Returning</h1>
    <a class="btn" href="borrow.php">+ New borrowing</a>
</div>

<?php require_once __DIR__ . '/../includes/flash.php'; ?>
<?php flash_render(); ?>

<section class="cards">
    <div class="card">
        <div class="card-number"><?= (int) $stats['outstanding_count'] ?></div>
        <div class="card-label">Books currently borrowed</div>
    </div>
    <div class="card card-danger">
        <div class="card-number"><?= (int) $stats['overdue_count'] ?></div>
        <div class="card-label">Overdue loans</div>
    </div>
    <div class="card">
        <div class="card-number"><?= (int) $stats['returned_count'] ?></div>
        <div class="card-label">Books returned</div>
    </div>
</section>

<div class="filters">
    <a href="index.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>"
       class="<?= $filter === '' ? 'active' : '' ?>">All</a>
    <?php foreach ($statuses as $status): ?>
        <a href="index.php?status=<?= e($status) ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
           class="<?= $filter === $status ? 'active' : '' ?>">
            <?= e(ucfirst($status)) ?>
        </a>
    <?php endforeach; ?>
</div>

<form method="get" style="display:flex; gap:8px; margin-bottom:16px;">
    <?php if ($filter !== ''): ?>
        <input type="hidden" name="status" value="<?= e($filter) ?>">
    <?php endif; ?>
    <input
        type="text"
        name="search"
        value="<?= e($search) ?>"
        placeholder="Search by loan ID, member, book, or barcode..."
        style="padding:8px 10px; border:1px solid var(--border); border-radius:6px; min-width:280px;"
    >
    <button type="submit" class="btn">Search</button>
    <?php if ($search !== ''): ?>
        <a class="btn btn-secondary" href="index.php<?= $filter !== '' ? '?status=' . e($filter) : '' ?>">Clear</a>
    <?php endif; ?>
</form>

<section class="panel">
    <h2>Loan records</h2>

    <?php if (!$loans): ?>
        <p class="empty">No borrowing records found.</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Loan ID</th>
                        <th>Member</th>
                        <th>Book</th>
                        <th>Barcode</th>
                        <th>Borrowed</th>
                        <th>Due date</th>
                        <th>Returned</th>
                        <th>Status</th>
                        <th>Fine</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($loans as $loan): ?>
                    <tr>
                        <td>#<?= (int) $loan['id'] ?></td>
                        <td>
                            <?= e($loan['full_name']) ?><br>
                            <span class="muted"><?= e($loan['member_code']) ?></span>
                        </td>
                        <td><?= e($loan['title']) ?></td>
                        <td><?= e($loan['barcode']) ?></td>
                        <td><?= e(date('d M Y', strtotime($loan['loan_date']))) ?></td>
                        <td>
                            <?= e(date('d M Y', strtotime($loan['due_date']))) ?>
                            <?php if ($loan['display_status'] === 'overdue'): ?>
                                <br><span class="muted">
                                    <?= (int) $loan['overdue_days'] ?> day(s) late
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $loan['return_date']
                                ? e(date('d M Y', strtotime($loan['return_date'])))
                                : '-' ?>
                        </td>
                        <td>
                            <span class="badge <?= e($badgeClass[$loan['display_status']] ?? 'badge-muted') ?>">
                                <?= e(ucfirst($loan['display_status'])) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($loan['fine_amount'] !== null): ?>
                                Rp <?= e(number_format((float) $loan['fine_amount'], 0, ',', '.')) ?>
                                <br><span class="muted"><?= e(ucfirst($loan['fine_status'])) ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($loan['return_date'] === null && $loan['loan_status'] !== 'lost'): ?>
                                <a class="btn btn-small" href="return.php?id=<?= (int) $loan['id'] ?>">Return</a>
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
