<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['admin']);

$errors   = [];
$username = '';
$role     = 'librarian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $role     = $_POST['role'] ?? '';
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $errors[] = 'Username must be 3-50 characters: letters, numbers, dot, dash or underscore.';
        }
        if (!in_array($role, ['admin', 'librarian'], true)) {
            $errors[] = 'Choose a valid role.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        } elseif (strlen($password) > 72) {
            $errors[] = 'Password can be at most 72 characters.';
        } elseif ($password !== $confirm) {
            $errors[] = 'The two passwords do not match.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'That username is already taken.';
            }
        }

        if (!$errors) {
            try {
                $pdo->prepare(
                    "INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, ?, 1)"
                )->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role]);

                flash('Staff account "' . $username . '" created.');
                header('Location: ' . BASE_URL . '/staff/index.php');
                exit;
            } catch (PDOException $ex) {
                $errors[] = ($ex->getCode() === '23000')
                    ? 'That username is already taken.'
                    : 'Could not create the account. Please try again.';
            }
        }
    }
}

$pageTitle  = 'Add staff';
$activeMenu = 'staff';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Add staff account</h1>
    <a class="btn btn-secondary" href="<?= BASE_URL ?>/staff/index.php">Back</a>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<section class="panel form-panel">
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>

        <div class="form-row">
            <label for="username">Username</label>
            <input type="text" name="username" id="username" value="<?= e($username) ?>" required maxlength="50">
        </div>

        <div class="form-row">
            <label for="role">Role</label>
            <select name="role" id="role">
                <option value="librarian" <?= $role === 'librarian' ? 'selected' : '' ?>>Librarian</option>
                <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
        </div>

        <div class="form-row">
            <label for="password">Password (at least 8 characters)</label>
            <input type="password" name="password" id="password" required autocomplete="new-password">
        </div>

        <div class="form-row">
            <label for="password_confirm">Repeat password</label>
            <input type="password" name="password_confirm" id="password_confirm" required autocomplete="new-password">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn">Create account</button>
            <a class="btn btn-secondary" href="<?= BASE_URL ?>/staff/index.php">Cancel</a>
        </div>
    </form>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
