<?php
require_once __DIR__ . '/_bootstrap.php';
// Members can view copies (read-only); editing is gated per-action below.

$bookId = (int) ($_GET['book_id'] ?? 0);
if ($bookId <= 0) { http_response_code(400); exit('Missing book_id.'); }

$stmt = $pdo->prepare("SELECT id, title, isbn FROM books WHERE id = ?");
$stmt->execute([$bookId]);
$book = $stmt->fetch();
if (!$book) { http_response_code(404); exit('Book not found.'); }

// Copies with their current borrower (if any) and any held reservation info.
$stmt = $pdo->prepare("
    SELECT bc.id, bc.barcode, bc.status, bc.acquired_at,
           l.id          AS loan_id,
           l.due_date    AS loan_due,
           m.full_name   AS borrower,
           r.id          AS reservation_id,
           rm.full_name  AS reserved_for,
           r.expires_at  AS reserved_until
    FROM book_copies bc
    LEFT JOIN loans l
           ON l.copy_id = bc.id AND l.return_date IS NULL
    LEFT JOIN members m
           ON m.id = l.member_id
    LEFT JOIN reservations r
           ON r.book_id = bc.book_id AND r.status = 'ready'
          AND bc.status = 'reserved'
    LEFT JOIN members rm
           ON rm.id = r.member_id
    WHERE bc.book_id = ?
    ORDER BY bc.id ASC
");
$stmt->execute([$bookId]);
$copies = $stmt->fetchAll();

$pageTitle  = 'Copies — ' . $book['title'];
$activeMenu = 'books';
require __DIR__ . '/../includes/header.php';
?>

<h1>Copies of “<?= e($book['title']) ?>”</h1>
<?php flash_render(); ?>

<p><a href="index.php">← Back to books</a></p>

<div class="panel">
    <div class="toolbar">
        <?php if (is_staff()): ?>
            <a class="btn" href="copy_form.php?book_id=<?= (int)$book['id'] ?>">+ Add copy</a>
        <?php endif; ?>
        <span class="muted">Total: <?= count($copies) ?> copy/copies</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>Barcode</th><th>Status</th><th>Acquired</th>
                <th>Borrower / Reserved for</th><th>Due / Pickup by</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$copies): ?>
            <tr><td colspan="6" class="empty">No copies yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($copies as $c):
            $statusClass = match ($c['status']) {
                'available' => 'badge-ok',
                'borrowed'  => 'badge',
                'reserved'  => 'badge',
                'lost'      => 'badge-danger',
                'damaged'   => 'badge-danger',
                default     => 'badge',
            };
        ?>
            <tr>
                <td><?= e($c['barcode']) ?></td>
                <td><span class="badge <?= $statusClass ?>"><?= e($c['status']) ?></span></td>
                <td><?= $c['acquired_at'] ? e(date('d M Y', strtotime($c['acquired_at']))) : '—' ?></td>
                <td>
                    <?php if ($c['borrower']): ?>
                        <?= e($c['borrower']) ?>
                    <?php elseif ($c['reserved_for']): ?>
                        <?= e($c['reserved_for']) ?> (reservation #<?= (int)$c['reservation_id'] ?>)
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                    <?php if ($c['loan_due']): ?>
                        <?= e(date('d M Y', strtotime($c['loan_due']))) ?>
                    <?php elseif ($c['reserved_until']): ?>
                        <?= e(date('d M Y', strtotime($c['reserved_until']))) ?>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                    <?php if (is_staff()): ?>
                        <a href="copy_form.php?id=<?= (int)$c['id'] ?>">Edit</a>
                        <?php if (!copy_has_active_loan($pdo, (int)$c['id']) && $c['status'] !== 'reserved'): ?>
                            <a href="copy_delete.php?id=<?= (int)$c['id'] ?>"
                               onclick="return confirm('Delete this copy?')">Delete</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
