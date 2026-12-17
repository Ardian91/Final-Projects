<?php
/**
 * Loan renewal rules (used by account/loans.php).
 *
 * DEFAULT RULES - Farras owns the loans module, so he may adjust these constants:
 *  - a member can renew a loan at most RENEWAL_MAX times
 *  - each renewal extends the CURRENT due date by RENEWAL_DAYS days
 *  - an overdue book cannot be renewed (return it first)
 *  - a book cannot be renewed while another member is waiting for it (pending reservation)
 *  - suspended members cannot renew
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/reservation_functions.php';

const RENEWAL_MAX  = 2;
const RENEWAL_DAYS = 14;

/** Why this loan cannot be renewed right now, or null if it can. */
function renewal_block_reason(PDO $pdo, int $loanId, int $memberId): ?string
{
    $stmt = $pdo->prepare(
        "SELECT l.member_id, l.return_date, l.renewal_count, bc.book_id,
                (l.due_date < CURRENT_DATE) AS is_overdue
           FROM loans l
           JOIN book_copies bc ON bc.id = l.copy_id
          WHERE l.id = ?"
    );
    $stmt->execute([$loanId]);
    $loan = $stmt->fetch();

    if (!$loan || (int) $loan['member_id'] !== $memberId) {
        return 'Loan not found.';
    }
    if ($loan['return_date'] !== null) {
        return 'This book has already been returned.';
    }
    if ((int) $loan['is_overdue'] === 1) {
        return 'Overdue books cannot be renewed. Please return it.';
    }
    if ((int) $loan['renewal_count'] >= RENEWAL_MAX) {
        return 'Renewal limit reached (' . RENEWAL_MAX . ' times).';
    }
    if (member_is_suspended($pdo, $memberId)) {
        return 'Your account is suspended, so loans cannot be renewed.';
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations
          WHERE book_id = ? AND status = 'pending' AND member_id <> ?"
    );
    $stmt->execute([(int) $loan['book_id'], $memberId]);
    if ((int) $stmt->fetchColumn() > 0) {
        return 'Another member is waiting for this book.';
    }

    return null;
}

/** Renew one of the member's own loans. Returns ['ok' => bool, 'message' => string]. */
function renew_loan(PDO $pdo, int $loanId, int $memberId): array
{
    $reason = renewal_block_reason($pdo, $loanId, $memberId);
    if ($reason !== null) {
        return ['ok' => false, 'message' => $reason];
    }

    $stmt = $pdo->prepare(
        "UPDATE loans
            SET due_date = DATE_ADD(due_date, INTERVAL " . RENEWAL_DAYS . " DAY),
                renewal_count = renewal_count + 1
          WHERE id = ? AND member_id = ? AND return_date IS NULL
            AND renewal_count < " . RENEWAL_MAX . " AND due_date >= CURRENT_DATE"
    );
    $stmt->execute([$loanId, $memberId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'message' => 'Could not renew this loan.'];
    }

    $stmt = $pdo->prepare("SELECT due_date FROM loans WHERE id = ?");
    $stmt->execute([$loanId]);
    $newDue = date('d M Y', strtotime((string) $stmt->fetchColumn()));

    return ['ok' => true, 'message' => 'Loan renewed. The new due date is ' . $newDue . '.'];
}
