<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_role(['admin', 'librarian']);

// Historical loans only: returned or marked as lost.
$statuses = ['returned', 'lost'];
$filter = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) {
    $filter = '';
}

$fineStatuses = ['unpaid', 'paid', 'waived', 'none'];
$fineFilter = $_GET['fine_status'] ?? '';
if (!in_array($fineFilter, $fineStatuses, true)) {
    $fineFilter = '';
}

$search = trim($_GET['search'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

// Accept only valid YYYY-MM-DD dates.
$dateFromValid = DateTime::createFromFormat('Y-m-d', $dateFrom);
if (!$dateFromValid || $dateFromValid->format('Y-m-d') !== $dateFrom) {
    $dateFrom = '';
}

$dateToValid = DateTime::createFromFormat('Y-m-d', $dateTo);
if (!$dateToValid || $dateToValid->format('Y-m-d') !== $dateTo) {
    $dateTo = '';
}

$sql = "
    SELECT
        l.id,
        l.loan_date,
        l.due_date,
        l.return_date,
        l.renewal_count,
        l.status AS loan_status,
        m.full_name,
        m.member_code,
        b.title,
        bc.barcode,
        f.amount AS fine_amount,
        f.status AS fine_status
    FROM loans l
    JOIN members m      ON m.id = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id = bc.book_id
    LEFT JOIN fines f   ON f.loan_id = l.id
    WHERE (
        l.return_date IS NOT NULL
        OR l.status IN ('returned', 'lost')
    )
";

$params = [];

if ($filter !== '') {
    if ($filter === 'returned') {
        $sql .= " AND (l.return_date IS NOT NULL OR l.status = 'returned')";
    } else {
        $sql .= " AND l.status = 'lost'";
    }
}

if ($fineFilter === 'none') {
    $sql .= " AND f.id IS NULL";
} elseif ($fineFilter !== '') {
    $sql .= " AND f.status = ?";
    $params[] = $fineFilter;
}

if ($dateFrom !== '') {
    $sql .= " AND l.loan_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $sql .= " AND l.loan_date <= ?";
    $params[] = $dateTo;
}

if ($search !== '') {
    $sql .= " AND (
        CAST(l.id AS CHAR) LIKE ?
        OR m.full_name LIKE ?
        OR m.member_code LIKE ?
        OR b.title LIKE ?
        OR bc.barcode LIKE ?
    )";

    $keyword = '%' . $search . '%';
    array_push($params, $keyword, $keyword, $keyword, $keyword, $keyword);
}

$sql .= "
    ORDER BY
        COALESCE(l.return_date, l.due_date) DESC,
        l.loan_date DESC,
        l.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll();

$pageTitle = 'Loan History';
$activeMenu = 'loan_history';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Loan History</h1>
    <a class="btn btn-secondary" href="index.php">Back to Loans</a>
</div>

<form method="get" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px; align-items:end;">
    <div>
        <label for="search">Search</label><br>
        <input
            type="text"
            id="search"
            name="search"
            value="<?= e($search) ?>"
            placeholder="Loan ID, member, book, barcode..."
            style="padding:8px 10px; border:1px solid var(--border); border-radius:6px; min-width:220px;"
        >
    </div>

    <div>
        <label for="status">Loan status</label><br>
        <select id="status" name="status" style="padding:8px 10px; border:1px solid var(--border); border-radius:6px;">
            <option value="">All historical loans</option>
            <option value="returned" <?= $filter === 'returned' ? 'selected' : '' ?>>Returned</option>
            <option value="lost" <?= $filter === 'lost' ? 'selected' : '' ?>>Lost</option>
        </select>
    </div>

    <div>
        <label for="fine_status">Fine status</label><br>
        <select id="fine_status" name="fine_status" style="padding:8px 10px; border:1px solid var(--border); border-radius:6px;">
            <option value="">All</option>
            <option value="unpaid" <?= $fineFilter === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
            <option value="paid" <?= $fineFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
            <option value="waived" <?= $fineFilter === 'waived' ? 'selected' : '' ?>>Waived</option>
            <option value="none" <?= $fineFilter === 'none' ? 'selected' : '' ?>>No fine</option>
        </select>
    </div>

    <div>
        <label for="date_from">Borrowed from</label><br>
        <input
            type="date"
            id="date_from"
            name="date_from"
            value="<?= e($dateFrom) ?>"
            style="padding:7px 8px; border:1px solid var(--border); border-radius:6px;"
        >
    </div>

    <div>
        <label for="date_to">Borrowed to</label><br>
        <input
            type="date"
            id="date_to"
            name="date_to"
            value="<?= e($dateTo) ?>"
            style="padding:7px 8px; border:1px solid var(--border); border-radius:6px;"
        >
    </div>

    <button type="submit" class="btn">Apply filters</button>
    <a class="btn btn-secondary" href="history.php">Clear</a>
</form>

<section class="panel">
    <h2>Historical transactions</h2>

    <?php if (!$loans): ?>
        <p class="empty">No historical transactions found.</p>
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
                        <th>Renewals</th>
                        <th>Status</th>
                        <th>Fine</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($loans as $loan): ?>
                    <?php
                    $displayStatus = $loan['loan_status'] === 'lost'
                        ? 'lost'
                        : 'returned';

                    $badgeClass = $displayStatus === 'lost'
                        ? 'badge-warn'
                        : 'badge-muted';
                    ?>
                    <tr>
                        <td>#<?= (int) $loan['id'] ?></td>
                        <td>
                            <?= e($loan['full_name']) ?><br>
                            <span class="muted"><?= e($loan['member_code']) ?></span>
                        </td>
                        <td><?= e($loan['title']) ?></td>
                        <td><?= e($loan['barcode']) ?></td>
                        <td><?= e(date('d M Y', strtotime($loan['loan_date']))) ?></td>
                        <td><?= e(date('d M Y', strtotime($loan['due_date']))) ?></td>
                        <td>
                            <?= $loan['return_date']
                                ? e(date('d M Y', strtotime($loan['return_date'])))
                                : '-' ?>
                        </td>
                        <td><?= (int) $loan['renewal_count'] ?></td>
                        <td>
                            <span class="badge <?= e($badgeClass) ?>">
                                <?= e(ucfirst($displayStatus)) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($loan['fine_amount'] !== null): ?>
                                Rp <?= e(number_format((float) $loan['fine_amount'], 0, ',', '.')) ?>
                                <br>
                                <span class="muted"><?= e(ucfirst($loan['fine_status'])) ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted"><?= count($loans) ?> historical transaction(s) found.</p>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
