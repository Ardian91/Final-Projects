<?php
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('Missing id.'); }

$stmt = $pdo->prepare("SELECT id, book_id, barcode, status FROM book_copies WHERE id = ?");
$stmt->execute([$id]);
$copy = $stmt->fetch();
if (!$copy) { http_response_code(404); exit('Copy not found.'); }

// Hard guards
if (copy_has_active_loan($pdo, $id)) {
    flash('Cannot delete a copy that is currently on loan.', 'error');
    header('Location: copies.php?book_id=' . $copy['book_id']);
    exit;
}
if ($copy['status'] === 'reserved') {
    flash('Cannot delete a copy held for a ready reservation. Cancel the reservation first.', 'error');
    header('Location: copies.php?book_id=' . $copy['book_id']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $pageTitle  = 'Delete Copy';
    $activeMenu = 'books';
    require __DIR__ . '/../includes/header.php';
    ?>
    <h1>Delete Copy</h1>
    <div class="panel">
        <p>Delete copy <strong><?= e($copy['barcode']) ?></strong>?</p>
        <p class="muted">Historical loan rows will block deletion if any exist (FK RESTRICT).</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$copy['id'] ?>">
            <button type="submit" class="btn-danger">Yes, delete</button>
            <a href="copies.php?book_id=<?= (int)$copy['book_id'] ?>">Cancel</a>
        </form>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

csrf_verify();
try {
    $pdo->prepare("DELETE FROM book_copies WHERE id = ?")->execute([$id]);
    flash('Copy deleted.');
    header('Location: copies.php?book_id=' . $copy['book_id']);
    exit;
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    // FK RESTRICT from loans: copy has history
    flash('Cannot delete: this copy has loan history (kept for auditing).', 'error');
    header('Location: copies.php?book_id=' . $copy['book_id']);
    exit;
}
