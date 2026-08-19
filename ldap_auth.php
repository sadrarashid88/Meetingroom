<?php
declare(strict_types=1);

require_once __DIR__ . '/ldap_config.php';

// Thrown only for genuine connection/protocol problems talking to AD
// (server unreachable, service account misconfigured, etc.) — never for
// an ordinary wrong username/password, which is reported by returning
// null instead so callers can tell the two situations apart.
class LdapAuthException extends RuntimeException
{
}

// Opens a fresh LDAP connection/handle to the configured domain
// controller and applies the options AD expects (protocol v3, no
// automatic referral chasing). Does not bind yet.
function ldap_connect_ad()
{
    $uri = (LDAP_USE_LDAPS ? 'ldaps://' : 'ldap://') . LDAP_HOST . ':' . LDAP_PORT;
    $conn = ldap_connect($uri);

    if ($conn === false) {
        throw new LdapAuthException('اتصال به سرور Active Directory برقرار نشد.');
    }

    ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);

    if (LDAP_USE_STARTTLS) {
        if (!ldap_start_tls($conn)) {
            throw new LdapAuthException('برقراری StartTLS با سرور Active Directory ناموفق بود.');
        }
    }

    return $conn;
}

// LDAP result code for "invalid credentials" (RFC 4511) — the ONLY case
// that should be treated as a real wrong-username-or-password rejection.
// Every other ldap_bind() failure (server unreachable, timeout, wrong
// host, TLS problem, etc.) gets the SAME plain "false" return value from
// ldap_bind() as a wrong password does, so without checking the actual
// error code there is no way to tell "AD said no" apart from "AD was
// never reached at all" — and treating a connection failure as a wrong
// password is exactly what breaks login whenever ldap_config.php isn't
// pointed at a real, reachable domain controller yet.
const LDAP_ERR_INVALID_CREDENTIALS = 49;

// Tries to bind (i.e. actually log in) as $userPrincipal with $password.
// Returns true only on a real successful bind, false only when AD itself
// was reached and rejected the credentials. Throws LdapAuthException for
// any other failure (server unreachable, timeout, misconfigured host,
// etc.) so the caller can fall back instead of reporting "wrong password".
function ldap_try_bind($conn, string $userPrincipal, string $password): bool
{
    if ($password === '') {
        return false;
    }

    // @ suppresses the PHP warning ldap_bind() raises on any failure; the
    // return value + error code are checked instead.
    $bound = @ldap_bind($conn, $userPrincipal, $password);

    if ($bound) {
        return true;
    }

    $errno = ldap_errno($conn);

    if ($errno === LDAP_ERR_INVALID_CREDENTIALS) {
        return false;
    }

    throw new LdapAuthException(
        sprintf('اتصال یا احراز هویت با سرور Active Directory ناموفق بود (کد %d: %s).', $errno, ldap_error($conn))
    );
}

