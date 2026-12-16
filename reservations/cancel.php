<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reservation_functions.php';

require_role(['admin', 'librarian']);

// This file has no page of its own: it only handles the Cancel button.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = cancel_reservation($pdo, (int) ($_POST['id'] ?? 0));
    flash($result['message'], $result['ok'] ? 'success' : 'error');
}

header('Location: ' . BASE_URL . '/reservations/index.php');
exit;
