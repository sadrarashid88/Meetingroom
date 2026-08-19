<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../functions.php';
session_start();

$username       = trim((string) ($_POST['username'] ?? ''));
$password       = (string) ($_POST['password'] ?? '');
$repeatPassword = (string) ($_POST['repeat_password'] ?? '');
$role           = 'user';

if ($username === '' || $password === '' || $repeatPassword === '') {
    $_SESSION['signup_error'] = 'لطفا همه فیلدها را پر کنید.';
    header('Location: SignUp.php');
    exit;
}

if ($password !== $repeatPassword) {
    $_SESSION['signup_error'] = 'رمز عبور و تکرار آن یکسان نیستند.';
    header('Location: SignUp.php');
    exit;
}

if (mb_strlen($password) < 6) {
    $_SESSION['signup_error'] = 'رمز عبور باید حداقل ۶ کاراکتر باشد.';
    header('Location: SignUp.php');
    exit;
}

try {
    $existingStmt = db()->prepare('SELECT id FROM users WHERE username = ?');
    $existingStmt->execute([$username]);

    if ($existingStmt->fetch()) {
        $_SESSION['signup_error'] = 'این نام کاربری قبلا استفاده شده است.';
        header('Location: SignUp.php');
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = db()->prepare(
        "INSERT INTO users (username, password, role, status) VALUES (?, ?, ?, 'pending')"
    );
    $stmt->execute([$username, $hash, $role]);

    $newUserId = (int) db()->lastInsertId();

    // The new account starts as 'pending', so no session is opened here — the
    // person can't log in until an admin approves the request on the main
    // dashboard (or is told it was rejected).
    log_activity(
        $newUserId,
        $username,
        $role,
        'auth_signup',
        sprintf('کاربر جدید %s (%s) ثبت نام کرد و در انتظار تایید ادمین است.', $username, role_label($role)),
        'user',
        $newUserId
    );

    flash('ثبت نام شما با موفقیت انجام شد. حساب شما پس از تایید ادمین فعال خواهد شد.');

    header('Location: ../Responsive-Login-Form-master/login.php');
    exit;
} catch (Throwable $e) {
    // Unexpected system error (DB unreachable, duplicate-username race,
    // schema not migrated, etc.) — don't crash with a raw PHP error page;
    // log it and send the user back to the sign-up form with a clear
    // Persian message instead.
    error_log('signup_action error: ' . $e->getMessage());
    $_SESSION['signup_error'] = 'خطایی در ثبت نام رخ داد. لطفا دوباره تلاش کنید.';
    header('Location: SignUp.php');
    exit;
}
