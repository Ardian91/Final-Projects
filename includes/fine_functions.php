<?php
/**
 * Fine rules and helpers (shared by fines/ and loans/).
 *
 * RULES (change the constant below to change the rate for everyone)
 *  - A fine is charged per day the book came back after its due date.
 *  - amount = days overdue x FINE_RATE_PER_DAY (no grace period, no maximum).
 *  - A loan has zero or one fine (fines.loan_id is UNIQUE).
 *  - The fine is created when the book is RETURNED, because only then is the
 *    final number of days known. Books still out and overdue are shown on the
 *    fines page as "accruing" (estimate only, nothing is saved yet).
 *  - Statuses: unpaid -> paid, or unpaid -> waived (forgiven by an admin).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/flash.php';

const FINE_RATE_PER_DAY = 5000; // Rupiah per day, per overdue book

// ---------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------

function fmt_rupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function fine_fmt_date(?string $value): string
{
    return $value ? date('d M Y', strtotime($value)) : '-';
}

function fine_result(bool $ok, string $message): array
{
    return ['ok' => $ok, 'message' => $message];
}

function calculate_fine_amount(int $daysOverdue): float
{
    return max(0, $daysOverdue) * FINE_RATE_PER_DAY;
}

// ---------------------------------------------------------------------------
// Creating fines
// ---------------------------------------------------------------------------

/**
 * Create the fine for a RETURNED loan if it came back late. Safe to call more than
 * once: if the loan already has a fine, nothing new is created.
 * Returns the fine id, or null when there is nothing to charge (on time / not returned yet).
 *
 * HOW TO CALL: in loans/return.php, AFTER loans.return_date has been saved:
 *   create_fine_if_overdue($pdo, $loanId);
 */
function create_fine_if_overdue(PDO $pdo, int $loanId): ?int
{
    $stmt = $pdo->prepare(
        "SELECT DATEDIFF(return_date, due_date) FROM loans WHERE id = ? AND return_date IS NOT NULL"
    );
    $stmt->execute([$loanId]);
    $daysLate = $stmt->fetchColumn();

    if ($daysLate === false || $daysLate === null || (int) $daysLate <= 0) {
        return null;
    }
    $daysLate = (int) $daysLate;

    $stmt = $pdo->prepare("SELECT id FROM fines WHERE loan_id = ?");
    $stmt->execute([$loanId]);
    $existingId = $stmt->fetchColumn();
    if ($existingId !== false) {
        return (int) $existingId;
    }

    $pdo->prepare(
        "INSERT INTO fines (loan_id, days_overdue, amount, status) VALUES (?, ?, ?, 'unpaid')"
    )->execute([$loanId, $daysLate, calculate_fine_amount($daysLate)]);

    return (int) $pdo->lastInsertId();
}

// ---------------------------------------------------------------------------
// Settling fines
// ---------------------------------------------------------------------------

/** unpaid -> paid (stores the payment time). */
function mark_fine_paid(PDO $pdo, int $fineId): array
{
    $stmt = $pdo->prepare("UPDATE fines SET status = 'paid', paid_at = NOW() WHERE id = ? AND status = 'unpaid'");
    $stmt->execute([$fineId]);

    return $stmt->rowCount() > 0
        ? fine_result(true, 'Fine marked as paid.')
        : fine_result(false, 'Fine not found, or it is already settled.');
}

/** unpaid -> waived (forgiven; no payment is recorded). */
function waive_fine(PDO $pdo, int $fineId): array
{
    $stmt = $pdo->prepare("UPDATE fines SET status = 'waived', paid_at = NULL WHERE id = ? AND status = 'unpaid'");
    $stmt->execute([$fineId]);

    return $stmt->rowCount() > 0
        ? fine_result(true, 'Fine waived.')
        : fine_result(false, 'Fine not found, or it is already settled.');
}

// ---------------------------------------------------------------------------
// Queries other modules can use
// ---------------------------------------------------------------------------

/**
 * Total of a member's unpaid fines, in Rupiah. Useful on members/detail.php, and
 * loans/borrow.php could refuse new loans when this is above 0 (if the team decides so).
 */
function member_unpaid_fines_total(PDO $pdo, int $memberId): float
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(f.amount), 0)
           FROM fines f
           JOIN loans l ON l.id = f.loan_id
          WHERE l.member_id = ? AND f.status = 'unpaid'"
    );
    $stmt->execute([$memberId]);
    return (float) $stmt->fetchColumn();
}
