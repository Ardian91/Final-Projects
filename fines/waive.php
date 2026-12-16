<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fine_functions.php';

// Forgiving a fine is more sensitive than collecting one, so admins only.
require_role(['admin']);

// No page of its own: only handles the "Waive" button.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = waive_fine($pdo, (int) ($_POST['id'] ?? 0));
    flash($result['message'], $result['ok'] ? 'success' : 'error');
}

header('Location: ' . BASE_URL . '/fines/index.php');
exit;
