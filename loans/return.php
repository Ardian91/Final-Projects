<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/reservation_functions.php';
require_once __DIR__ . '/../includes/fine_functions.php';

require_role(['admin', 'librarian']);

// Expire reservations whose pickup period has passed.
expire_reservations($pdo);

$error = '';
$loanId = (int) ($_POST['loan_id'] ?? $_GET['id'] ?? 0);

// Process return or renewal.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $action = $_POST['action'] ?? '';
    $postedLoanId = filter_var($_POST['loan_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$postedLoanId || $postedLoanId < 1) {
        $error = 'Please select a valid loan.';
    } elseif (!in_array($action, ['return', 'renew'], true)) {
        $error = 'Invalid loan action.';
    } else {
        try {
            $pdo->beginTransaction();

            // Lock the loan row to prevent duplicate returns or renewals.
            $stmt = $pdo->prepare(
                "SELECT l.id, l.member_id, l.copy_id, l.loan_date, l.due_date,
                        l.return_date, l.renewal_count, l.status,
                        m.full_name, m.member_code, b.title, bc.barcode
                   FROM loans l
                   JOIN members m ON m.id = l.member_id
                   JOIN book_copies bc ON bc.id = l.copy_id
                   JOIN books b ON b.id = bc.book_id
                  WHERE l.id = ?
                  FOR UPDATE"
            );
            $stmt->execute([$postedLoanId]);
            $loan = $stmt->fetch();

            if (!$loan) {
                throw new RuntimeException('Loan record not found.');
            }
            if ($loan['return_date'] !== null || $loan['status'] === 'returned') {
                throw new RuntimeException('This book has already been returned.');
            }
            if ($loan['status'] === 'lost') {
                throw new RuntimeException('A loan marked as lost cannot be returned through this page.');
            }

            if ($action === 'renew') {
                if ((int) $loan['renewal_count'] >= 1) {
                    throw new RuntimeException('This loan has already used its maximum of 1 renewal.');
                }
                if ($loan['due_date'] < date('Y-m-d')) {
                    throw new RuntimeException('An overdue loan cannot be renewed. Please return the book first.');
                }

                $pdo->prepare(
                    "UPDATE loans
                        SET due_date = DATE_ADD(due_date, INTERVAL 14 DAY),
                            renewal_count = renewal_count + 1,
                            status = 'active'
                      WHERE id = ? AND return_date IS NULL"
                )->execute([$postedLoanId]);

                $pdo->commit();
                flash('Loan renewed successfully. The new due date is 14 days later.');
                header('Location: index.php');
                exit;
            }

            // Lock the physical copy, then mark the loan returned.
            $stmt = $pdo->prepare("SELECT id, book_id FROM book_copies WHERE id = ? FOR UPDATE");
            $stmt->execute([$loan['copy_id']]);
            $copy = $stmt->fetch();

            if (!$copy) {
                throw new RuntimeException('The physical book copy could not be found.');
            }

            $updateLoan = $pdo->prepare(
                "UPDATE loans
                    SET return_date = CURRENT_DATE, status = 'returned'
                  WHERE id = ? AND return_date IS NULL"
            );
            $updateLoan->execute([$postedLoanId]);
            if ($updateLoan->rowCount() !== 1) {
                throw new RuntimeException('This loan has already been returned or changed.');
            }

            $pdo->prepare("UPDATE book_copies SET status = 'available' WHERE id = ?")
                ->execute([$loan['copy_id']]);

            // Create the final fine, if the book was returned after its due date.
            $fineId = create_fine_if_overdue($pdo, (int) $postedLoanId);

            // If another member is waiting, reserve this newly returned copy for them.
            promote_next_reservation($pdo, (int) $loan['copy_id']);

            $pdo->commit();

            flash(
                $fineId
                    ? 'Book returned. An overdue fine has been generated; see the Fines page.'
                    : 'Book returned successfully.'
            );
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex instanceof PDOException
                ? 'The loan action could not be saved. Please try again.'
                : $ex->getMessage();
        }
    }
}