// Full login flow against Active Directory:
//
//   1. Bind as the user themselves using the password they typed in the
//      login form — this IS the authentication check. AD rejects the bind
//      if the password is wrong, expired, or the account is disabled.
//   2. On success, open a second connection and bind as the read-only
//      service account to search the directory for that user's display
//      name and group memberships (a user generally can't read
//      "memberOf" of arbitrary depth about themselves without a second,
//      privileged-enough lookup in many AD setups, so a dedicated service
//      account keeps this simple and predictable).
//   3. Role is NOT decided here. AD only proves who the person is; the
//      new account is created locally with role='user' (see
//      sync_ldap_user()) and from then on the app's own admins are the
//      only ones who can promote/demote it, via user_action.php's
//      promote/demote actions. No AD admin group is consulted.
//
// Returns ['username' => ..., 'full_name' => ..., 'role' => ...] on
// success, or null for a plain wrong-username-or-password case. Throws
// LdapAuthException if AD itself could not be reached or queried, so the
// caller can distinguish "bad credentials" from "AD is down".
function ldap_authenticate(string $username, string $password): ?array
{
    $username = trim($username);

    // Accept either "jdoe" or "jdoe@company.local" typed into the login
    // form and normalize to the User Principal Name AD expects to bind.
    // (strpos() is used instead of str_contains() for compatibility with
    // PHP versions older than 8.0.)
    $userPrincipal = strpos($username, '@') !== false
        ? $username
        : $username . LDAP_DOMAIN;

    $conn = ldap_connect_ad();
    $bound = ldap_try_bind($conn, $userPrincipal, $password);
    @ldap_unbind($conn);

    if (!$bound) {
        return null; // wrong username or password
    }

    // Reopen: reusing a connection for a second bind (as the service
    // account) after a user bind is unreliable across LDAP client
    // libraries, so a clean connection is used instead.
    $searchConn = ldap_connect_ad();

    if (!@ldap_bind($searchConn, LDAP_SERVICE_USER, LDAP_SERVICE_PASS)) {
        @ldap_unbind($searchConn);
        throw new LdapAuthException(
            'اتصال حساب سرویس LDAP برای جستجوی اطلاعات کاربر ناموفق بود. تنظیمات LDAP_SERVICE_USER را بررسی کنید.'
        );
    }

    $bareUsername = explode('@', $userPrincipal)[0];
    $filter = '(sAMAccountName=' . ldap_escape($bareUsername, '', LDAP_ESCAPE_FILTER) . ')';

    $result = @ldap_search($searchConn, LDAP_BASE_DN, $filter, ['displayName', 'memberOf', 'sAMAccountName']);

    if ($result === false) {
        @ldap_unbind($searchConn);
        throw new LdapAuthException('جستجوی اطلاعات کاربر در Active Directory ناموفق بود.');
    }

    $entries = ldap_get_entries($searchConn, $result);
    @ldap_unbind($searchConn);

    if ((int) $entries['count'] === 0) {
        // Password was correct but the directory entry could not be
        // found by the service account (unusual — e.g. Base DN too
        // narrow). Treat as a failed login rather than letting the user
        // in with no profile info.
        return null;
    }

    $entry = $entries[0];
    $displayName = $entry['displayname'][0] ?? $bareUsername;

    // Every AD-authenticated identity starts as a plain 'user' on the
    // app side; sync_ldap_user() only uses this to fill in the role for
    // a brand-new local row. It has no effect on an existing account's
    // role. See the comment on sync_ldap_user() for why.
    return [
        'username'  => $bareUsername,
        'full_name' => $displayName,
        'role'      => 'user',
    ];
}

// Finds the local `users` row matching an AD-authenticated username,
// creating one if needed. AD is only used here to confirm the account
// exists and to get its display name — it is NOT used to decide role.
// Role/admin status is managed entirely inside this app (see
// user_action.php's promote/demote actions, driven by the app's own
// admins), so an existing local row's role is left untouched on every
// subsequent login: otherwise an admin's promotion of an AD-backed user
// through the panel would silently get reverted back to 'user' the next
// time that person logs in. This local row also exists so the rest of
// the app — reservations, comments, activity_logs, all of which store
// an integer `user_id` foreign key — keeps working completely unchanged.
function sync_ldap_user(array $ldapUser): array
{
    $stmt = db()->prepare('SELECT id, username, role, room FROM users WHERE username = ?');
    $stmt->execute([$ldapUser['username']]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Role (and the room it's scoped to) are intentionally NOT synced
        // from $ldapUser here — see the function comment above. The local
        // `role`/`room` columns, set only via the in-app admin panel, are
        // the single source of truth, so a room-scoped AD admin keeps
        // their room on every subsequent login too.
        return [
            'id'       => (int) $existing['id'],
            'username' => $ldapUser['username'],
            'role'     => $existing['role'],
            'room'     => $existing['room'],
        ];
    }

    // The `password` column is NOT NULL, but for an AD-backed account it
    // is never actually checked (ldap_authenticate() above is the real
    // gate) — fill it with an unusable random hash so this row can never
    // accidentally be used to log in locally if LDAP is ever bypassed.
    $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    $insert = db()->prepare('INSERT INTO users (username, password, role) VALUES (?, ?, ?)');
    $insert->execute([$ldapUser['username'], $unusablePassword, $ldapUser['role']]);

    return [
        'id'       => (int) db()->lastInsertId(),
        'username' => $ldapUser['username'],
        'role'     => $ldapUser['role'],
        'room'     => null,
    ];
}
