<?php
/**
 * One-time messages shown after a redirect (e.g. "Reservation created").
 *   flash('Saved.');                    // before redirecting
 *   flash('Something failed.', 'error'); // types: success | error | warning
 *   flash_render();                      // inside the next page body, prints and clears it
 */
require_once __DIR__ . '/../config/config.php';

if (!function_exists('flash')) {
    /** Store a one-time message to show on the next page. $type: success | error | warning */
    function flash(string $message, string $type = 'success'): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    }

    /** Print the stored message (if any) and clear it. Call once inside the page body. */
    function flash_render(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['flash'])) {
            return;
        }
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
}
