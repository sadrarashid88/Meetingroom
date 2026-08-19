<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$week = (int) ($_POST['week'] ?? 0);
$redirect = 'Location: index.php?week=' . $week . '#comments';
$user = current_user();

try {
    if (!$user) {
        throw new RuntimeException('برای ثبت نظر ابتدا باید وارد سیستم شوید.');
    }

    $content = trim((string) ($_POST['content'] ?? ''));

    if ($content === '') {
        throw new RuntimeException('متن نظر نمی‌تواند خالی باشد.');
    }

    if (mb_strlen($content) > 500) {
        throw new RuntimeException('متن نظر بیش از حد طولانی است.');
    }

    $stmt = db()->prepare(
        'INSERT INTO comments (user_id, user_full_name, content) VALUES (?, ?, ?)'
    );
    $stmt->execute([$user['id'], $user['full_name'], $content]);
    $newCommentId = (int) db()->lastInsertId();

    log_activity_for_user(
        $user,
        'comment_create',
        sprintf('کاربر %s یک نظر جدید ثبت کرد.', $user['full_name']),
        'comment',
        $newCommentId
    );

    flash('نظر شما با موفقیت ثبت شد.');
} catch (RuntimeException $e) {
    // Intentional, user-facing validation messages.
    flash($e->getMessage(), 'error');
} catch (Throwable $e) {
    // Unexpected system error (DB down, missing table, etc.) — never show
    // the raw message to the user, just log it and show a generic error.
    error_log('comment_action error: ' . $e->getMessage());
    flash('خطایی در ثبت نظر رخ داد. لطفا دوباره تلاش کنید.', 'error');
}

header($redirect);
exit;
