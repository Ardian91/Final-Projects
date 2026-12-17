<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// Do NOT include auth_check.php here: it redirects to this page and would loop forever.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const LOGIN_MAX_FAILURES = 5;    // wrong attempts allowed in a row...
const LOGIN_LOCK_SECONDS = 60;   // ...then this page refuses attempts for a minute (basic, per browser session)

// bcrypt hash of a random string. Unknown usernames are checked against it so they
// take as long as real ones (stops "does this username exist?" guessing by timing).
const LOGIN_DUMMY_HASH = '$2y$10$YsiC3m4zisRDfOgJa0MPmekbvT8X7EQems/.BqwZVMD8SScjclKgW';

/** Where each role lands after logging in. */
function landing_url(string $role): string
{
    return BASE_URL . ($role === 'member' ? '/account/index.php' : '/dashboard/index.php');
}

// Already logged in? Skip the form.
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . landing_url($_SESSION['role'] ?? ''));
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username    = trim($_POST['username'] ?? '');
    $password    = (string) ($_POST['password'] ?? '');
    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } elseif ($lockedUntil > time()) {
        $error = 'Too many failed attempts. Please wait ' . ($lockedUntil - time()) . ' seconds.';
    } elseif ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT id, username, password_hash, role, is_active FROM users WHERE username = ?"
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();   // false when the username does not exist

        $passwordOk = password_verify($password, $user['password_hash'] ?? LOGIN_DUMMY_HASH);

        if ($user && $passwordOk) {
            $memberId = null;

            if (!(int) $user['is_active']) {
                $error = 'This account has been disabled. Please contact the librarian.';
            } elseif ($user['role'] === 'member') {
                $m = $pdo->prepare("SELECT id, status FROM members WHERE user_id = ?");
                $m->execute([$user['id']]);
                $member = $m->fetch();
                if ($member && $member['status'] === 'deactivated') {
                    $error = 'This membership has been deactivated. Please contact the librarian.';
                } else {
                    $memberId = $member ? (int) $member['id'] : null;
                }
            }

            if ($error === '') {
                session_regenerate_id(true);   // new session id after login (prevents session fixation)
                $_SESSION['user_id']   = (int) $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['member_id'] = $memberId;
                unset($_SESSION['login_failures'], $_SESSION['login_locked_until']);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));

                header('Location: ' . landing_url($user['role']));
                exit;
            }
        } else {
            $_SESSION['login_failures'] = (int) ($_SESSION['login_failures'] ?? 0) + 1;
            if ($_SESSION['login_failures'] >= LOGIN_MAX_FAILURES) {
                $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECONDS;
                $_SESSION['login_failures']     = 0;
            }
            // Same message for "no such user" and "wrong password".
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Library Management</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>
        .login-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-card { width: 100%; max-width: 380px; margin: 0; }
        .login-card h1 { margin: 0 0 4px; font-size: 22px; }
        .login-card .muted { margin: 0 0 20px; }
        .login-card .btn { width: 100%; padding: 10px; }
    </style>
</head>
<body>
<div class="login-wrap">
    <section class="panel login-card">
        <h1>📚 Library Management</h1>
        <p class="muted">Log in to continue.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

            <div class="form-row">
                <label for="username">Username</label>
                <input type="text" name="username" id="username" value="<?= e($username) ?>"
                       required autofocus autocomplete="username">
            </div>

            <div class="form-row">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" required autocomplete="current-password">
            </div>

            <button type="submit" class="btn">Log in</button>
        </form>
    </section>
</div>
</body>
</html>
