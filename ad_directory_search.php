<?php
declare(strict_types=1);

// AJAX endpoint used by the "افراد دعوت‌شده به جلسه" field on the
// reservation form: given a few typed characters, returns matching people
// from the office's Active Directory (سازمان) so the person can pick the
// real account instead of typing a free-text name. Requires an active
// login — the directory is not searchable by an anonymous visitor.

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ldap_auth.php';

header('Content-Type: application/json; charset=utf-8');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$query = trim((string) ($_GET['q'] ?? ''));

try {
    $matches = ldap_search_directory_users($query);
} catch (Throwable $e) {
    // Directory unreachable/misconfigured — degrade to an empty result
    // rather than a 500, so the form's free-text fallback keeps working.
    error_log('ad_directory_search error: ' . $e->getMessage());
    $matches = [];
}

echo json_encode($matches, JSON_UNESCAPED_UNICODE);
