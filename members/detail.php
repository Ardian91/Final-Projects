
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.example.php';

require_role(['admin', 'librarian']);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Invalid member ID.');
}

// Retrieve member information.
$stmt = $pdo->prepare("SELECT * FROM members WHERE id = ?");
$stmt->execute([$id]);
$member = $stmt->fetch();

if (!$member) {
    http_response_code(404);
    exit('Member not found.');
}

$pageTitle = 'Member Details';
$activeMenu = 'members';

require __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <h2>Member Details</h2>
    <p>View the complete information of this library member.</p>

    <?php if (!empty($_SESSION['success_message'])): ?>
        <div class="badge badge-ok">
            <?= e($_SESSION['success_message']) ?>
        </div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <div class="member-details">

        <div class="form-group">
            <label>Member Code</label>
            <p><?= e($member['member_code']) ?></p>
        </div>

        <div class="form-group">
            <label>Full Name</label>
            <p><?= e($member['full_name']) ?></p>
        </div>

        <div class="form-group">
            <label>Email Address</label>
            <p><?= e($member['email'] ?: 'Not provided') ?></p>
        </div>

        <div class="form-group">
            <label>Phone Number</label>
            <p><?= e($member['phone'] ?: 'Not provided') ?></p>
        </div>

        <div class="form-group">
            <label>Address</label>
            <p><?= nl2br(e($member['address'] ?: 'Not provided')) ?></p>
        </div>

        <div class="form-group">
            <label>Joined Date</label>
            <p><?= e($member['joined_date']) ?></p>
        </div>

        <div class="form-group">
            <label>Membership Status</label>
            <?php if ($member['status'] === 'active'): ?>
                <span class="badge badge-ok">Active</span>
            <?php elseif ($member['status'] === 'suspended'): ?>
                <span class="badge badge-danger">Suspended</span>
            <?php else: ?>
                <span class="badge">Expired</span>
            <?php endif; ?>
        </div>

    </div>

    <div style="margin-top: 20px;">
        <a href="<?= BASE_URL ?>/members/edit.php?id=<?= (int) $member['id'] ?>">
            <button type="button">Edit Member</button>
        </a>

        <a href="<?= BASE_URL ?>/members/index.php">
            Back to Members
        </a>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
