<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../ldap_auth.php';
session_start();

$username = trim((string) ($_POST['username'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

// Fixed admin account (روابط عمومی). This does NOT go through signup or
// the `users` table at all — entering these exact credentials logs the
// person straight in as the admin, no registration needed.
//
// Note: base64 is an encoding, not encryption — anyone who can read this
// file can decode it in one line (base64_decode()). It only keeps the
// credentials from being visible as plain text at a glance in the source.
const ADMIN_USERNAME_B64 = 'UmF2YWJldE8=';
const ADMIN_PASSWORD_B64 = 'UmF2YWJldE9AMjQ0Mg==';
$adminUsername = base64_decode(ADMIN_USERNAME_B64);
$adminPassword = base64_decode(ADMIN_PASSWORD_B64);

// Second fixed admin account, for the "اتاق جلسات مدیر عامل محترم" room. Same
// deal as the روابط عمومی account above — not a row in `users`, full
// admin access to everything (both rooms), just a separate pair of
// credentials so it can be handed to a different person/office without
// sharing the روابط عمومی login.
const ADMIN2_USERNAME_B64 = 'TW9kaXJBbWVsTw==';
const ADMIN2_PASSWORD_B64 = 'TW9kaXJBbWVsT0AyNDQz';
$admin2Username = base64_decode(ADMIN2_USERNAME_B64);
$admin2Password = base64_decode(ADMIN2_PASSWORD_B64);

if ($username === '' || $password === '') {
    $_SESSION['login_error'] = 'نام کاربری و رمز عبور را وارد کنید.';
    header('Location: login.php');
    exit;
}

$lockoutSeconds = get_login_lockout_seconds($username);
if ($lockoutSeconds !== null) {
    $_SESSION['login_error'] = sprintf(
        'به دلیل وارد کردن اشتباه رمز عبور، ورود تا %d دقیقه دیگر امکان‌پذیر نیست.',
        (int) ceil($lockoutSeconds / 60)
    );
    header('Location: login.php');
    exit;
}

if (hash_equals($adminUsername, $username) && hash_equals($adminPassword, $password)) {
    clear_login_attempts($username);

    $_SESSION['user'] = [
        'id'        => null, // not a real row in `users`
        'full_name' => 'روابط عمومی',
        'role'      => 'admin',
        'room'      => 'general', // scoped to سالن اجتماعات only
    ];

    log_activity(null, 'روابط عمومی', 'admin', 'auth_login', 'ادمین روابط عمومی وارد سیستم شد.');

    flash('خوش آمدید ادمین روابط عمومی!');

    header('Location: ../index.php');
    exit;
}

if (hash_equals($admin2Username, $username) && hash_equals($admin2Password, $password)) {
    clear_login_attempts($username);

    $_SESSION['user'] = [
        'id'        => null, // not a real row in `users`
        'full_name' => 'دفتر مدیرعامل',
        'role'      => 'admin',
        'room'      => 'ceo', // scoped to اتاق جلسات مدیر عامل محترم only
    ];

    log_activity(null, 'دفتر مدیرعامل', 'admin', 'auth_login', 'ادمین دفتر مدیرعامل وارد سیستم شد.');

    flash('خوش آمدید ادمین دفتر مدیرعامل!');

    header('Location: ../index.php');
    exit;
}

// Try Active Directory first — this is the real authentication check for
// everyone except the hardcoded admin bypass above. $adUnavailable only
// becomes true if AD itself couldn't be reached/queried (not for a wrong
// password), so the local `users` table can still serve as a fallback
// during an AD outage or for any legacy local accounts not yet migrated.
$ldapUser = null;
$adUnavailable = false;

try {
    $ldapUser = ldap_authenticate($username, $password);
} catch (LdapAuthException $e) {
    $adUnavailable = true;
    error_log('LDAP auth error: ' . $e->getMessage());
} catch (Throwable $e) {
    // Anything unexpected talking to AD (e.g. the PHP ldap extension isn't
    // installed, so ldap_connect() itself is undefined) should also fall
    // back to the local table rather than crash the login page outright.
    $adUnavailable = true;
    error_log('LDAP auth unexpected error: ' . $e->getMessage());
}

if ($ldapUser !== null) {
    try {
        $localUser = sync_ldap_user($ldapUser);
        clear_login_attempts($username);

        $_SESSION['user'] = [
            'id'        => $localUser['id'],
            'full_name' => $ldapUser['full_name'],
            'role'      => $localUser['role'],
            'room'      => $localUser['room'],
            'photo'     => $ldapUser['photo'] ?? null,
        ];

        log_activity(
            $localUser['id'],
            $ldapUser['full_name'],
            $localUser['role'],
            'auth_login',
            sprintf('کاربر %s (%s) از طریق Active Directory وارد سیستم شد.', $ldapUser['full_name'], role_label($localUser['role']))
        );

        flash('خوش آمدید!');

        $target = $localUser['role'] === 'admin' ? '../index.php' : '../select-room.php';
        header('Location: ' . $target);
        exit;
    } catch (Throwable $e) {
        // AD accepted the credentials but something failed while syncing
        // the local user row (DB down, schema issue, etc.) — don't crash
        // with a raw error page after the person just typed a correct
        // password; log it and show a generic message instead.
        error_log('login_action sync error: ' . $e->getMessage());
        $_SESSION['login_error'] = 'خطایی در ورود به سیستم رخ داد. لطفا دوباره تلاش کنید.';
        header('Location: login.php');
        exit;
    }
}

if (!$adUnavailable) {
    // AD was reachable and explicitly rejected these credentials — do not
    // fall back to the local table in this case, otherwise a disabled AD
    // account with a leftover local row would still be able to log in.
    $justLocked = register_failed_login($username);

    $_SESSION['login_error'] = $justLocked
        ? sprintf(
            'رمز عبور را %d بار اشتباه وارد کردید. ورود به مدت %d دقیقه قفل شد.',
            LOGIN_MAX_ATTEMPTS,
            (int) (LOGIN_LOCKOUT_SECONDS / 60)
        )
        : 'نام کاربری یا رمز عبور اشتباه است.';

    header('Location: login.php');
    exit;
}

// AD was unreachable — fall back to the local `users` table so the app
// doesn't lock everyone out during an AD outage. Remove this whole block
// once every account has fully migrated to AD, if you'd rather fail
// closed instead.
try {
    $stmt = db()->prepare('SELECT id, username, password, role, room, status FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
} catch (Throwable $e) {
    // Both AD and the local DB are unavailable — nothing left to check
    // credentials against. Log it and show a clear message instead of a
    // raw PHP error page.
    error_log('login_action local DB error: ' . $e->getMessage());
    $_SESSION['login_error'] = 'سرور Active Directory و پایگاه‌داده محلی هر دو در دسترس نیستند. لطفا بعدا دوباره تلاش کنید.';
    header('Location: login.php');
    exit;
}

if (!$user || !password_verify($password, $user['password'])) {
    $justLocked = register_failed_login($username);

    $_SESSION['login_error'] = $justLocked
        ? sprintf(
            'رمز عبور را %d بار اشتباه وارد کردید. ورود به مدت %d دقیقه قفل شد.',
            LOGIN_MAX_ATTEMPTS,
            (int) (LOGIN_LOCKOUT_SECONDS / 60)
        )
        : 'سرور Active Directory در دسترس نیست و حساب محلی معتبری هم یافت نشد.';

    header('Location: login.php');
    exit;
}

// Credentials are correct — but a sign-up still waiting on (or turned down
// by) the admin is not allowed to open a session yet, even in the AD-down
// local fallback.
if ($user['status'] === 'pending') {
    clear_login_attempts($username);
    $_SESSION['login_error'] = 'ثبت نام شما هنوز توسط ادمین تایید نشده است. لطفا منتظر بمانید.';
    header('Location: login.php');
    exit;
}

if ($user['status'] === 'rejected') {
    clear_login_attempts($username);
    $_SESSION['login_error'] = 'درخواست ثبت نام شما توسط ادمین رد شده است.';
    header('Location: login.php');
    exit;
}

try {
    clear_login_attempts($username);

    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'full_name' => $user['username'],
        'role'      => $user['role'],
        'room'      => $user['room'],
    ];

    log_activity(
        (int) $user['id'],
        $user['username'],
        $user['role'],
        'auth_login',
        sprintf('کاربر %s (%s) وارد سیستم شد (حساب محلی، AD در دسترس نبود).', $user['username'], role_label($user['role']))
    );

    flash('خوش آمدید! (حالت اضطراری - بدون AD)');

    $target = $user['role'] === 'admin' ? '../index.php' : '../select-room.php';
    header('Location: ' . $target);
    exit;
} catch (Throwable $e) {
    error_log('login_action local session error: ' . $e->getMessage());
    $_SESSION['login_error'] = 'خطایی در ورود به سیستم رخ داد. لطفا دوباره تلاش کنید.';
    header('Location: login.php');
    exit;
}
