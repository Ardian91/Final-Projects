<?php
/**
 * Security helpers used by the Books module (and reusable elsewhere).
 * Does NOT start a session — auth_check.php already does that.
 */

// ---- CSRF ----
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Verify POST token OR X-CSRF-Token header (used by the JSON API). */
function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}

// ---- Input helpers ----
function post_str(string $key, int $max = 255): string
{
    return mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max);
}

function post_int(string $key, ?int $default = null): ?int
{
    $v = $_POST[$key] ?? null;
    if ($v === null || $v === '') return $default;
    return filter_var($v, FILTER_VALIDATE_INT) === false ? $default : (int) $v;
}

/** Accepts empty (optional) or a valid ISBN-10 / ISBN-13. */
function valid_isbn(?string $isbn): bool
{
    if ($isbn === null || $isbn === '') return true;
    $clean = preg_replace('/[\s-]/', '', $isbn);
    return (bool) preg_match('/^(?:\d{9}[\dXx]|\d{13})$/', $clean);
}

// ---- DB-backed rate limiter (table created lazily; schema untouched) ----
function rate_limit(PDO $pdo, string $key, int $maxAttempts, int $windowSec): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rate_limits (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            rl_key  VARCHAR(128) NOT NULL,
            rl_time DATETIME     NOT NULL,
            KEY idx_rl (rl_key, rl_time)
        ) ENGINE=InnoDB
    ");

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM rate_limits
          WHERE rl_key = ? AND rl_time > DATE_SUB(NOW(), INTERVAL ? SECOND)"
    );
    $stmt->execute([$key, $windowSec]);
    if ((int) $stmt->fetchColumn() >= $maxAttempts) {
        http_response_code(429);
        exit('Too many requests. Please slow down.');
    }
    $pdo->prepare("INSERT INTO rate_limits (rl_key) VALUES (?)")->execute([$key]);
}
