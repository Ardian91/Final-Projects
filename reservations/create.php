<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reservation_functions.php';

require_role(['admin', 'librarian']);

expire_reservations($pdo);

$error          = '';
$selectedMember = 0;
$selectedBook   = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedMember = (int) ($_POST['member_id'] ?? 0);
    $selectedBook   = (int) ($_POST['book_id'] ?? 0);

    if ($selectedMember <= 0 || $selectedBook <= 0) {
        $error = 'Please choose a member and a book.';
    } else {
        $result = create_reservation($pdo, $selectedMember, $selectedBook);
        if ($result['ok']) {
            flash($result['message']);
            header('Location: ' . BASE_URL . '/reservations/index.php');
            exit;
        }
        $error = $result['message'];
    }
}

$members = $pdo->query(
    "SELECT id, member_code, full_name, status FROM members ORDER BY full_name"
)->fetchAll();

// Only books that have copies but none available can be reserved.
$books = $pdo->query("
    SELECT b.id, b.title
    FROM books b
    WHERE EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id)
      AND NOT EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id AND c.status = 'available')
    ORDER BY b.title
")->fetchAll();

$pageTitle  = 'New reservation';
$activeMenu = 'reservations';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>New reservation</h1>
    <a class="btn btn-secondary" href="<?= BASE_URL ?>/reservations/index.php">Back</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel form-panel">
    <p class="muted">
        Rules: a member can have up to <?= RESERVATION_MAX_ACTIVE ?> active reservations, never the same book twice.
        Pickup window is <?= RESERVATION_PICKUP_DAYS ?> days once a copy is ready; a missed pickup suspends the
        member for <?= RESERVATION_SUSPEND_DAYS ?> days.
    </p>

    <?php if (!$books): ?>
        <p class="empty">Every book currently has an available copy, so nothing needs to be reserved right now.</p>
    <?php else: ?>
        <form method="post">
            <div class="form-row">
                <label for="member_id">Member</label>
                <select name="member_id" id="member_id" required>
                    <option value="">-- choose a member --</option>
                    <?php foreach ($members as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= $selectedMember === (int) $m['id'] ? 'selected' : '' ?>>
                            <?= e($m['full_name']) ?> (<?= e($m['member_code']) ?>)<?= $m['status'] !== 'active' ? ' - ' . e($m['status']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <label for="book_id">Book (no copy available)</label>
                <select name="book_id" id="book_id" required>
                    <option value="">-- choose a book --</option>
                    <?php foreach ($books as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= $selectedBook === (int) $b['id'] ? 'selected' : '' ?>>
                            <?= e($b['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn">Reserve</button>
        </form>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
