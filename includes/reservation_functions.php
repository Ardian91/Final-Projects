<?php
/**
 * Reservation rules and helpers (shared by reservations/ and loans/).
 *
 * RULES
 *  - A member can have 1 to 3 ACTIVE reservations (status pending or ready) at once.
 *  - A member cannot reserve the same book twice (while a reservation is active).
 *  - A book can only be reserved when it has no available copy.
 *  - When a copy becomes free, the oldest pending reservation becomes 'ready'
 *    and the member has 3 days to pick it up.
 *  - If the pickup window passes, the reservation becomes 'expired' and the
 *    member is suspended for 7 days (members.suspended_until).
 *
 * NO COPY LINK: reservations are per BOOK (see README relationships). A copy held
 * for a ready reservation just gets status 'reserved'; copies are interchangeable.
 *
 * FOR loans/ (borrow.php and return.php) - see the "HOW TO CALL" notes on each function.
 */
require_once __DIR__ . '/../config/config.php';

const RESERVATION_MAX_ACTIVE   = 3;
const RESERVATION_PICKUP_DAYS  = 3;
const RESERVATION_SUSPEND_DAYS = 7;

// ---------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------

if (!function_exists('flash')) {
    /** Store a one-time message to show on the next page. $type: success | error | warning */
    function flash(string $message, string $type = 'success'): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    }

    /** Print the stored message (if any) and clear it. Call once inside the page body. */
    function flash_render(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['flash'])) {
            return;
        }
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
}

function reservation_result(bool $ok, string $message): array
{
    return ['ok' => $ok, 'message' => $message];
}

/** Run $work inside a transaction (or inside the caller's one, if already open). */
function reservation_transaction(PDO $pdo, callable $work)
{
    if ($pdo->inTransaction()) {
        return $work();
    }
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

// ---------------------------------------------------------------------------
// Member checks
// ---------------------------------------------------------------------------

/**
 * True if the member is currently suspended. Also lifts a suspension whose
 * time has run out (there is no background job, so we check when asked).
 *
 * HOW TO CALL: loans/borrow.php should refuse to lend to a suspended member:
 *   if (member_is_suspended($pdo, $memberId)) { ...show error... }
 */
function member_is_suspended(PDO $pdo, int $memberId): bool
{
    $pdo->prepare(
        "UPDATE members
            SET status = 'active', suspended_until = NULL
          WHERE id = ? AND status = 'suspended'
            AND suspended_until IS NOT NULL AND suspended_until <= NOW()"
    )->execute([$memberId]);

    $stmt = $pdo->prepare("SELECT status FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    return $stmt->fetchColumn() === 'suspended';
}

function count_active_reservations(PDO $pdo, int $memberId): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations WHERE member_id = ? AND status IN ('pending', 'ready')"
    );
    $stmt->execute([$memberId]);
    return (int) $stmt->fetchColumn();
}

function has_active_reservation(PDO $pdo, int $memberId, int $bookId): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations
          WHERE member_id = ? AND book_id = ? AND status IN ('pending', 'ready')"
    );
    $stmt->execute([$memberId, $bookId]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * True if the member has a 'ready' reservation for this book, i.e. a copy is
 * being held for them.
 *
 * HOW TO CALL: in loans/borrow.php, such a member may borrow a copy whose status
 * is 'reserved' (everyone else may only borrow 'available' copies).
 */
function member_has_ready_reservation(PDO $pdo, int $memberId, int $bookId): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations WHERE member_id = ? AND book_id = ? AND status = 'ready'"
    );
    $stmt->execute([$memberId, $bookId]);
    return (int) $stmt->fetchColumn() > 0;
}

function book_has_available_copy(PDO $pdo, int $bookId): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_copies WHERE book_id = ? AND status = 'available'");
    $stmt->execute([$bookId]);
    return (int) $stmt->fetchColumn() > 0;
}

// ---------------------------------------------------------------------------
// Create / cancel
// ---------------------------------------------------------------------------

