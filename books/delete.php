<?php
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('Missing id.'); }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = $pdo->prepare("SELECT id, title FROM books WHERE id = ?");
    $s->execute([$id]);
    $book = $s->fetch();
    if (!$book) { http_response_code(404); exit('Book not found.'); }

    $pageTitle = 'Delete Book';
    $activeMenu = 'books';
    require __DIR__ . '/../includes/header.php';
    ?>
    <h1>Delete Book</h1>
    <div class="panel">
        <p>Are you sure you want to delete <strong><?= e($book['title']) ?></strong>?</p>
        <p class="muted">Copies, author links and reservations are removed (cascade).</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$book['id'] ?>">
            <button type="submit" class="btn-danger">Yes, delete</button>
            <a href="index.php">Cancel</a>
        </form>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

csrf_verify();
try {
    $pdo->prepare("DELETE FROM books WHERE id = ?")->execute([$id]);
    flash('Book deleted.');
    header('Location: index.php');
    exit;
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    http_response_code(409);
    exit('Cannot delete: the book has active loans or related records.');
}
