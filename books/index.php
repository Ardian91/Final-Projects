<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/book_cover.php';

// Members may read; creating/editing/deleting is staff-only (checked in those files).
$q   = trim($_GET['q'] ?? '');
$cat = (int) ($_GET['category'] ?? 0);

$sql = "
    SELECT b.id, b.isbn, b.title, b.publisher, b.publication_year,
           c.name AS category,
           GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR ', ') AS authors,
           (SELECT COUNT(*) FROM book_copies bc WHERE bc.book_id = b.id) AS copies_total,
           (SELECT COUNT(*) FROM book_copies bc
             WHERE bc.book_id = b.id AND bc.status = 'available')      AS copies_available
    FROM books b
    LEFT JOIN categories  c  ON c.id = b.category_id
    LEFT JOIN book_authors ba ON ba.book_id = b.id
    LEFT JOIN authors     a  ON a.id = ba.author_id
    WHERE 1=1
";
$params = [];
if ($q !== '') {
    $sql .= " AND (b.title LIKE ? OR b.isbn LIKE ? OR a.name LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($cat > 0) {
    $sql .= " AND b.category_id = ?";
    $params[] = $cat;
}
$sql .= " GROUP BY b.id ORDER BY b.title ASC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();

$pageTitle  = 'Books';
$activeMenu = 'books';
require __DIR__ . '/../includes/header.php';
?>

<h1>Books</h1>
<?php flash_render(); ?>

<div class="panel">
    <form method="get" class="toolbar">
        <input type="search" name="q" placeholder="Search title, author, ISBN…"
               value="<?= e($q) ?>" maxlength="100">
        <select name="category">
            <option value="0">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>>
                    <?= e($c['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Search</button>
        <?php if (is_staff()): ?>
            <a class="btn" href="create.php">+ Add book</a>
        <?php endif; ?>
    </form>

    <table>
        <thead>
            <tr>
                <th></th>
                <th>Title</th>
                <th>Authors</th>
                <th>Category</th>
                <th>Year</th>
                <th>ISBN</th>
                <th class="num">Copies</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$books): ?>
            <tr><td colspan="8" class="empty">No books found.</td></tr>
        <?php endif; ?>
        <?php foreach ($books as $b):
            $total = (int) $b['copies_total'];
            $avail = (int) $b['copies_available'];
            // Colour code: nothing available & something in stock → warning badge;
            // no copies at all → muted dash.
        ?>
            <tr>
                <td>
                    <?php $cover = book_cover_url($b['title']); ?>
                    <?php if ($cover !== null): ?>
                        <img class="book-cover" width="48" height="68" style="width:48px;height:68px;object-fit:cover;" loading="lazy" src="<?= e($cover) ?>"
                             alt="Cover of <?= e($b['title']) ?>">
                    <?php else: ?>
                        <div class="book-cover book-cover-empty" style="width:48px;height:68px;" title="No cover image">📖</div>
                    <?php endif; ?>
                </td>
                <td><?= e($b['title']) ?></td>
                <td><?= e($b['authors'] ?? '—') ?></td>
                <td><?= e($b['category'] ?? '—') ?></td>
                <td><?= e($b['publication_year'] ?? '—') ?></td>
                <td><?= e($b['isbn'] ?? '—') ?></td>
                <td class="num">
                    <?php if ($total === 0): ?>
                        <span class="muted">—</span>
                    <?php elseif ($avail === 0): ?>
                        <span class="badge badge-danger">0 / <?= $total ?></span>
                    <?php else: ?>
                        <span class="badge badge-ok"><?= $avail ?> / <?= $total ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <a href="copies.php?book_id=<?= (int)$b['id'] ?>">Copies</a>
                    <?php if (is_staff()): ?>
                        <a href="edit.php?id=<?= (int)$b['id'] ?>">Edit</a>
                        <a href="delete.php?id=<?= (int)$b['id'] ?>"
                           onclick="return confirm('Delete this book?')">Delete</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
