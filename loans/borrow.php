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
$selectedMember = (int) ($_POST['member_id'] ?? $_GET['member_id'] ?? 0);
$selectedCopy = (int) ($_POST['copy_id'] ?? 0);

// Save a new borrowing.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
    $copyId   = filter_var($_POST['copy_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$memberId || !$copyId || $memberId < 1 || $copyId < 1) {
        $error = 'Please select a valid member and book copy.';
    } else {
        try {
            $pdo->beginTransaction();

            // Lock the member row so concurrent requests cannot exceed the loan limit.
            $stmt = $pdo->prepare("SELECT id, full_name, status FROM members WHERE id = ? FOR UPDATE");
            $stmt->execute([$memberId]);
            $member = $stmt->fetch();

            if (!$member) {
                throw new RuntimeException('Member not found.');
            }

            // Lift an expired temporary suspension, then check the current status.
            if (member_is_suspended($pdo, (int) $memberId)) {
                throw new RuntimeException('This member is currently suspended and cannot borrow books.');
            }

            $stmt = $pdo->prepare("SELECT status FROM members WHERE id = ?");
            $stmt->execute([$memberId]);
            if ($stmt->fetchColumn() !== 'active') {
                throw new RuntimeException('This member account is not active.');
            }

            $unpaidFines = member_unpaid_fines_total($pdo, (int) $memberId);
            if ($unpaidFines > 0) {
                throw new RuntimeException(
                    'This member has unpaid fines of Rp ' .
                    number_format($unpaidFines, 0, ',', '.') .
                    ' and cannot borrow until they are settled.'
                );
            }

            // Overdue books still count because they have not been returned.
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM loans
                  WHERE member_id = ? AND return_date IS NULL AND status <> 'lost'"
            );
            $stmt->execute([$memberId]);
            if ((int) $stmt->fetchColumn() >= 3) {
                throw new RuntimeException('This member already has the maximum of 3 outstanding loans.');
            }

            // Lock the selected physical copy.
            $stmt = $pdo->prepare(
                "SELECT bc.id, bc.book_id, bc.barcode, bc.status, b.title
                   FROM book_copies bc
                   JOIN books b ON b.id = bc.book_id
                  WHERE bc.id = ?
                  FOR UPDATE"
            );
            $stmt->execute([$copyId]);
            $copy = $stmt->fetch();

            if (!$copy) {
                throw new RuntimeException('Book copy not found.');
            }

            if (!in_array($copy['status'], ['available', 'reserved'], true)) {
                throw new RuntimeException('This book copy is not available for borrowing.');
            }

            $bookId = (int) $copy['book_id'];
            $hasReadyReservation = member_has_ready_reservation($pdo, (int) $memberId, $bookId);

            if ($copy['status'] === 'reserved') {
                if (!$hasReadyReservation) {
                    throw new RuntimeException('This copy is reserved for another member.');
                }
            } else {
                // A ready reservation must use its held reserved copy, not an extra copy.
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM reservations
                      WHERE book_id = ? AND status = 'ready'"
                );
                $stmt->execute([$bookId]);
                if ((int) $stmt->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'This book has a copy held for a ready reservation. Please select the reserved copy for its member.'
                    );
                }
            }

            // If a member has a ready reservation, only that member may borrow
            // the reserved copy. A regular available copy is handled above.
            $pdo->prepare(
                "INSERT INTO loans (member_id, copy_id, loan_date, due_date, status)
                 VALUES (?, ?, CURRENT_DATE, DATE_ADD(CURRENT_DATE, INTERVAL 14 DAY), 'active')"
            )->execute([$memberId, $copyId]);

            $loanId = (int) $pdo->lastInsertId();

            $pdo->prepare("UPDATE book_copies SET status = 'borrowed' WHERE id = ?")
                ->execute([$copyId]);

            if ($copy['status'] === 'reserved') {
                if (!fulfill_reservation($pdo, (int) $memberId, $bookId)) {
                    throw new RuntimeException('The ready reservation could not be fulfilled. Please try again.');
                }
            }

            $pdo->commit();

            flash(
                'Borrowing registered successfully. Loan #' . $loanId .
                ' is due on ' . date('d M Y', strtotime('+14 days')) . '.'
            );
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex instanceof PDOException
                ? 'The borrowing could not be saved. Please check the selected member and copy, then try again.'
                : $ex->getMessage();
        }
    }
}

// Members and borrowable copies for the form.
$members = $pdo->query(
    "SELECT id, member_code, full_name, status
       FROM members
      ORDER BY full_name ASC"
)->fetchAll();

$copies = $pdo->query(
    "SELECT bc.id, bc.barcode, bc.status, b.title
       FROM book_copies bc
       JOIN books b ON b.id = bc.book_id
      WHERE bc.status IN ('available', 'reserved')
      ORDER BY b.title ASC, bc.barcode ASC"
)->fetchAll();

$pageTitle  = 'New borrowing';
$activeMenu = 'loans';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>New borrowing</h1>
    <a class="btn btn-secondary" href="index.php">Back to loans</a>
</div>

<?php require_once __DIR__ . '/../includes/flash.php'; ?>
<?php flash_render(); ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
    <h2>Borrowing details</h2>
    <p class="muted">
        Loan duration: 14 days. A member may have at most 3 outstanding loans.
        Members with unpaid fines or an inactive account cannot borrow.
    </p>

    <form method="post">
        <?= csrf_field() ?>

        <div style="margin-bottom:16px;">
            <label for="member_id">Member</label>
            <select id="member_id" name="member_id" required
                    style="display:block; width:100%; max-width:560px; padding:9px; margin-top:6px;">
                <option value="">Select a member</option>
                <?php foreach ($members as $member): ?>
                    <option value="<?= (int) $member['id'] ?>"
                        <?= $selectedMember === (int) $member['id'] ? 'selected' : '' ?>>
                        <?= e($member['member_code']) ?> - <?= e($member['full_name']) ?>
                        (<?= e(ucfirst($member['status'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="margin-bottom:16px;">
            <label for="copy_id">Book copy</label>
            <select id="copy_id" name="copy_id" required
                    style="display:block; width:100%; max-width:560px; padding:9px; margin-top:6px;">
                <option value="">Select a book copy</option>
                <?php foreach ($copies as $copy): ?>
                    <option value="<?= (int) $copy['id'] ?>"
                        <?= $selectedCopy === (int) $copy['id'] ? 'selected' : '' ?>>
                        <?= e($copy['title']) ?> - <?= e($copy['barcode']) ?>
                        [<?= e(ucfirst($copy['status'])) ?>]
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="muted">Reserved copies can only be borrowed by the member with the matching ready reservation.</small>
        </div>

        <button type="submit" class="btn">Confirm borrowing</button>
        <a class="btn btn-secondary" href="index.php">Cancel</a>
    </form>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
