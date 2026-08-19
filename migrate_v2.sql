-- Run this ONCE if you already have an existing database created from the old
-- schema.sql / users_table.sql. It upgrades the tables in place without losing data.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v2.sql

USE meeting_room_reservation;

-- 1) Widen the password column so it can hold a password_hash() value.
ALTER TABLE users
  MODIFY password VARCHAR(255) NOT NULL;

-- 2) Add a user_id column to reservations to track ownership reliably
--    (name-matching was fragile: two people could share a display name).
ALTER TABLE reservations
  ADD COLUMN user_id INT NULL AFTER user_full_name,
  ADD KEY idx_user_id (user_id),
  ADD CONSTRAINT fk_reservations_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL;

-- 3) Best-effort backfill: link existing reservations to a user with the same
--    display name, where that name is unique. Anything left NULL simply means
--    "no owner on file" (e.g. name matched 0 or 2+ users) and can still be
--    managed by an admin directly in the database if needed.
UPDATE reservations r
JOIN (
    SELECT username FROM users GROUP BY username HAVING COUNT(*) = 1
) uniq ON 1=1
JOIN users u ON u.username = r.user_full_name AND u.username = uniq.username
SET r.user_id = u.id
WHERE r.user_id IS NULL;

-- NOTE: any user rows created by the OLD login_action.php (which inserted a
-- new row on every login, with a plaintext password) will now have a
-- plaintext value in the `password` column instead of a hash. Those specific
-- accounts will fail to log in against the new hashed-password check.
-- Simplest fix: delete the affected rows from `users` and let people
-- register again through the login form (their reservations stay intact
-- since user_id/user_full_name are preserved on the reservations table).
