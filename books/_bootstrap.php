<?php
require_once __DIR__ . '/../includes/auth_check.php';   // starts session, sets AUTH_REQUIRED gate
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/flash.php';

/** Staff = admin or librarian. Members get read-only access to /books/. */
function is_staff(): bool
{
    return in_array($_SESSION['role'] ?? '', ['admin', 'librarian'], true);
}

/** JSON response helper with hardened headers. */
function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
