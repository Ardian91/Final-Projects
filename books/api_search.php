<?php
/**
 * GET /books/api_search.php?isbn=…
 * Server-side proxy to Open Library. Read-only, staff-only, rate-limited.
 */
require_once __DIR__ . '/_bootstrap.php';
require_role(['admin', 'librarian']);

rate_limit($pdo, 'isbn_lookup_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 20, 60);

$isbn = preg_replace('/[^0-9Xx]/', '', (string)($_GET['isbn'] ?? ''));
if ($isbn === '' || !preg_match('/^(?:\d{9}[\dXx]|\d{13})$/', $isbn)) {
    json_out(['error' => 'Invalid ISBN.'], 400);
}

$url = 'https://openlibrary.org/api/books?bibkeys=ISBN:'
     . rawurlencode($isbn) . '&format=json&jscmd=data';

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_USERAGENT      => 'LibraryManagement/1.0',
]);
$raw  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($raw === false || $code !== 200) {
    json_out(['error' => 'Upstream lookup failed.'], 502);
}

$data = json_decode($raw, true);
$key  = 'ISBN:' . $isbn;
if (!is_array($data) || empty($data[$key])) {
    json_out(['error' => 'No match found for that ISBN.'], 404);
}

$b = $data[$key];
json_out([
    'isbn'      => $isbn,
    'title'     => (string)($b['title'] ?? ''),
    'authors'   => array_map(fn($a) => $a['name'] ?? '', $b['authors'] ?? []),
    'publisher' => (string)($b['publishers'][0]['name'] ?? ''),
    'year'      => (string)($b['publish_date'] ?? ''),
]);
