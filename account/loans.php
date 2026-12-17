<?php
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/renewal_functions.php';
require_once __DIR__ . '/../includes/book_cover.php';

$member   = require_member($pdo);
$memberId = (int) $member['id'];

// Renew button (POST). The loan id comes from the form, but the member id comes from
// the session, and renew_loan() refuses loans that belong to someone else.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'renew') {
    $result = renew_loan($pdo, (int) ($_POST['loan_id'] ?? 0), $memberId);
    flash($result['message'], $result['ok'] ? 'success' : 'error');
    header('Location: ' . BASE_URL . '/account/loans.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT l.id, b.title, l.loan_date, l.due_date, l.renewal_count,
           (l.due_date < CURRENT_DATE) AS is_overdue,
           DATEDIFF(l.due_date, CURRENT_DATE) AS days_left
    FROM loans l
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
    WHERE l.member_id = ? AND l.return_date IS NULL
    ORDER BY l.due_date ASC
");
$stmt->execute([$memberId]);
$activeLoans = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT b.title, l.loan_date, l.due_date, l.return_date
    FROM loans l
    JOIN book_copies bc ON bc.id = l.copy_id
    JOIN books b        ON b.id  = bc.book_id
    WHERE l.member_id = ? AND l.return_date IS NOT NULL
    ORDER BY l.return_date DESC
    LIMIT 20
");
$stmt->execute([$memberId]);
$history = $stmt->fetchAll();

function loan_date(?string $d): string
{
    return $d ? date('d M Y', strtotime($d)) : '-';
}

$pageTitle  = 'My loans';
$activeMenu = 'loans';
require __DIR__ . '/../includes/member_header.php';
?>

<h1>My loans</h1>

<?php flash_render(); ?>

<section class="panel">
    <h2>Currently borrowed</h2>
    <p class="muted">
        You can renew a book up to <?= RENEWAL_MAX ?> times (+<?= RENEWAL_DAYS ?> days each), unless it is overdue
        or another member is waiting for it. To return a book, bring it to the library desk.
    </p>
    <?php if (!$activeLoans): ?>
        <p class="empty">You have no borrowed books right now.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th></th><th>Book</th><th>Borrowed</th><th>Due</th><th>Status</th><th class="num">Renewed</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($activeLoans as $row): ?>
                <?php $reason = renewal_block_reason($pdo, (int) $row['id'], $memberId); ?>
                <tr>
                    <td><?= book_cover_html($row['title']) ?></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(loan_date($row['loan_date'])) ?></td>
                    <td><?= e(loan_date($row['due_date'])) ?></td>
                    <td>
                        <?php if ((int) $row['is_overdue'] === 1): ?>
                            <span class="badge badge-danger">Overdue <?= abs((int) $row['days_left']) ?> day(s)</span>
                        <?php else: ?>
                            <span class="badge badge-ok"><?= (int) $row['days_left'] ?> day(s) left</span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= (int) $row['renewal_count'] ?>/<?= RENEWAL_MAX ?></td>
                    <td>
                        <?php if ($reason === null): ?>
                            <form method="post" class="inline-form"
                                  onsubmit="return confirm('Renew this book for <?= RENEWAL_DAYS ?> more days?');">
                                <input type="hidden" name="action" value="renew">
                                <input type="hidden" name="loan_id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-small">Renew</button>
                            </form>
                        <?php else: ?>
                            <span class="muted"><?= e($reason) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Loan history</h2>
    <?php if (!$history): ?>
        <p class="empty">No returned books yet.</p>
    <?php else: ?>
        <table>
            <thead><tr><th></th><th>Book</th><th>Borrowed</th><th>Due</th><th>Returned</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= book_cover_html($row['title']) ?></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(loan_date($row['loan_date'])) ?></td>
                    <td><?= e(loan_date($row['due_date'])) ?></td>
                    <td><?= e(loan_date($row['return_date'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/member_footer.php'; ?>
