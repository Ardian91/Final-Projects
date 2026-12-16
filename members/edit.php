<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.example.php'; # change later!

require_role(['admin', 'librarian']);

// Days a member stays deactivated before the membership is deleted.
if (!defined('DEACTIVATION_DAYS')) {
    define('DEACTIVATION_DAYS', 30);
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Invalid member ID.');
}

// Retrieve the existing member.
$stmt = $pdo->prepare("
    SELECT m.*,
        (m.deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY <= NOW()) AS is_expired
    FROM members m
    WHERE m.id = ?
");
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

$pageTitle = 'Edit Member';
$activeMenu = 'members';

$fullName = $member['full_name'];
$email = $member['email'] ?? '';
$phone = $member['phone'] ?? '';
$address = $member['address'] ?? '';
$status = $member['status'];

$errors = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    // Deactivated members are managed via the Deactivate/Reactivate buttons
    // on the details page, so their status cannot be changed here.
    $status = $member['status'] === 'suspended'
        ? 'suspended'
        : ($_POST['status'] ?? '');

    // Validate CSRF token.
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    // Validate full name.
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    } elseif (strlen($fullName) > 100) {
        $errors[] = 'Full name must not exceed 100 characters.';
    }

    // Validate email.
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email must not exceed 100 characters.';
    }

    // Validate phone and address.
    if (strlen($phone) > 20) {
        $errors[] = 'Phone number must not exceed 20 characters.';
    }

    if (strlen($address) > 255) {
        $errors[] = 'Address must not exceed 255 characters.';
    }

    // Validate membership status.
    // 'suspended' (deactivated) is only set via the Deactivate button.
    $allowedStatuses = $member['status'] === 'suspended'
        ? ['suspended']
        : ['active', 'expired'];

    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Invalid membership status.';
    }

    // Check whether another member already uses this email.
    if (empty($errors) && $email !== '') {
        $checkEmail = $pdo->prepare(
            "SELECT id FROM members WHERE email = ? AND id != ?"
        );
        $checkEmail->execute([$email, $id]);

        if ($checkEmail->fetch()) {
            $errors[] = 'This email address is already registered.';
        }
    }

    // Update member information.
    if (empty($errors)) {
        try {
            $sql = "
                UPDATE members
                SET full_name = ?,
                    email = ?,
                    phone = ?,
                    address = ?,
                    status = ?
                WHERE id = ?
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $fullName,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $address !== '' ? $address : null,
                $status,
                $id
            ]);

            $_SESSION['success_message'] =
                'Member information updated successfully.';

            header('Location: ' . BASE_URL . '/members/detail.php?id=' . $id);
            exit;

        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'This email address is already registered.';
            } else {
                $errors[] = 'Unable to update member. Please try again later.';
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <h2>Edit Member</h2>
    <p>Update the member's information below.</p>

    <?php if (!empty($errors)): ?>
        <div class="badge badge-danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">
            <label>Member Code</label>
            <input
                type="text"
                value="<?= e($member['member_code']) ?>"
                disabled
            >
        </div>

        <div class="form-group">
            <label for="full_name">Full Name</label>
            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="100"
                value="<?= e($fullName) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="email">Email</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="100"
                value="<?= e($email) ?>"
            >
        </div>

        <div class="form-group">
            <label for="phone">Phone Number</label>
            <input
                type="text"
                id="phone"
                name="phone"
                maxlength="20"
                value="<?= e($phone) ?>"
            >
        </div>

        <div class="form-group">
            <label for="address">Address</label>
            <textarea
                id="address"
                name="address"
                rows="4"
                maxlength="255"
            ><?= e($address) ?></textarea>
        </div>

        <div class="form-group">
            <label for="status">Membership Status</label>
            <?php if ($member['status'] === 'suspended'): ?>
                <input type="text" value="Deactivated" disabled>
                <small>Use "Reactivate Member" on the details page to change this.</small>
            <?php else: ?>
                <select id="status" name="status" required>
                    <option value="active"
                        <?= $status === 'active' ? 'selected' : '' ?>>
                        Active
                    </option>

                    <option value="expired"
                        <?= $status === 'expired' ? 'selected' : '' ?>>
                        Expired
                    </option>
                </select>
            <?php endif; ?>
        </div>

        <button type="submit">Save Changes</button>

        <a href="<?= BASE_URL ?>/members/detail.php?id=<?= (int) $id ?>">
            Cancel
        </a>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
