<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');

if (!$isAdmin) {
    flash('شما اجازه دسترسی به این بخش را ندارید.', 'error');
    header('Location: index.php');
    exit;
}

try {
    // An unchecked checkbox simply isn't sent by the browser, so its
    // absence means "off" — same as every other checkbox in this app.
    $enabled = ($_POST['sms_enabled'] ?? '') === '1';
    set_sms_feature_enabled($enabled);

    log_activity_for_user(
        $user,
        'sms_settings_change',
        sprintf(
            'ادمین %s گزینه ارسال پیامک به افراد دعوت‌شده را %s کرد.',
            $user['full_name'],
            $enabled ? 'فعال' : 'غیرفعال'
        ),
        'settings',
        0
    );

    flash($enabled ? 'ارسال پیامک فعال شد.' : 'ارسال پیامک غیرفعال شد.');
} catch (Throwable $e) {
    error_log('admin_sms_settings_action error: ' . $e->getMessage());
    flash('خطایی در ذخیره تنظیمات رخ داد.', 'error');
}

header('Location: index.php');
exit;
