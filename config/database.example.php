<?php
/**
 * Copy this file to config/database.php and put your own MySQL details.
 * database.php is in .gitignore, so your password is never pushed to Git.
 */
$dbHost = '127.0.0.1';
$dbName = 'library';
$dbUser = 'root';
$dbPass = '';          // XAMPP default is empty; MySQL installer = the password you set

try {
    $pdo = new PDO(
        "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $ex) {
    http_response_code(500);
    exit('Database connection failed: ' . htmlspecialchars($ex->getMessage()));
}