/** Validate every rule, then save a 'pending' reservation. Returns ['ok' => bool, 'message' => string]. */
function create_reservation(PDO $pdo, int $memberId, int $bookId): array
{
    if (member_is_suspended($pdo, $memberId)) {
        return reservation_result(false, 'This member is suspended and cannot make reservations.');
    }

    $stmt = $pdo->prepare("SELECT status FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    $status = $stmt->fetchColumn();
    if ($status === false) {
        return reservation_result(false, 'Member not found.');
    }
    if ($status !== 'active') {
        return reservation_result(false, 'This member account is not active.');
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM books WHERE id = ?");
    $stmt->execute([$bookId]);
    if ((int) $stmt->fetchColumn() === 0) {
        return reservation_result(false, 'Book not found.');
    }

    if (has_active_reservation($pdo, $memberId, $bookId)) {
        return reservation_result(false, 'This member already has an active reservation for this book.');
    }

    if (count_active_reservations($pdo, $memberId) >= RESERVATION_MAX_ACTIVE) {
        return reservation_result(false, 'This member already has ' . RESERVATION_MAX_ACTIVE . ' active reservations (the maximum).');
    }

    if (book_has_available_copy($pdo, $bookId)) {
        return reservation_result(false, 'This book has an available copy, so it can be borrowed directly instead of reserved.');
    }

    $pdo->prepare("INSERT INTO reservations (member_id, book_id, status) VALUES (?, ?, 'pending')")
        ->execute([$memberId, $bookId]);

    return reservation_result(true, 'Reservation created. The member is in the queue for this book.');
}

/** Cancel a pending or ready reservation. A held copy goes back to the queue. */
function cancel_reservation(PDO $pdo, int $reservationId): array
{
    $stmt = $pdo->prepare("SELECT id, book_id, status FROM reservations WHERE id = ?");
    $stmt->execute([$reservationId]);
    $row = $stmt->fetch();

    if (!$row) {
        return reservation_result(false, 'Reservation not found.');
    }
    if (!in_array($row['status'], ['pending', 'ready'], true)) {
        return reservation_result(false, 'Only pending or ready reservations can be cancelled.');
    }

    reservation_transaction($pdo, function () use ($pdo, $row) {
        $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?")->execute([$row['id']]);
        if ($row['status'] === 'ready') {
            release_held_copy($pdo, (int) $row['book_id']);
        }
    });

    return reservation_result(true, 'Reservation cancelled.');
}

/**
 * Cancel ALL active (pending + ready) reservations of a member; copies held for
 * them go back to the queue. Returns how many were cancelled.
 *
 * HOW TO CALL: members module, right AFTER a member is set to 'deactivated':
 *   cancel_member_reservations($pdo, $memberId);
 * Otherwise a held copy would stay 'reserved' for a member who can never pick it up
 * (and the 30-day purge deletes reservations without freeing the copy).
 */
function cancel_member_reservations(PDO $pdo, int $memberId): int
{
    $stmt = $pdo->prepare(
        "SELECT id FROM reservations WHERE member_id = ? AND status IN ('pending', 'ready')"
    );
    $stmt->execute([$memberId]);

    $cancelled = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $reservationId) {
        if (cancel_reservation($pdo, (int) $reservationId)['ok']) {
            $cancelled++;
        }
    }
    return $cancelled;
}

// ---------------------------------------------------------------------------
// Queue handling (called from returns, cancellations and expiries)
// ---------------------------------------------------------------------------

/**
 * Give the oldest pending reservation of this book an available copy:
 * the reservation becomes 'ready' (pickup deadline = now + 3 days) and one
 * available copy is set to 'reserved'. Returns true if someone was promoted.
 */
function promote_for_book(PDO $pdo, int $bookId): bool
{
    return reservation_transaction($pdo, function () use ($pdo, $bookId) {
        // Skip members who could not borrow right now (deactivated, expired, or still suspended).
        $stmt = $pdo->prepare(
            "SELECT r.id
               FROM reservations r
               JOIN members m ON m.id = r.member_id
              WHERE r.book_id = ? AND r.status = 'pending'
                AND (m.status = 'active'
                     OR (m.status = 'suspended' AND m.suspended_until IS NOT NULL
                         AND m.suspended_until <= NOW()))
              ORDER BY r.reserved_at ASC, r.id ASC LIMIT 1"
        );
        $stmt->execute([$bookId]);
        $reservationId = $stmt->fetchColumn();
        if ($reservationId === false) {
            return false;
        }

        $stmt = $pdo->prepare(
            "SELECT id FROM book_copies WHERE book_id = ? AND status = 'available' ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([$bookId]);
        $copyId = $stmt->fetchColumn();
        if ($copyId === false) {
            return false;
        }

        $pdo->prepare(
            "UPDATE reservations
                SET status = 'ready',
                    expires_at = DATE_ADD(NOW(), INTERVAL " . RESERVATION_PICKUP_DAYS . " DAY)
              WHERE id = ?"
        )->execute([$reservationId]);
        $pdo->prepare("UPDATE book_copies SET status = 'reserved' WHERE id = ?")->execute([$copyId]);

        return true;
    });
}

/** A held ('reserved') copy of this book is no longer needed: free it, then offer it to the next in line. */
function release_held_copy(PDO $pdo, int $bookId): void
{
    reservation_transaction($pdo, function () use ($pdo, $bookId) {
        $pdo->prepare(
            "UPDATE book_copies SET status = 'available'
              WHERE book_id = ? AND status = 'reserved' ORDER BY id ASC LIMIT 1"
        )->execute([$bookId]);
        promote_for_book($pdo, $bookId);
    });
}

/**
 * HOW TO CALL: in loans/return.php, AFTER the returned copy's status has been
 * set to 'available':
 *   promote_next_reservation($pdo, $copyId);
 * If someone is waiting for that book, the copy is held for them automatically.
 */
function promote_next_reservation(PDO $pdo, int $copyId): bool
{
    $stmt = $pdo->prepare("SELECT book_id FROM book_copies WHERE id = ?");
    $stmt->execute([$copyId]);
    $bookId = $stmt->fetchColumn();
    if ($bookId === false) {
        return false;
    }
    return promote_for_book($pdo, (int) $bookId);
}

/**
 * HOW TO CALL: in loans/borrow.php, after the loan was saved successfully:
 *   fulfill_reservation($pdo, $memberId, $bookId);
 * Marks that member's ready reservation for the book as 'fulfilled'.
 * (borrow.php sets the borrowed copy to 'borrowed' itself.)
 */
function fulfill_reservation(PDO $pdo, int $memberId, int $bookId): bool
{
    $stmt = $pdo->prepare(
        "UPDATE reservations SET status = 'fulfilled'
          WHERE member_id = ? AND book_id = ? AND status = 'ready'
          ORDER BY id ASC LIMIT 1"
    );
    $stmt->execute([$memberId, $bookId]);
    return $stmt->rowCount() > 0;
}

/**
 * Expire ready reservations whose pickup deadline has passed:
 *  - reservation -> 'expired'
 *  - member -> suspended for 7 days
 *  - the held copy is freed and offered to the next person in the queue
 * There is no background job, so call this at the top of pages that show or
 * use reservations. Returns how many reservations were expired.
 */
function expire_reservations(PDO $pdo): int
{
    $rows = $pdo->query(
        "SELECT id, member_id, book_id FROM reservations
          WHERE status = 'ready' AND expires_at IS NOT NULL AND expires_at < NOW()"
    )->fetchAll();

    $expired = 0;
    foreach ($rows as $row) {
        $done = reservation_transaction($pdo, function () use ($pdo, $row) {
            $upd = $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE id = ? AND status = 'ready'");
            $upd->execute([$row['id']]);
            if ($upd->rowCount() === 0) {
                return false; // someone else already handled it
            }

            $pdo->prepare(
                "UPDATE members
                    SET status = 'suspended',
                        suspended_until = DATE_ADD(NOW(), INTERVAL " . RESERVATION_SUSPEND_DAYS . " DAY)
                  WHERE id = ? AND status = 'active'"
            )->execute([$row['member_id']]);

            release_held_copy($pdo, (int) $row['book_id']);
            return true;
        });
        if ($done) {
            $expired++;
        }
    }
    return $expired;
}