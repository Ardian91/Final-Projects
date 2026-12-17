<?php
/**
 * Guard for the member area (account/). Use at the top of every account/ page:
 *   require_once __DIR__ . '/../includes/member_auth.php';
 *   $member = require_member($pdo);
 *
 * Always requires a login (even while AUTH_REQUIRED is false) and returns the
 * member profile linked to the logged-in user. Every account/ query must use
 * $member['id'] from here - NEVER an id coming from the URL or a form.
 */
require_once __DIR__ . '/auth_check.php';

function require_member(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }

    $stmt = $pdo->prepare("SELECT id, member_code, full_name, status FROM members WHERE user_id = ?");
    $stmt->execute([(int) $_SESSION['user_id']]);
    $member = $stmt->fetch();

    if (!$member) {
        http_response_code(403);
        exit('This area is for library members. Staff can use the <a href="' . BASE_URL . '/dashboard/index.php">dashboard</a>.');
    }
    if ($member['status'] === 'deactivated') {
        http_response_code(403);
        exit('This membership has been deactivated. Please contact the librarian.');
    }

    return $member;
}
