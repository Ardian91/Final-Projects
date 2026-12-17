<?php
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('Missing id.'); }

$stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
$stmt->execute([$id]);
$book = $stmt->fetch();
if (!$book) { http_response_code(404); exit('Book not found.'); }

$aStmt = $pdo->prepare("
    SELECT a.name FROM book_authors ba JOIN authors a ON a.id = ba.author_id
    WHERE ba.book_id = ? ORDER BY a.name
");
$aStmt->execute([$id]);
$currentAuthors = implode(', ', array_column($aStmt->fetchAll(), 'name'));

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $title = post_str('title', 255);
    $isbn  = post_str('isbn', 20) ?: null;
    $cat   = post_int('category_id') ?: null;
    $pub   = post_str('publisher', 100) ?: null;
    $year  = post_int('publication_year');
    $desc  = post_str('description', 2000) ?: null;
    $authors = array_filter(array_map('trim', explode(',', post_str('authors', 500))));

    if ($title === '') $errors[] = 'Title is required.';
    if ($isbn !== null && !valid_isbn($isbn)) $errors[] = 'Invalid ISBN.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("
                UPDATE books SET isbn=?, title=?, category_id=?, publisher=?,
                                 publication_year=?, description=?
                WHERE id=?
            ")->execute([$isbn, $title, $cat, $pub, $year, $desc, $id]);

            $pdo->prepare("DELETE FROM book_authors WHERE book_id = ?")->execute([$id]);
            $find = $pdo->prepare("SELECT id FROM authors WHERE name = ?");
            $ins  = $pdo->prepare("INSERT INTO authors (name) VALUES (?)");
            $link = $pdo->prepare("INSERT IGNORE INTO book_authors (book_id, author_id) VALUES (?, ?)");
            foreach ($authors as $name) {
                $find->execute([$name]);
                $aid = $find->fetchColumn();
                if (!$aid) { $ins->execute([$name]); $aid = (int)$pdo->lastInsertId(); }
                $link->execute([$id, (int)$aid]);
            }
            $pdo->commit();
            flash('Book updated.');
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log($ex->getMessage());
            $errors[] = 'Could not update book.';
        }
    }
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$pageTitle  = 'Edit Book';
$activeMenu = 'books';
require __DIR__ . '/../includes/header.php';
?>

<h1>Edit Book</h1>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="panel">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$book['id'] ?>">
        <label>ISBN <input name="isbn" maxlength="20" value="<?= e($book['isbn']) ?>"></label>
        <label>Title * <input name="title" maxlength="255" required value="<?= e($book['title']) ?>"></label>
        <label>Authors (comma separated)
            <input name="authors" maxlength="500" value="<?= e($currentAuthors) ?>"></label>
        <label>Category
            <select name="category_id">
                <option value="">— none —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"
                        <?= (int)$book['category_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= e($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Publisher <input name="publisher" maxlength="100" value="<?= e($book['publisher']) ?>"></label>
        <label>Year <input name="publication_year" type="number" value="<?= e($book['publication_year']) ?>"></label>
        <label>Description <textarea name="description" rows="3"><?= e($book['description']) ?></textarea></label>
        <button type="submit">Update</button>
        <a href="index.php">Cancel</a>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
