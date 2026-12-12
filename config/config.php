<?php
/**
 * Shared app settings. Everyone on the team edits their OWN values locally.
 */

// URL path to this project, as seen in the browser.
// XAMPP: project in htdocs/library-management  ->  '/library-management'
define('BASE_URL', '/library-management');

// Turn this to true once auth/login.php is finished.
// While false, protected pages open without logging in (development only).
define('AUTH_REQUIRED', false);

// Short helper to safely print text in HTML (prevents XSS). Usage: echo e($value);
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
