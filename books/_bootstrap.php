<?php
require_once __DIR__ . '/../includes/auth_check.php';   // starts session, sets AUTH_REQUIRED gate
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/flash.php';

/** Staff = admin or librarian. Members get read-only access to /books/. */
function is_staff(): bool
{
    return in_array($_SESSION['role'] ?? '', ['admin', 'librarian'], true);
}

/** JSON response helper with hardened headers. */
function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------------------
// Book copy helpers (used by books/copies.php, copy_form.php, copy_delete.php,
// api_copies.php). Kept here so every copy page shares one source of truth.
// ---------------------------------------------------------------------------

/** Allowed values for book_copies.status — must match the schema ENUM. */
function copy_statuses(): array
{
    return ['available', 'borrowed', 'reserved', 'lost', 'damaged'];
}

/** True if the copy currently has an active loan (still out). */
function copy_has_active_loan(PDO $pdo, int $copyId): bool
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE copy_id = ? AND return_date IS NULL");
    $s->execute([$copyId]);
    return (int) $s->fetchColumn() > 0;
}

/** True if the copy is currently held for a ready reservation. */
function copy_is_reserved(PDO $pdo, int $copyId): bool
{
    $s = $pdo->prepare("SELECT status FROM book_copies WHERE id = ?");
    $s->execute([$copyId]);
    return $s->fetchColumn() === 'reserved';
}

/** Fetch one copy row, or null. Thin wrapper so callers don't repeat the query. */
function copy_find(PDO $pdo, int $copyId): ?array
{
    $s = $pdo->prepare("SELECT * FROM book_copies WHERE id = ?");
    $s->execute([$copyId]);
    $row = $s->fetch();
    return $row ?: null;
}
