<?php
declare(strict_types=1);

// AJAX endpoint used by the "افراد دعوت‌شده به جلسه" field on the
// reservation form: given a few typed characters, returns matching
// employees (نام + شماره موبایل) from the SQL Server view configured in
// sqlserver_config.php (EMPLOYEE_VIEW_NAME / EMPLOYEE_NAME_COLUMN /
// EMPLOYEE_MOBILE_COLUMN), so picking a name automatically carries its
// phone number along for SMS. Requires an active login, same as
// ad_directory_search.php / added_users_search.php.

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

if ($query === '') {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // EMPLOYEE_* come from sqlserver_config.php (constants the site admin
    // sets, not user input), so building the SQL string with them is safe —
    // only the search term itself goes through a bound parameter.
    $sql = sprintf(
        'SELECT TOP 10 [%s] AS full_name, [%s] AS mobile FROM %s WHERE [%s] LIKE ? ORDER BY [%s]',
        EMPLOYEE_NAME_COLUMN,
        EMPLOYEE_MOBILE_COLUMN,
        EMPLOYEE_VIEW_NAME,
        EMPLOYEE_NAME_COLUMN,
        EMPLOYEE_NAME_COLUMN
    );

    $stmt = db_sqlserver()->prepare($sql);
    $stmt->execute(['%' . $query . '%']);
    $rows = $stmt->fetchAll();

    $result = array_map(static function (array $row): array {
        return [
            'full_name' => (string) ($row['full_name'] ?? ''),
            'mobile' => $row['mobile'] !== null ? (string) $row['mobile'] : '',
        ];
    }, $rows);

    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // SQL Server unreachable/misconfigured — degrade to an empty result
    // rather than a 500, so the form's local/free-text fallback keeps working.
    error_log('employee_directory_search error: ' . $e->getMessage());
    echo json_encode([], JSON_UNESCAPED_UNICODE);
}
