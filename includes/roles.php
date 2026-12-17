<?php
/**
 * Role helpers for showing / hiding things (buttons, menu items).
 * Hiding is only for convenience: the real protection is require_role([...])
 * at the top of every page and action file.
 *
 * ROLES
 *   admin      everything, plus: manage members, waive fines, manage staff accounts
 *   librarian  everything else (dashboard, books, loans, reservations, collect fines)
 *   member     only the account/ pages
 */
require_once __DIR__ . '/../config/config.php';

if (!function_exists('user_is_admin')) {
    /** True for admins. While AUTH_REQUIRED is false (development) everyone counts as admin, like require_role(). */
    function user_is_admin(): bool
    {
        if (!AUTH_REQUIRED) {
            return true;
        }
        return ($_SESSION['role'] ?? '') === 'admin';
    }
}
