<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['admin']);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

// Only staff accounts can be edited here.
$stmt = $pdo->prepare("SELECT id, username, role, is_active FROM users WHERE id = ? AND role IN ('admin', 'librarian')");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    flash('Staff account not found.', 'error');
    header('Location: ' . BASE_URL . '/staff/index.php');
    exit;
}

$isSelf = (int) ($_SESSION['user_id'] ?? 0) === (int) $user['id'];
$errors = [];
$role   = $user['role'];
$active = (int) $user['is_active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $role     = $_POST['role'] ?? '';
        $active   = isset($_POST['is_active']) ? 1 : 0;
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        // You cannot demote or disable yourself (you could lock yourself out).
        if ($isSelf) {
            $role   = $user['role'];
            $active = 1;
        }

        if (!in_array($role, ['admin', 'librarian'], true)) {
            $errors[] = 'Choose a valid role.';
        }

        if ($password !== '') {
            if (strlen($password) < 8) {
                $errors[] = 'The new password must be at least 8 characters.';
            } elseif (strlen($password) > 72) {
                $errors[] = 'The new password can be at most 72 characters.';
            } elseif ($password !== $confirm) {
                $errors[] = 'The two passwords do not match.';
            }
        }

        // There must always be at least one active admin left.
        if (!$errors && $user['role'] === 'admin' && (int) $user['is_active'] === 1
            && ($role !== 'admin' || $active === 0)) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id <> ?");
            $q->execute([$user['id']]);
            if ((int) $q->fetchColumn() === 0) {
                $errors[] = 'This is the last active admin, so it cannot be demoted or disabled.';
            }
        }

        if (!$errors) {
            if ($password !== '') {
                $pdo->prepare(
                    "UPDATE users SET role = ?, is_active = ?, password_hash = ? WHERE id = ? AND role IN ('admin', 'librarian')"
                )->execute([$role, $active, password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            } else {
                $pdo->prepare(
                    "UPDATE users SET role = ?, is_active = ? WHERE id = ? AND role IN ('admin', 'librarian')"
                )->execute([$role, $active, $user['id']]);
            }

            flash('Account "' . $user['username'] . '" updated.');
            header('Location: ' . BASE_URL . '/staff/index.php');
            exit;
        }
    }
}

$pageTitle  = 'Edit staff';
$activeMenu = 'staff';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Edit staff account</h1>
    <a class="btn btn-secondary" href="<?= BASE_URL ?>/staff/index.php">Back</a>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<section class="panel form-panel">
    <p class="muted">
        Role and status changes apply the next time this person logs in.
        <?php if ($isSelf): ?>This is your own account, so you can only change your password.<?php endif; ?>
    </p>

    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">

        <div class="form-row">
            <label>Username</label>
            <div><?= e($user['username']) ?></div>
        </div>

        <div class="form-row">
            <label for="role">Role</label>
            <select name="role" id="role" <?= $isSelf ? 'disabled' : '' ?>>
                <option value="librarian" <?= $role === 'librarian' ? 'selected' : '' ?>>Librarian</option>
                <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
        </div>

        <div class="form-row">
            <label style="display:flex; align-items:center; gap:8px; font-weight:400;">
                <input type="checkbox" name="is_active" value="1" style="width:auto;"
                       <?= $active === 1 ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>>
                Account is active (untick to disable login)
            </label>
        </div>

        <div class="form-row">
            <label for="password">New password (leave empty to keep the current one)</label>
            <input type="password" name="password" id="password" autocomplete="new-password">
        </div>

        <div class="form-row">
            <label for="password_confirm">Repeat new password</label>
            <input type="password" name="password_confirm" id="password_confirm" autocomplete="new-password">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn">Save changes</button>
            <a class="btn btn-secondary" href="<?= BASE_URL ?>/staff/index.php">Cancel</a>
        </div>
    </form>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
