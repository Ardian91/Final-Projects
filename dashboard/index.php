<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';

require_role(['admin', 'librarian']);

// ---- 1. Summary cards ------------------------------------------------------
$stats = $pdo->query("
    SELECT
        (SELECT COUNT(*)
           FROM loans
          WHERE return_date IS NULL
            AND status IN ('active', 'overdue')) AS active_loans,

        (SELECT COUNT(*)
           FROM loans
          WHERE return_date IS NULL
            AND status IN ('active', 'overdue')
            AND due_date < CURRENT_DATE) AS overdue_loans,

        (SELECT COUNT(*) FROM books) AS total_books,

        (SELECT COUNT(*)
           FROM members
          WHERE status = 'active') AS total_members
")->fetch();

// ---- 2. Popular books (most borrowed) -------------------------------------
$popularBooks = $pdo->query("
    SELECT b.id, b.title, COUNT(l.id) AS times_borrowed
    FROM loans l
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id = bc.book_id
    GROUP BY b.id, b.title
    ORDER BY times_borrowed DESC, b.title ASC
    LIMIT 5
")->fetchAll();

// ---- 3. Active loans (soonest due first) ----------------------------------
$activeLoans = $pdo->query("
    SELECT
        l.id,
        m.full_name AS member,
        b.title,
        l.loan_date,
        l.due_date,
        (l.due_date < CURRENT_DATE) AS is_overdue
    FROM loans l
    JOIN members m      ON m.id = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id = bc.book_id
    WHERE l.return_date IS NULL
      AND l.status IN ('active', 'overdue')
    ORDER BY l.due_date ASC, l.loan_date ASC
    LIMIT 10
")->fetchAll();

// ---- 4. Overdue books (most overdue first) --------------------------------
$overdueLoans = $pdo->query("
    SELECT
        l.id,
        m.full_name AS member,
        b.title,
        l.due_date,
        DATEDIFF(CURRENT_DATE, l.due_date) AS days_overdue
    FROM loans l
    JOIN members m      ON m.id = l.member_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id = bc.book_id
    WHERE l.return_date IS NULL
      AND l.status IN ('active', 'overdue')
      AND l.due_date < CURRENT_DATE
    ORDER BY days_overdue DESC, l.due_date ASC
    LIMIT 10
")->fetchAll();

function dashboard_fmt_date(string $date): string
{
    return date('d M Y', strtotime($date));
}

$pageTitle  = 'Dashboard';
$activeMenu = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<h1>Dashboard</h1>

<section class="cards">
    <div class="card">
        <div class="card-number"><?= (int) $stats['active_loans'] ?></div>
        <div class="card-label">Active loans</div>
    </div>

    <div class="card card-danger">
        <div class="card-number"><?= (int) $stats['overdue_loans'] ?></div>
        <div class="card-label">Overdue books</div>
    </div>

    <div class="card">
        <div class="card-number"><?= (int) $stats['total_books'] ?></div>
        <div class="card-label">Book titles</div>
    </div>

    <div class="card">
        <div class="card-number"><?= (int) $stats['total_members'] ?></div>
        <div class="card-label">Active members</div>
    </div>
</section>

<div class="grid-2">
    <section class="panel">
        <h2>Popular books</h2>

        <?php if (!$popularBooks): ?>
            <p class="empty">No borrowing data yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Title</th>
                        <th class="num">Times borrowed</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($popularBooks as $i => $row): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($row['title']) ?></td>
                        <td class="num"><?= (int) $row['times_borrowed'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Overdue books</h2>

        <?php if (!$overdueLoans): ?>
            <p class="empty">No overdue books. 🎉</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Title</th>
                        <th>Due</th>
                        <th class="num">Days late</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($overdueLoans as $row): ?>
                    <tr>
                        <td><?= e($row['member']) ?></td>
                        <td><?= e($row['title']) ?></td>
                        <td><?= e(dashboard_fmt_date($row['due_date'])) ?></td>
                        <td class="num">
                            <span class="badge badge-danger">
                                <?= (int) $row['days_overdue'] ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="more">
                <a href="<?= BASE_URL ?>/loans/index.php">View loan management</a>
            </p>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <h2>Active loans</h2>

    <?php if (!$activeLoans): ?>
        <p class="empty">No active loans.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Title</th>
                    <th>Borrowed</th>
                    <th>Due</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($activeLoans as $row): ?>
                <tr>
                    <td><?= e($row['member']) ?></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(dashboard_fmt_date($row['loan_date'])) ?></td>
                    <td><?= e(dashboard_fmt_date($row['due_date'])) ?></td>
                    <td>
                        <?php if ($row['is_overdue']): ?>
                            <span class="badge badge-danger">Overdue</span>
                        <?php else: ?>
                            <span class="badge badge-ok">On time</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ((int) $stats['active_loans'] > count($activeLoans)): ?>
            <p class="more">
                Showing <?= count($activeLoans) ?> of
                <?= (int) $stats['active_loans'] ?> active loans.
                <a href="<?= BASE_URL ?>/loans/index.php">View all</a>
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
