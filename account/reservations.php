<?php
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reservation_functions.php';

$member   = require_member($pdo);
$memberId = (int) $member['id'];

expire_reservations($pdo);

// Reserve / cancel (POST). The member id always comes from the session.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reserve') {
        $result = create_reservation($pdo, $memberId, (int) ($_POST['book_id'] ?? 0));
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
    SELECT b.id, b.title
    FROM books b
    WHERE EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id)
      AND NOT EXISTS (SELECT 1 FROM book_copies c WHERE c.book_id = b.id AND c.status = 'available')
      AND NOT EXISTS (SELECT 1 FROM reservations r
                       WHERE r.book_id = b.id AND r.member_id = ? AND r.status IN ('pending', 'ready'))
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

<section class="panel form-panel">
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
        <form method="post">
            <input type="hidden" name="action" value="reserve">
            <div class="form-row">
                <label for="book_id">Book</label>
                <select name="book_id" id="book_id" required>
                    <option value="">-- choose a book --</option>
                    <?php foreach ($reservable as $b): ?>
                        <option value="<?= (int) $b['id'] ?>"><?= e($b['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn">Reserve</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Your reservations</h2>
    <?php if (!$reservations): ?>
        <p class="empty">You have no reservations yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Book</th><th>Reserved</th><th>Pickup deadline</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($reservations as $row): ?>
                <tr>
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
