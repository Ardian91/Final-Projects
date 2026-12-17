<?php
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$bookId = (int)($_GET['book_id'] ?? $_POST['book_id'] ?? 0);

// EDIT mode: load the copy
$copy = null;
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM book_copies WHERE id = ?");
    $stmt->execute([$id]);
    $copy = $stmt->fetch();
    if (!$copy) { http_response_code(404); exit('Copy not found.'); }
    $bookId = (int)$copy['book_id'];
}

if ($bookId <= 0) { http_response_code(400); exit('Missing book_id.'); }
$b = $pdo->prepare("SELECT id, title FROM books WHERE id = ?");
$b->execute([$bookId]);
$book = $b->fetch();
if (!$book) { http_response_code(404); exit('Book not found.'); }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $barcode = post_str('barcode', 50);
    $status  = post_str('status', 20);
    $acquired = post_str('acquired_at', 10); // YYYY-MM-DD

    if ($barcode === '')                                $errors[] = 'Barcode is required.';
    if (!in_array($status, copy_statuses(), true))      $errors[] = 'Invalid status.';

    // Date sanity (optional field)
    if ($acquired !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $acquired);
        if (!$d || $d->format('Y-m-d') !== $acquired) {
            $errors[] = 'Acquired date must be YYYY-MM-DD.';
        }
    }

    // Barcode uniqueness (friendly error before DB throws)
    if (!$errors) {
        $q = $pdo->prepare("SELECT id FROM book_copies WHERE barcode = ?" . ($id ? " AND id <> ?" : ""));
        if ($id) { $q->execute([$barcode, $id]); } else { $q->execute([$barcode]); }
        if ($q->fetch()) $errors[] = 'That barcode is already in use.';
    }

    // Status safety on edit
    if ($copy) {
        if (copy_has_active_loan($pdo, (int)$copy['id']) && $status !== $copy['status']) {
            // The loan/return flows own status while a loan is active.
            if ($status === 'available' || $status === 'reserved') {
                $errors[] = 'This copy is on loan; use the Loans module to return it first.';
            }
        }
        // Don't allow silently freeing a reserved copy — reservations own that.
        if ($copy['status'] === 'reserved' && $status !== 'reserved') {
            $errors[] = 'This copy is held for a ready reservation. Cancel the reservation first.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($copy) {
                $pdo->prepare("
                    UPDATE book_copies
                       SET barcode = ?, status = ?, acquired_at = ?
                     WHERE id = ?
                ")->execute([
                    $barcode, $status, $acquired !== '' ? $acquired : null, $copy['id'],
                ]);
                flash('Copy updated.');
            } else {
                $pdo->prepare("
                    INSERT INTO book_copies (book_id, barcode, status, acquired_at)
                    VALUES (?, ?, ?, ?)
                ")->execute([
                    $bookId, $barcode, $status, $acquired !== '' ? $acquired : null,
                ]);
                flash('Copy added.');
            }
            $pdo->commit();
            header('Location: copies.php?book_id=' . $bookId);
            exit;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log($ex->getMessage());
            $errors[] = 'Could not save the copy.';
        }
    }
}

$pageTitle  = $copy ? 'Edit Copy' : 'Add Copy';
$activeMenu = 'books';
require __DIR__ . '/../includes/header.php';
?>

<h1><?= $copy ? 'Edit' : 'Add' ?> Copy — <?= e($book['title']) ?></h1>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="panel">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="book_id" value="<?= (int)$bookId ?>">
        <?php if ($copy): ?>
            <input type="hidden" name="id" value="<?= (int)$copy['id'] ?>">
        <?php endif; ?>

        <label>Barcode *
            <input name="barcode" maxlength="50" required
                   value="<?= e($copy['barcode'] ?? $_POST['barcode'] ?? '') ?>"></label>

        <label>Status
            <select name="status">
                <?php
                $current = $copy['status'] ?? $_POST['status'] ?? 'available';
                foreach (copy_statuses() as $s): ?>
                    <option value="<?= e($s) ?>" <?= $current === $s ? 'selected' : '' ?>>
                        <?= e($s) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Acquired date (optional)
            <input name="acquired_at" type="date"
                   value="<?= e($copy['acquired_at'] ?? $_POST['acquired_at'] ?? '') ?>"></label>

        <button type="submit">Save</button>
        <a href="copies.php?book_id=<?= (int)$bookId ?>">Cancel</a>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
