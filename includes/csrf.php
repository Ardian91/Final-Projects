<?php
/**
 * Form token against "cross-site request forgery" (another website making an
 * admin's browser send a form). Used by the staff/ pages.
 *   in the form:   <?= csrf_field() ?>
 *   when saving:   if (!csrf_valid()) { ...refuse... }
 */
require_once __DIR__ . '/../config/config.php';

function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_form'])) {
        $_SESSION['csrf_form'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_form'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''));
}
