<?php
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fine_functions.php';

$member   = require_member($pdo);
$memberId = (int) $member['id'];

$stmt = $pdo->prepare("
    SELECT f.status, f.days_overdue, f.amount, f.paid_at, l.due_date, l.return_date, b.title
    FROM fines f
    JOIN loans l        ON l.id  = f.loan_id
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
    WHERE l.member_id = ?
    ORDER BY FIELD(f.status, 'unpaid', 'paid', 'waived'), f.issued_at DESC
");
$stmt->execute([$memberId]);
$fines = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT b.title, l.due_date, DATEDIFF(CURRENT_DATE, l.due_date) AS days_overdue
    FROM loans l
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
    WHERE l.member_id = ? AND l.return_date IS NULL AND l.due_date < CURRENT_DATE
    ORDER BY days_overdue DESC
");
$stmt->execute([$memberId]);
$accruing = $stmt->fetchAll();

$unpaidTotal = member_unpaid_fines_total($pdo, $memberId);

$badgeClass = ['unpaid' => 'badge-warn', 'paid' => 'badge-ok', 'waived' => 'badge-muted'];

$pageTitle  = 'My fines';
$activeMenu = 'fines';
require __DIR__ . '/../includes/member_header.php';
?>

<h1>My fines</h1>

<section class="cards">
    <div class="card <?= $unpaidTotal > 0 ? 'card-danger' : '' ?>">
        <div class="card-number"><?= e(fmt_rupiah($unpaidTotal)) ?></div>
        <div class="card-label">Unpaid fines</div>
    </div>
</section>
<p class="muted">Fines are paid at the library desk. Late books cost <?= e(fmt_rupiah(FINE_RATE_PER_DAY)) ?> per day.</p>

<?php if ($accruing): ?>
    <section class="panel">
        <h2>Overdue books (fine grows daily)</h2>
        <table>
            <thead><tr><th>Book</th><th>Due</th><th class="num">Days late</th><th class="num">Fine so far</th></tr></thead>
            <tbody>
            <?php foreach ($accruing as $row): ?>
                <tr>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(fine_fmt_date($row['due_date'])) ?></td>
                    <td class="num"><span class="badge badge-danger"><?= (int) $row['days_overdue'] ?></span></td>
                    <td class="num"><?= e(fmt_rupiah(calculate_fine_amount((int) $row['days_overdue']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="more">The fine becomes final when you return the book.</p>
    </section>
<?php endif; ?>

<section class="panel">
    <h2>Fine records</h2>
    <?php if (!$fines): ?>
        <p class="empty">You have no fines. 🎉</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Book</th><th>Due</th><th>Returned</th><th class="num">Days late</th><th class="num">Amount</th><th>Status</th></tr>
            </thead>
            <tbody>
            <?php foreach ($fines as $row): ?>
                <tr>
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
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/member_footer.php'; ?>
