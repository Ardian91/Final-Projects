<?php
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reservation_functions.php';
require_once __DIR__ . '/../includes/book_cover.php';

$member   = require_member($pdo);
$memberId = (int) $member['id'];

expire_reservations($pdo);

// Reserve / cancel (POST). The member id always comes from the session.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reserve') {
        $bookId = (int) ($_POST['book_id'] ?? 0);
        $result = $bookId > 0
            ? create_reservation($pdo, $memberId, $bookId)
            : reservation_result(false, 'Please choose a book first.');
    } elseif ($action === 'cancel') {
        $reservationId = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id FROM reservations WHERE id = ? AND member_id = ?");
        $stmt->execute([$reservationId, $memberId]);
        if ($stmt->fetchColumn() === false) {
            $result = reservation_result(false, 'Reservation not found.');   // not this member's
        } else {
            $result = cancel_reservation($pdo, $reservationId);
        }
    } else {
        $result = reservation_result(false, 'Unknown action.');
    }

    flash($result['message'], $result['ok'] ? 'success' : 'error');
    header('Location: ' . BASE_URL . '/account/reservations.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT r.id, r.status, r.reserved_at, r.expires_at, b.title,
           (SELECT COUNT(*) FROM reservations r2
             WHERE r2.book_id = r.book_id AND r2.status = 'pending'
               AND (r2.reserved_at < r.reserved_at
                    OR (r2.reserved_at = r.reserved_at AND r2.id <= r.id))) AS queue_pos
    FROM reservations r
    JOIN books b ON b.id = r.book_id
    WHERE r.member_id = ?
    ORDER BY FIELD(r.status, 'ready', 'pending', 'fulfilled', 'expired', 'cancelled'), r.reserved_at DESC
");
$stmt->execute([$memberId]);
$reservations = $stmt->fetchAll();

// Books that can be reserved: they have copies, none available, and this member has no active reservation for them.
$stmt = $pdo->prepare("
    SELECT b.id, b.title,
           GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR ', ') AS authors
    FROM books b
    LEFT JOIN book_authors ba ON ba.book_id = b.id
    LEFT JOIN authors a       ON a.id = ba.author_id
    WHERE EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id)
      AND NOT EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id AND c.status = 'available')
      AND NOT EXISTS (SELECT 1 FROM reservations r
                       WHERE r.book_id = b.id AND r.member_id = ? AND r.status IN ('pending', 'ready'))
    GROUP BY b.id, b.title
    ORDER BY b.title
");
$stmt->execute([$memberId]);
$reservable = $stmt->fetchAll();

$activeCount = count_active_reservations($pdo, $memberId);

$badgeClass = [
    'pending' => 'badge-warn', 'ready' => 'badge-ok', 'fulfilled' => 'badge-muted',
    'expired' => 'badge-danger', 'cancelled' => 'badge-muted',
];

function res_datetime(?string $v): string
{
    return $v ? date('d M Y H:i', strtotime($v)) : '-';
}

$pageTitle  = 'My reservations';
$activeMenu = 'reservations';
require __DIR__ . '/../includes/member_header.php';
?>

<h1>My reservations</h1>

<?php flash_render(); ?>

<section class="panel">
    <h2>Reserve a book</h2>
    <p class="muted">
        You can reserve books that currently have no available copy (<?= $activeCount ?> of
        <?= RESERVATION_MAX_ACTIVE ?> reservations in use). When a copy is returned you have
        <?= RESERVATION_PICKUP_DAYS ?> days to pick it up at the library desk; if you miss it, your account is
        suspended for <?= RESERVATION_SUSPEND_DAYS ?> days.
    </p>

    <?php if (!$reservable): ?>
        <p class="empty">Nothing to reserve: every book has an available copy (borrow it at the desk), or you already reserved the rest.</p>
    <?php else: ?>
        <!-- Outside the form on purpose: pressing Enter here must not submit the reservation. -->
        <input type="search" id="book-search" class="pick-search" autocomplete="off"
               placeholder="Search by title or author..." aria-label="Search books">

        <form method="post" class="pick-form">
            <input type="hidden" name="action" value="reserve">

            <div class="pick-grid">
                <?php foreach ($reservable as $b): ?>
                    <label class="pick-card" data-search="<?= e($b['title'] . ' ' . ($b['authors'] ?? '')) ?>">
                        <input type="radio" class="pick-radio" name="book_id"
                               value="<?= (int) $b['id'] ?>" data-title="<?= e($b['title']) ?>">
                        <span class="pick-body">
                            <?= book_cover_html($b['title'], 100, 142) ?>
                            <span class="pick-title"><?= e($b['title']) ?></span>
                            <?php if (!empty($b['authors'])): ?>
                                <span class="pick-author"><?= e($b['authors']) ?></span>
                            <?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <p id="pick-empty" class="empty" style="display:none;">No books match your search.</p>

            <div class="pick-actions">
                <button type="submit" id="reserve-btn" class="btn">Reserve selected book</button>
                <span id="chosen-title" class="muted">Choose a book above.</span>
            </div>
        </form>

        <script>
        (function () {
            var search = document.getElementById('book-search');
            var cards  = document.querySelectorAll('.pick-card');
            var empty  = document.getElementById('pick-empty');
            var btn    = document.getElementById('reserve-btn');
            var chosen = document.getElementById('chosen-title');

            btn.disabled = true;   // enabled once a book is picked (the server checks it too)

            search.addEventListener('input', function () {
                var q = search.value.trim().toLowerCase();
                var shown = 0;
                cards.forEach(function (card) {
                    var hit = q === '' || card.getAttribute('data-search').toLowerCase().indexOf(q) !== -1;
                    card.style.display = hit ? '' : 'none';
                    if (hit) { shown++; }
                });
                empty.style.display = shown === 0 ? '' : 'none';
            });

            document.querySelectorAll('.pick-radio').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    btn.disabled = false;
                    chosen.textContent = 'Selected: ' + radio.getAttribute('data-title');
                });
            });
        })();
        </script>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Your reservations</h2>
    <?php if (!$reservations): ?>
        <p class="empty">You have no reservations yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th></th><th>Book</th><th>Reserved</th><th>Pickup deadline</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($reservations as $row): ?>
                <tr>
                    <td><?= book_cover_html($row['title']) ?></td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e(res_datetime($row['reserved_at'])) ?></td>
                    <td><?= e(res_datetime($row['expires_at'])) ?></td>
                    <td>
                        <span class="badge <?= e($badgeClass[$row['status']] ?? 'badge-muted') ?>"><?= e(ucfirst($row['status'])) ?></span>
                        <?php if ($row['status'] === 'pending'): ?>
                            <span class="muted">#<?= (int) $row['queue_pos'] ?> in queue</span>
                        <?php elseif ($row['status'] === 'ready'): ?>
                            <span class="muted">Pick up at the library desk</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (in_array($row['status'], ['pending', 'ready'], true)): ?>
                            <form method="post" class="inline-form"
                                  onsubmit="return confirm('Cancel this reservation?');">
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-small btn-danger">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/member_footer.php'; ?>
