<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Tehran');

const DB_HOST = '127.0.0.1';
const DB_NAME = 'meeting_room_reservation';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    ensure_users_status_column($pdo);
    ensure_reservations_room_column($pdo);
    ensure_users_room_column($pdo);
    ensure_reservations_private_column($pdo);
    ensure_reservation_invitees_table($pdo);
    ensure_reservations_agenda_column($pdo);
    ensure_reservations_committee_column($pdo);
    ensure_reservation_invitees_mobile_column($pdo);
    ensure_added_users_table($pdo);
    ensure_app_settings_table($pdo);
    ensure_reservations_notify_sms_column($pdo);

    return $pdo;
}

// Self-healing guard for the sign-up approval feature: every page now reads
// or writes the `users`.`status` column (login, signup, the admin panel).
// If migrate_v10_signup_status.sql was never run by hand on this database,
// ALL of those would fail with a fatal "Unknown column 'status'" error —
// so instead of relying on that manual step, add the column automatically
// the first time it's found missing, right when the connection is opened.
// Existing rows get DEFAULT 'approved', same as the .sql file, so current
// users keep logging in exactly as before.
function ensure_users_status_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'status'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE users
                    ADD COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved' AFTER role"
            );
        }
    } catch (Throwable $e) {
        // Fail safe: if the DB user lacks ALTER privileges (or the check
        // itself fails for some other reason), don't take the whole site
        // down over it — the pages that touch `status` will surface their
        // own clear error instead of this guard masking it.
    }
}

// Self-healing guard for the two-room feature: every reservation page now
// reads or writes the `reservations`.`room` column. If
// migrate_v11_add_room.sql was never run by hand, add the column
// automatically the first time it's found missing. Existing rows get
// DEFAULT 'general' (the original "سالن اجتماعات" room), so reservations
// made before the second room existed keep showing up exactly where they
// always did.
function ensure_reservations_room_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'room'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservations
                    ADD COLUMN room ENUM('general', 'ceo') NOT NULL DEFAULT 'general' AFTER office"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the "private reservation" feature: reservations
// now carry an `is_private` flag that hides the title/reserver/office from
// everyone except the admin and the person who booked it. If
// migrate_v14_reservation_private.sql was never run by hand, add the
// column automatically the first time it's found missing. Existing rows
// default to 0 (not private), so nothing already booked suddenly becomes
// hidden.
function ensure_reservations_private_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'is_private'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservations
                    ADD COLUMN is_private TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER status"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the "invited people" list on a reservation. If
// migrate_v10_reservation_invitees.sql was never run by hand, create the
// table automatically the first time it's found missing (same CREATE TABLE
// as that file).
function ensure_reservation_invitees_table(PDO $pdo): void
{
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS reservation_invitees (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                reservation_id INT UNSIGNED NOT NULL,
                full_name VARCHAR(120) NOT NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_reservation_invitees_reservation (reservation_id),
                CONSTRAINT fk_reservation_invitees_reservation
                    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for per-room admin scoping: every admin now needs a
// `room` so index.php/reservation_action.php/user_action.php know which
// room they're allowed to manage. If migrate_v12_admin_room.sql was never
// run by hand, add the column automatically the first time it's found
// missing. NULL is fine for ordinary users (role = 'user'); existing admin
// rows are defaulted to 'general' so nobody is silently locked out of
// managing anything — an admin who should actually be scoped to 'ceo' can
// be fixed afterwards from the user-management panel.
function ensure_users_room_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'room'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN room ENUM('general', 'ceo') NULL AFTER role");
            $pdo->exec("UPDATE users SET room = 'general' WHERE role = 'admin' AND room IS NULL");
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the "دستور جلسه" (meeting agenda) field: this is a
// second, optional block of text on the reservation, separate from the
// required "عنوان جلسه" (title) that lives in the `description` column.
// If migrate_v16_reservation_agenda.sql was never run by hand, add the
// column automatically the first time it's found missing. Existing rows
// get NULL (no agenda text), same as an empty textarea would produce.
// Visibility follows the exact same rule as the title/reserver/office:
// hidden from everyone except the admin and the person who booked it when
// the reservation is marked private.
function ensure_reservations_agenda_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'agenda'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservations
                    ADD COLUMN agenda TEXT NULL AFTER description"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the "کمیته" (committee) field: a short,
// manually-typed line on the reservation form (e.g. which committee the
// meeting belongs to), separate from the title/agenda/description. Same
// self-healing pattern as ensure_reservations_agenda_column() above — if
// migrate_v18_reservation_committee.sql was never run by hand, add the
// column automatically the first time it's found missing. Existing rows
// get NULL, same as an empty input would produce. Visibility follows the
// same private-reservation rule as the other detail fields.
function ensure_reservations_committee_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'committee'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservations
                    ADD COLUMN committee VARCHAR(150) NULL AFTER agenda"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the SMS feature: an invitee can now carry a
// mobile number so a text can be sent to them. If migrate_v19_sms.sql
// was never run by hand, add the column automatically the first time
// it's found missing. Existing invitee rows get NULL (no number on
// file yet), same as before this feature existed.
function ensure_reservation_invitees_mobile_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservation_invitees' AND COLUMN_NAME = 'mobile'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservation_invitees
                    ADD COLUMN mobile VARCHAR(20) NULL AFTER full_name"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the local invitee directory: names (and now
// mobile numbers) typed into the invitee field before, reused for
// autocomplete by added_users_search.php. Same self-healing pattern —
// creates the table (and adds the mobile column to it if it already
// existed from before the SMS feature) the first time it's missing.
function ensure_added_users_table(PDO $pdo): void
{
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS added_users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                full_name VARCHAR(120) NOT NULL,
                mobile VARCHAR(20) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_added_users_full_name (full_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'added_users' AND COLUMN_NAME = 'mobile'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec("ALTER TABLE added_users ADD COLUMN mobile VARCHAR(20) NULL AFTER full_name");
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the generic settings table — currently holds
// only the SMS master on/off switch ('sms_enabled'), read/written by
// sms_feature_enabled()/set_sms_feature_enabled() in sms_service.php.
function ensure_app_settings_table(PDO $pdo): void
{
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(50) PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('sms_enabled', '0')");
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}

// Self-healing guard for the per-reservation SMS toggle: whether an SMS
// should be sent to this specific reservation's invitees. Set from the
// checkbox on the reservation form when it's created/edited, and can
// also be flipped afterwards by an admin (toggle_reservation_sms.php)
// independent of who owns the reservation. Existing rows default to 0
// (off), same as an unchecked checkbox would produce.
function ensure_reservations_notify_sms_column(PDO $pdo): void
{
    try {
        $hasColumn = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'notify_sms'"
        )->fetchColumn();

        if ((int) $hasColumn === 0) {
            $pdo->exec(
                "ALTER TABLE reservations
                    ADD COLUMN notify_sms TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER is_private"
            );
        }
    } catch (Throwable $e) {
        // Fail safe, same reasoning as ensure_users_status_column() above.
    }
}
