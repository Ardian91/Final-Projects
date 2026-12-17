<?php
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fine_functions.php';
require_once __DIR__ . '/../includes/reservation_functions.php';

$member   = require_member($pdo);
$memberId = (int) $member['id'];

expire_reservations($pdo);

$suspended      = member_is_suspended($pdo, $memberId);
$suspendedUntil = null;
if ($suspended) {
    $stmt = $pdo->prepare("SELECT suspended_until FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    $suspendedUntil = $stmt->fetchColumn() ?: null;
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE member_id = ? AND return_date IS NULL");
$stmt->execute([$memberId]);
$activeLoans = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE member_id = ? AND return_date IS NULL AND due_date < CURRENT_DATE");
$stmt->execute([$memberId]);
$overdueLoans = (int) $stmt->fetchColumn();

$activeReservations = count_active_reservations($pdo, $memberId);
$unpaidFines        = member_unpaid_fines_total($pdo, $memberId);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE member_id = ? AND status = 'ready'");
$stmt->execute([$memberId]);
$readyReservations = (int) $stmt->fetchColumn();

$pageTitle  = 'My account';
$activeMenu = 'home';
require __DIR__ . '/../includes/member_header.php';
?>

<h1>Welcome, <?= e($member['full_name']) ?></h1>
<p class="muted">Member code <?= e($member['member_code']) ?></p>

<?php flash_render(); ?>

<?php if ($suspended): ?>
    <div class="alert alert-error">
        Your account is suspended<?= $suspendedUntil ? ' until ' . e(date('d M Y H:i', strtotime($suspendedUntil))) : '' ?>.
        You cannot reserve or renew books during this time.
    </div>
<?php endif; ?>
<?php if ($overdueLoans > 0): ?>
    <div class="alert alert-warning">
        You have <?= $overdueLoans ?> overdue book(s). Please return them to the library desk; late fines apply.
    </div>
<?php endif; ?>
<?php if ($readyReservations > 0): ?>
    <div class="alert alert-success">
        <?= $readyReservations ?> of your reserved book(s) are ready for pickup. See "My reservations" for the deadline.
    </div>
<?php endif; ?>

<section class="cards">
    <div class="card">
        <div class="card-number"><?= $activeLoans ?></div>
        <div class="card-label">Books borrowed</div>
    </div>
    <div class="card">
        <div class="card-number"><?= $activeReservations ?></div>
        <div class="card-label">Active reservations (max <?= RESERVATION_MAX_ACTIVE ?>)</div>
    </div>
    <div class="card <?= $unpaidFines > 0 ? 'card-danger' : '' ?>">
        <div class="card-number"><?= e(fmt_rupiah($unpaidFines)) ?></div>
        <div class="card-label">Unpaid fines</div>
    </div>
</section>

<div class="action-row">
    <a class="btn" href="<?= BASE_URL ?>/account/loans.php">My loans &amp; renew</a>
    <a class="btn" href="<?= BASE_URL ?>/account/reservations.php">Reserve a book</a>
    <a class="btn btn-secondary" href="<?= BASE_URL ?>/account/fines.php">My fines</a>
</div>

<p class="muted">Borrowing and returning books is done at the library desk with a librarian.</p>

<?php require __DIR__ . '/../includes/member_footer.php'; ?>
