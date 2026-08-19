<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/functions.php';
session_start();

$user = current_user();
if ($user) {
    log_activity_for_user($user, 'auth_logout', sprintf('کاربر %s از سیستم خارج شد.', $user['full_name'] ?? 'ناشناس'));
}

unset($_SESSION['user']);

header('Location: index.php');
exit;
