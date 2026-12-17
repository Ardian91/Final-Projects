<?php
/**
 * JSON API over books.
 *  GET    api_books.php            → list (paginated)
 *  GET    api_books.php?id=N       → one book
 *  POST   api_books.php            → create (staff)  — needs X-CSRF-Token header
 *  PUT    api_books.php?id=N       → update (staff)  — needs X-CSRF-Token header
 *  DELETE api_books.php?id=N       → delete (staff)  — needs X-CSRF-Token header
 *
 * Security: session auth + role gate, CSRF header, rate limit,
 *           prepared statements everywhere, JSON-only body, escaped JSON output.
 */
require_once __DIR__ . '/_bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'];
rate_limit($pdo, 'api_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 120, 60);

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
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
                $stmt = $pdo->prepare("
                    SELECT b.*, c.name AS category
                    FROM books b
                    LEFT JOIN categories c ON c.id = b.category_id
                    WHERE b.id = ?
                ");
                $stmt->execute([(int)$_GET['id']]);
                $book = $stmt->fetch();
                if (!$book) json_out(['error' => 'Not found.'], 404);
                $a = $pdo->prepare("
                    SELECT a.name FROM book_authors ba
                    JOIN authors a ON a.id = ba.author_id
                    WHERE ba.book_id = ?
                ");
                $a->execute([(int)$_GET['id']]);
                $book['authors'] = array_column($a->fetchAll(), 'name');
                json_out($book);
            }

            $page = max(1, (int)($_GET['page'] ?? 1));
            $per  = min(50, max(1, (int)($_GET['per_page'] ?? 20)));
            $off  = ($page - 1) * $per;

            $stmt = $pdo->prepare("
                SELECT b.id, b.isbn, b.title, b.publisher, b.publication_year,
                       c.name AS category
                FROM books b
                LEFT JOIN categories c ON c.id = b.category_id
                ORDER BY b.title ASC
                LIMIT ? OFFSET ?
            ");
            $stmt->bindValue(1, $per, PDO::PARAM_INT);
            $stmt->bindValue(2, $off, PDO::PARAM_INT);
            $stmt->execute();

            $total = (int) $pdo->query("SELECT COUNT(*) FROM books")->fetchColumn();
            json_out(['data' => $stmt->fetchAll(), 'page' => $page,
                      'per_page' => $per, 'total' => $total]);

        case 'POST':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $in = read_json_body();

            $title = trim((string)($in['title'] ?? ''));
            if ($title === '') json_out(['error' => 'Title is required.'], 422);
            $isbn = trim((string)($in['isbn'] ?? '')) ?: null;
            if ($isbn !== null && !valid_isbn($isbn)) json_out(['error' => 'Invalid ISBN.'], 422);

            $pdo->prepare("
                INSERT INTO books (isbn, title, category_id, publisher, publication_year, description)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                $isbn, $title,
                isset($in['category_id']) ? (int)$in['category_id'] : null,
                trim((string)($in['publisher'] ?? '')) ?: null,
                isset($in['publication_year']) ? (int)$in['publication_year'] : null,
                trim((string)($in['description'] ?? '')) ?: null,
            ]);
            json_out(['id' => (int)$pdo->lastInsertId()], 201);

        case 'PUT':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) json_out(['error' => 'Missing id.'], 400);

            $in = read_json_body();
            $title = trim((string)($in['title'] ?? ''));
            if ($title === '') json_out(['error' => 'Title is required.'], 422);

            $stmt = $pdo->prepare("
                UPDATE books SET isbn=?, title=?, category_id=?, publisher=?,
                                 publication_year=?, description=?
                WHERE id=?
            ");
            $stmt->execute([
                trim((string)($in['isbn'] ?? '')) ?: null,
                $title,
                isset($in['category_id']) ? (int)$in['category_id'] : null,
                trim((string)($in['publisher'] ?? '')) ?: null,
                isset($in['publication_year']) ? (int)$in['publication_year'] : null,
                trim((string)($in['description'] ?? '')) ?: null,
                $id,
            ]);
            json_out(['updated' => $stmt->rowCount()]);

        case 'DELETE':
            if (!is_staff()) json_out(['error' => 'Forbidden.'], 403);
            require_csrf_header();
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) json_out(['error' => 'Missing id.'], 400);

            $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
            $stmt->execute([$id]);
            json_out(['deleted' => $stmt->rowCount()]);

        default:
            json_out(['error' => 'Method not allowed.'], 405);
    }
} catch (Throwable $ex) {
    error_log('[api_books] ' . $ex->getMessage());
    json_out(['error' => 'Server error.'], 500);
}
