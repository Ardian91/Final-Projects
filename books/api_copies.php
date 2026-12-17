<?php
/**
 * JSON API for book copies.
 *  GET    api_copies.php?book_id=N        → list copies of a book  (any signed-in user)
 *  GET    api_copies.php?id=N             → one copy
 *  POST   api_copies.php                  → create (staff)
 *  PUT    api_copies.php?id=N             → update (staff)
 *  DELETE api_copies.php?id=N             → delete (staff)
 *  State-changing verbs require X-CSRF-Token header.
 */
require_once __DIR__ . '/_bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'];
rate_limit($pdo, 'api_copies_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 120, 60);

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function require_csrf_header(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
        json_out(['error' => 'Missing or invalid CSRF token.'], 403);
    }
}

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['id'])) {
                $s = $pdo->prepare("SELECT * FROM book_copies WHERE id = ?");
                $s->execute([(int)$_GET['id']]);
                $row = $s->fetch();
                if (!$row) json_out(['error' => 'Not found.'], 404);
                json_out($row);
            }
            $bookId = (int)($_GET['book_id'] ?? 0);
            if ($bookId <= 0) json_out(['error' => 'Missing book_id.'], 400);
            $s = $pdo->prepare("SELECT * FROM book_copies WHERE book_id = ? ORDER BY id ASC");
            $s->execute([$bookId]);
            json_out(['data' => $s->fetchAll()]);

        case 'POST':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $in = read_json_body();

            $bookId  = (int)($in['book_id'] ?? 0);
            $barcode = trim((string)($in['barcode'] ?? ''));
            $status  = trim((string)($in['status'] ?? 'available'));
            $acq     = trim((string)($in['acquired_at'] ?? '')) ?: null;

            if ($bookId <= 0) json_out(['error' => 'book_id required.'], 422);
            if ($barcode === '') json_out(['error' => 'barcode required.'], 422);
            if (!in_array($status, copy_statuses(), true))
                json_out(['error' => 'invalid status.'], 422);

            // book exists?
            $b = $pdo->prepare("SELECT 1 FROM books WHERE id = ?");
            $b->execute([$bookId]);
            if (!$b->fetchColumn()) json_out(['error' => 'Book not found.'], 404);

            // barcode unique?
            $u = $pdo->prepare("SELECT 1 FROM book_copies WHERE barcode = ?");
            $u->execute([$barcode]);
            if ($u->fetchColumn()) json_out(['error' => 'Barcode already exists.'], 409);

            $pdo->prepare("
                INSERT INTO book_copies (book_id, barcode, status, acquired_at)
                VALUES (?, ?, ?, ?)
            ")->execute([$bookId, $barcode, $status, $acq]);
            json_out(['id' => (int)$pdo->lastInsertId()], 201);

        case 'PUT':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) json_out(['error' => 'Missing id.'], 400);

            $in = read_json_body();
            $barcode = trim((string)($in['barcode'] ?? ''));
            $status  = trim((string)($in['status'] ?? ''));
            $acq     = trim((string)($in['acquired_at'] ?? '')) ?: null;

            if ($barcode === '') json_out(['error' => 'barcode required.'], 422);
            if (!in_array($status, copy_statuses(), true))
                json_out(['error' => 'invalid status.'], 422);

            // Fetch current row for safety checks
            $s = $pdo->prepare("SELECT * FROM book_copies WHERE id = ?");
            $s->execute([$id]);
            $row = $s->fetch();
            if (!$row) json_out(['error' => 'Not found.'], 404);

            if (copy_has_active_loan($pdo, $id) && in_array($status, ['available', 'reserved'], true))
                json_out(['error' => 'Copy is on loan; return it first.'], 409);
            if ($row['status'] === 'reserved' && $status !== 'reserved')
                json_out(['error' => 'Copy is held for a reservation.'], 409);

            // barcode uniqueness excluding self
            $u = $pdo->prepare("SELECT 1 FROM book_copies WHERE barcode = ? AND id <> ?");
            $u->execute([$barcode, $id]);
            if ($u->fetchColumn()) json_out(['error' => 'Barcode already exists.'], 409);

            $pdo->prepare("
                UPDATE book_copies SET barcode = ?, status = ?, acquired_at = ?
                 WHERE id = ?
            ")->execute([$barcode, $status, $acq, $id]);
            json_out(['updated' => 1]);

        case 'DELETE':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) json_out(['error' => 'Missing id.'], 400);

            if (copy_has_active_loan($pdo, $id))
                json_out(['error' => 'Copy is on loan.'], 409);

            $s = $pdo->prepare("SELECT status FROM book_copies WHERE id = ?");
            $s->execute([$id]);
            $st = $s->fetchColumn();
            if ($st === false) json_out(['error' => 'Not found.'], 404);
            if ($st === 'reserved')
                json_out(['error' => 'Copy is held for a reservation.'], 409);

            try {
                $pdo->prepare("DELETE FROM book_copies WHERE id = ?")->execute([$id]);
                json_out(['deleted' => 1]);
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                json_out(['error' => 'Copy has loan history; cannot delete.'], 409);
            }

        default:
            json_out(['error' => 'Method not allowed.'], 405);
    }
} catch (Throwable $ex) {
    error_log('[api_copies] ' . $ex->getMessage());
    json_out(['error' => 'Server error.'], 500);
}
