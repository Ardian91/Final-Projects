<?php
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);   // reuses your auth_check.php

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    rate_limit($pdo, 'book_create_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 30, 60);

    $isbn    = post_str('isbn', 20);
    $title   = post_str('title', 255);
    $catId   = post_int('category_id') ?: null;
    $pub     = post_str('publisher', 100);
    $year    = post_int('publication_year');
    $desc    = post_str('description', 2000);
    $authors = array_filter(array_map('trim', explode(',', post_str('authors', 500))));

    if ($title === '')                       $errors[] = 'Title is required.';
    if (!valid_isbn($isbn))                  $errors[] = 'ISBN format looks invalid.';
    if ($year !== null && ($year < 1000 || $year > (int)date('Y') + 1))
                                             $errors[] = 'Publication year is out of range.';

    if (!$errors && $isbn !== '') {
        $dup = $pdo->prepare("SELECT id FROM books WHERE isbn = ?");
        $dup->execute([$isbn]);
        if ($dup->fetch()) $errors[] = 'A book with that ISBN already exists.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare("
                INSERT INTO books (isbn, title, category_id, publisher, publication_year, description)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                $isbn ?: null, $title, $catId, $pub ?: null,
                $year ?: null, $desc ?: null,
            ]);
            $bookId = (int) $pdo->lastInsertId();

            if ($authors) {
                $find = $pdo->prepare("SELECT id FROM authors WHERE name = ?");
                $ins  = $pdo->prepare("INSERT INTO authors (name) VALUES (?)");
                $link = $pdo->prepare("INSERT IGNORE INTO book_authors (book_id, author_id) VALUES (?, ?)");
                foreach ($authors as $name) {
                    $find->execute([$name]);
                    $aid = $find->fetchColumn();
                    if (!$aid) {
                        $ins->execute([$name]);
                        $aid = (int) $pdo->lastInsertId();
                    }
                    $link->execute([$bookId, (int)$aid]);
                }
            }

            $pdo->commit();
            flash('Book added.');
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log($ex->getMessage());
            $errors[] = 'Could not save the book. Please try again.';
        }
    }
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$pageTitle  = 'Add Book';
$activeMenu = 'books';
require __DIR__ . '/../includes/header.php';
?>

<h1>Add Book</h1>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="toolbar">
        <label for="isbnLookup">Autofill from ISBN (Open Library):</label>
        <input id="isbnLookup" type="text" placeholder="Enter ISBN…" maxlength="20">
        <button type="button" id="btnLookup">Lookup</button>
        <span id="lookupStatus" class="muted"></span>
    </div>

    <form method="post" id="bookForm">
        <?= csrf_field() ?>
        <label>ISBN <input name="isbn" id="fIsbn" maxlength="20" value="<?= e($_POST['isbn'] ?? '') ?>"></label>
        <label>Title * <input name="title" id="fTitle" maxlength="255" required
                              value="<?= e($_POST['title'] ?? '') ?>"></label>
        <label>Authors (comma separated)
            <input name="authors" id="fAuthors" maxlength="500"
                   value="<?= e($_POST['authors'] ?? '') ?>"></label>
        <label>Category
            <select name="category_id">
                <option value="">— none —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Publisher <input name="publisher" id="fPub" maxlength="100"
                                value="<?= e($_POST['publisher'] ?? '') ?>"></label>
        <label>Year <input name="publication_year" id="fYear" type="number"
                           value="<?= e($_POST['publication_year'] ?? '') ?>"></label>
        <label>Description
            <textarea name="description" rows="3"><?= e($_POST['description'] ?? '') ?></textarea></label>
        <button type="submit">Save</button>
    </form>
</div>

<script>
// Calls OUR proxy, never the external API directly from the browser.
document.getElementById('btnLookup').addEventListener('click', async () => {
    const isbn = document.getElementById('isbnLookup').value.replace(/[^0-9Xx]/g, '');
    const status = document.getElementById('lookupStatus');
    if (!isbn) { status.textContent = 'Enter an ISBN first.'; return; }

    status.textContent = 'Looking up…';
    try {
        const res = await fetch('api_search.php?isbn=' + encodeURIComponent(isbn),
                                { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!res.ok) { status.textContent = data.error || 'Lookup failed.'; return; }

        if (data.title)     document.getElementById('fTitle').value   = data.title;
        if (data.authors?.length)
                            document.getElementById('fAuthors').value = data.authors.join(', ');
        if (data.publisher) document.getElementById('fPub').value     = data.publisher;
        if (data.year)      document.getElementById('fYear').value    = data.year;
        if (data.isbn)      document.getElementById('fIsbn').value    = data.isbn;
        status.textContent  = 'Filled from Open Library ✓';
    } catch (err) {
        status.textContent = 'Network error.';
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
