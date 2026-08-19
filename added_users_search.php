<?php
declare(strict_types=1);

// AJAX endpoint used by the "افراد دعوت‌شده به جلسه" field on the
// reservation form: given a few typed characters, returns matching names
// from `added_users` — the local directory built up from names people
// have typed into this same field on past reservations — so a name typed
// once can be picked again instead of retyped. Requires an active login,
// same as ad_directory_search.php.

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$query = trim((string) ($_GET['q'] ?? ''));

echo json_encode(search_added_users($query), JSON_UNESCAPED_UNICODE);
