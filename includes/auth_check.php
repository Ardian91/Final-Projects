<?php
/**
 * Put this at the top of every protected page:
 *   require_once __DIR__ . '/../includes/auth_check.php';
 *
 * auth/login.php must set these session keys after a successful login:
 *   $_SESSION['user_id'], $_SESSION['username'], $_SESSION['role']
 */
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (AUTH_REQUIRED && empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

/** Allow only some roles on a page, e.g. require_role(['admin', 'librarian']); */
function require_role(array $roles): void
{
    if (!AUTH_REQUIRED) {
        return;
    }
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('Access denied.');
    }
}
