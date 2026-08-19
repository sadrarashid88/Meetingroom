-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add a growing local directory of the names people type into the
-- "افراد دعوت‌شده به جلسه" (invitees) field on the reservation form.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v17_added_users.sql

USE meeting_room_reservation;

-- One row per DISTINCT person ever typed as an invitee, across every
-- reservation. This is both the full archive ("has this name ever been
-- entered before") and the data source for autocomplete suggestions
-- while typing (added_users_search.php). A name that's entered again on
-- a later reservation is NOT duplicated here — the existing row is left
-- as-is (see record_added_users() in functions.php) — this table just
-- accumulates every unique name that has ever been seen.
--
-- full_name is unique using the same case-insensitive collation as the
-- rest of the schema, so "Ali Rezaei" typed twice (even with different
-- casing) only ever produces one row.
CREATE TABLE IF NOT EXISTS added_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_added_users_full_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
