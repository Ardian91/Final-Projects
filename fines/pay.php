<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fine_functions.php';

require_role(['admin', 'librarian']);

// No page of its own: only handles the "Mark paid" button.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = mark_fine_paid($pdo, (int) ($_POST['id'] ?? 0));
    flash($result['message'], $result['ok'] ? 'success' : 'error');
}

header('Location: ' . BASE_URL . '/fines/index.php');
exit;
