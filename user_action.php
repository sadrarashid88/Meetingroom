<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');
$adminRoom = admin_room($user);

if (!$isAdmin) {
    flash('شما اجازه دسترسی به این بخش را ندارید.', 'error');
    header('Location: index.php');
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$targetId = (int) ($_POST['user_id'] ?? 0);

try {
    if ($targetId <= 0) {
        throw new RuntimeException('کاربر انتخاب‌شده معتبر نیست.');
    }

    if ($user['id'] !== null && $targetId === (int) $user['id']) {
        throw new RuntimeException('امکان انجام این عملیات روی حساب خودتان وجود ندارد.');
    }

    $targetStmt = db()->prepare('SELECT username, role, room FROM users WHERE id = ?');
    $targetStmt->execute([$targetId]);
    $targetRow = $targetStmt->fetch();
    $targetLabel = $targetRow !== false ? $targetRow['username'] : ('کاربر #' . $targetId);

    // A room-scoped admin can only manage OTHER admins from their own
    // room; ordinary users (role='user') remain visible/manageable by any
    // admin regardless of room. This mirrors visible_users_for_room() in
    // index.php so the UI hiding these targets is backed by a real check
    // here too, not just left to what buttons happen to be rendered.
    $targetIsOtherRoomAdmin = $targetRow
        && $targetRow['role'] === 'admin'
        && $adminRoom !== null
        && ($targetRow['room'] ?? null) !== $adminRoom;

    if ($targetIsOtherRoomAdmin && in_array($action, ['demote', 'delete'], true)) {
        throw new RuntimeException('شما فقط اجازه مدیریت ادمین‌های سالن خودتان را دارید.');
    }

    if ($action === 'approve_signup') {
        $stmt = db()->prepare(
            "UPDATE users SET status = 'approved' WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$targetId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('این درخواست ثبت‌نام پیدا نشد یا قبلا بررسی شده است.');
        }

        log_activity_for_user(
            $user,
            'user_approve_signup',
            sprintf('ادمین %s ثبت‌نام کاربر «%s» را تایید کرد.', $user['full_name'], $targetLabel),
            'user',
            $targetId
        );

        flash('ثبت‌نام کاربر تایید شد. کاربر اکنون می‌تواند وارد سیستم شود.');
    } elseif ($action === 'reject_signup') {
        $stmt = db()->prepare(
            "UPDATE users SET status = 'rejected' WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$targetId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('این درخواست ثبت‌نام پیدا نشد یا قبلا بررسی شده است.');
        }

        log_activity_for_user(
            $user,
            'user_reject_signup',
            sprintf('ادمین %s ثبت‌نام کاربر «%s» را رد کرد.', $user['full_name'], $targetLabel),
            'user',
            $targetId
        );

        flash('ثبت‌نام این کاربر رد شد.');
    } elseif ($action === 'promote') {
        $targetRoom = $adminRoom ?? (string) ($_POST['room'] ?? '');
        if (!isset(ROOMS[$targetRoom])) {
            throw new RuntimeException('برای ارتقا به ادمین باید یک سالن مشخص کنید.');
        }

        $stmt = db()->prepare(
            "UPDATE users SET role = 'admin', room = ? WHERE id = ? AND role != 'admin'"
        );
        $stmt->execute([$targetRoom, $targetId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('کاربر مورد نظر پیدا نشد یا قبلا ادمین بوده است.');
        }

        // From this point on, that user's own username/password logs them
        // straight in with role=admin and this room, so `current_user()`/
        // `admin_room()` in index.php grant them admin access scoped to
        // exactly this room — no extra wiring needed beyond this update.
        log_activity_for_user(
            $user,
            'user_promote',
            sprintf(
                'ادمین %s کاربر «%s» را به ادمین %s ارتقا داد.',
                $user['full_name'],
                $targetLabel,
                room_label($targetRoom)
            ),
            'user',
            $targetId
        );

        flash(sprintf('کاربر با موفقیت به ادمین %s ارتقا یافت.', room_label($targetRoom)));
    } elseif ($action === 'demote') {
        $stmt = db()->prepare(
            "UPDATE users SET role = 'user', room = NULL WHERE id = ? AND role = 'admin'"
        );
        $stmt->execute([$targetId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('کاربر مورد نظر پیدا نشد یا ادمین نیست.');
        }

        // From this point on, that user's own username/password no longer
        // grants admin access — `$isAdmin` in index.php is based purely on
        // the current `role` value, so the change takes effect immediately.
        log_activity_for_user(
            $user,
            'user_demote',
            sprintf(
                'ادمین %s دسترسی ادمین کاربر «%s» را لغو کرد.',
                $user['full_name'],
                $targetLabel
            ),
            'user',
            $targetId
        );

        flash('دسترسی ادمین این کاربر لغو شد.');
    } elseif ($action === 'delete') {
        $stmt = db()->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$targetId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('کاربر مورد نظر پیدا نشد.');
        }

        log_activity_for_user(
            $user,
            'user_delete',
            sprintf('ادمین %s کاربر «%s» را حذف کرد.', $user['full_name'], $targetLabel),
            'user',
            $targetId
        );

        flash('کاربر با موفقیت حذف شد.');
    } else {
        throw new RuntimeException('عملیات نامعتبر است.');
    }
} catch (RuntimeException $e) {
    flash($e->getMessage(), 'error');
} catch (Throwable $e) {
    flash('خطایی رخ داد. دوباره تلاش کنید.', 'error');
}

header('Location: index.php');
exit;
