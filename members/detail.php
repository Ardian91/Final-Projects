<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.example.php';

require_role(['admin', 'librarian']);

// Days a member stays deactivated before the membership is deleted.
if (!defined('DEACTIVATION_DAYS')) {
    define('DEACTIVATION_DAYS', 30);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Invalid member ID.');
}

// Retrieve member information (plus deletion countdown for deactivated members).
$memberSql = "
    SELECT m.*,
        (m.deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY) AS delete_at,
        (m.deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY <= NOW()) AS is_expired,
        GREATEST(0, CEIL(TIMESTAMPDIFF(
            SECOND, NOW(), m.deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY
        ) / 86400)) AS days_left
    FROM members m
    WHERE m.id = ?
";
$stmt = $pdo->prepare($memberSql);
$stmt->execute([$id]);
$member = $stmt->fetch();

if (!$member) {
    http_response_code(404);
    exit('Member not found.');
}

// Deactivation period is over: the member list page deletes the membership.
if ($member['status'] === 'suspended' && (int) $member['is_expired'] === 1) {
    header('Location: ' . BASE_URL . '/members/index.php');
    exit;
}

// ---- Handle deactivate / reactivate ----------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $error = null;

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid form submission. Please try again.';

    } elseif ($action === 'deactivate') {

        if ($member['status'] === 'suspended') {
            $error = 'This member is already deactivated.';
        }

        // Books still out?
        if ($error === null) {
            $chk = $pdo->prepare(
                "SELECT COUNT(*) FROM loans WHERE member_id = ? AND return_date IS NULL"
            );
            $chk->execute([$id]);
            if ((int) $chk->fetchColumn() > 0) {
                $error = 'This member still has unreturned books. Return them before deactivating.';
            }
        }

        // Unpaid fines?
        if ($error === null) {
            $chk = $pdo->prepare(
                "SELECT COUNT(*) FROM fines f
                 JOIN loans l ON l.id = f.loan_id
                 WHERE l.member_id = ? AND f.status = 'unpaid'"
            );
            $chk->execute([$id]);
            if ((int) $chk->fetchColumn() > 0) {
                $error = 'This member has unpaid fines. Settle or waive them before deactivating.';
            }
        }

        if ($error === null) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "UPDATE members SET status = 'suspended', deactivated_at = NOW() WHERE id = ?"
                )->execute([$id]);

                // Block login for the linked account (if any).
                if ($member['user_id'] !== null) {
                    $pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?")
                        ->execute([$member['user_id']]);
                }

                // Pending reservations are cancelled.
                $pdo->prepare(
                    "UPDATE reservations SET status = 'cancelled'
                     WHERE member_id = ? AND status IN ('pending', 'ready')"
                )->execute([$id]);

                $pdo->commit();

                $_SESSION['success_message'] = 'Member deactivated. The membership will be deleted '
                    . 'automatically after ' . DEACTIVATION_DAYS . ' days unless reactivated.';
                header('Location: ' . BASE_URL . '/members/detail.php?id=' . $id);
                exit;
            } catch (Throwable $ex) {
                $pdo->rollBack();
                $error = 'Unable to deactivate member. Please try again later.';
            }
        }

    } elseif ($action === 'reactivate') {

        if ($member['status'] !== 'suspended') {
            $error = 'This member is not deactivated.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "UPDATE members SET status = 'active', deactivated_at = NULL WHERE id = ?"
                )->execute([$id]);

                if ($member['user_id'] !== null) {
                    $pdo->prepare("UPDATE users SET is_active = 1 WHERE id = ?")
                        ->execute([$member['user_id']]);
                }

                $pdo->commit();

                $_SESSION['success_message'] = 'Member reactivated successfully.';
                header('Location: ' . BASE_URL . '/members/detail.php?id=' . $id);
                exit;
            } catch (Throwable $ex) {
                $pdo->rollBack();
                $error = 'Unable to reactivate member. Please try again later.';
            }
        }

    } else {
        $error = 'Invalid action.';
    }

    if ($error !== null) {
        $_SESSION['error_message'] = $error;
        header('Location: ' . BASE_URL . '/members/detail.php?id=' . $id);
        exit;
    }
}

$pageTitle = 'Member Details';
$activeMenu = 'members';

require __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <h2>Member Details</h2>
    <p>View the complete information of this library member.</p>

    <?php if (!empty($_SESSION['error_message'])): ?>
        <div class="alert-error">
            <?= e($_SESSION['error_message']) ?>
        </div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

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
                <span class="badge badge-danger">Deactivated</span>
            <?php else: ?>
                <span class="badge">Expired</span>
            <?php endif; ?>
        </div>

        <?php if ($member['status'] === 'suspended' && $member['deactivated_at']): ?>
            <div class="form-group">
                <label>Deactivated On</label>
                <p><?= e($member['deactivated_at']) ?></p>
            </div>

            <div class="form-group">
                <label>Scheduled Deletion</label>
                <p>
                    <?= e($member['delete_at']) ?>
                    (<?= (int) $member['days_left'] ?> day(s) left)
                </p>
            </div>
        <?php endif; ?>

    </div>

    <div style="margin-top: 20px; display:flex; gap:10px; align-items:center;">
        <a href="<?= BASE_URL ?>/members/edit.php?id=<?= (int) $member['id'] ?>">
            <button type="button">Edit Member</button>
        </a>

        <?php if ($member['status'] === 'suspended'): ?>
            <form method="POST" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="reactivate">
                <button type="submit">Reactivate Member</button>
            </form>
        <?php else: ?>
            <form method="POST" style="margin:0;"
                  onsubmit="return confirm('Deactivate this member? The membership will be permanently deleted after <?= DEACTIVATION_DAYS ?> days unless reactivated.');">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="deactivate">
                <button type="submit" class="btn-danger">Deactivate Member</button>
            </form>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/members/index.php">
            Back to Members
        </a>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