// Outstanding loans available for return or renewal.
$loans = $pdo->query(
    "SELECT l.id, l.loan_date, l.due_date, l.renewal_count, l.status,
            m.full_name, m.member_code, b.title, bc.barcode,
            DATEDIFF(CURRENT_DATE, l.due_date) AS overdue_days
       FROM loans l
       JOIN members m ON m.id = l.member_id
       JOIN book_copies bc ON bc.id = l.copy_id
       JOIN books b ON b.id = bc.book_id
      WHERE l.return_date IS NULL AND l.status <> 'lost'
      ORDER BY l.due_date ASC, l.id ASC"
)->fetchAll();

$selectedLoan = null;
if ($loanId > 0) {
    foreach ($loans as $row) {
        if ((int) $row['id'] === $loanId) {
            $selectedLoan = $row;
            break;
        }
    }
}

$pageTitle  = 'Return / Renew book';
$activeMenu = 'loans';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Return / Renew book</h1>
    <a class="btn btn-secondary" href="index.php">Back to loans</a>
</div>

<?php require_once __DIR__ . '/../includes/flash.php'; ?>
<?php flash_render(); ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
    <h2>Outstanding loans</h2>

    <?php if (!$loans): ?>
        <p class="empty">There are no outstanding loans.</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Loan ID</th>
                        <th>Member</th>
                        <th>Book</th>
                        <th>Barcode</th>
                        <th>Due date</th>
                        <th>Status</th>
                        <th>Renewals</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($loans as $loan): ?>
                    <?php $isOverdue = $loan['due_date'] < date('Y-m-d'); ?>
                    <tr>
                        <td>#<?= (int) $loan['id'] ?></td>
                        <td>
                            <?= e($loan['full_name']) ?><br>
                            <span class="muted"><?= e($loan['member_code']) ?></span>
                        </td>
                        <td><?= e($loan['title']) ?></td>
                        <td><?= e($loan['barcode']) ?></td>
                        <td><?= e(date('d M Y', strtotime($loan['due_date']))) ?></td>
                        <td>
                            <span class="badge <?= $isOverdue ? 'badge-danger' : 'badge-ok' ?>">
                                <?= $isOverdue ? 'Overdue' : 'Active' ?>
                            </span>
                        </td>
                        <td><?= (int) $loan['renewal_count'] ?> / 1</td>
                        <td>
                            <a class="btn btn-small" href="return.php?id=<?= (int) $loan['id'] ?>">Manage</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($selectedLoan): ?>
    <section class="panel" style="margin-top:20px;">
        <h2>Manage loan #<?= (int) $selectedLoan['id'] ?></h2>

        <p><strong>Member:</strong> <?= e($selectedLoan['full_name']) ?> (<?= e($selectedLoan['member_code']) ?>)</p>
        <p><strong>Book:</strong> <?= e($selectedLoan['title']) ?></p>
        <p><strong>Barcode:</strong> <?= e($selectedLoan['barcode']) ?></p>
        <p><strong>Borrowed:</strong> <?= e(date('d M Y', strtotime($selectedLoan['loan_date']))) ?></p>
        <p><strong>Due date:</strong> <?= e(date('d M Y', strtotime($selectedLoan['due_date']))) ?></p>
        <p><strong>Renewals used:</strong> <?= (int) $selectedLoan['renewal_count'] ?> / 1</p>

        <form method="post" style="display:flex; gap:8px; flex-wrap:wrap;">
            <?= csrf_field() ?>
            <input type="hidden" name="loan_id" value="<?= (int) $selectedLoan['id'] ?>">

            <button type="submit" name="action" value="return" class="btn"
                    onclick="return confirm('Confirm that this book has been returned?');">
                Confirm return
            </button>

            <?php if ((int) $selectedLoan['renewal_count'] < 1 && $selectedLoan['due_date'] >= date('Y-m-d')): ?>
                <button type="submit" name="action" value="renew" class="btn btn-secondary"
                        onclick="return confirm('Renew this loan for another 14 days?');">
                    Renew for 14 days
                </button>
            <?php endif; ?>

            <a class="btn btn-secondary" href="return.php">Close</a>
        </form>

        <?php if ($selectedLoan['due_date'] < date('Y-m-d')): ?>
            <p class="muted" style="margin-top:12px;">
                This loan is overdue. Renewal is unavailable; returning it will generate a fine of
                Rp 5,000 per overdue day.
            </p>
        <?php endif; ?>
    </section>
<?php elseif ($loanId > 0): ?>
    <div class="alert alert-warning">That loan is not currently available for return or renewal.</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
