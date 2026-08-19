-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- scope each admin to exactly one room ("سالن اجتماعات" or "اتاق جلسات
-- مدیرعامل") instead of every admin having access to both.
--
-- `room` is NULL for ordinary users (role = 'user'); an admin (role =
-- 'admin') is expected to have a room set. Existing admins in this table
-- are defaulted to 'general' below — update them by hand afterwards if any
-- of them should actually be scoped to 'ceo'.
--
-- Note: config.php also adds this column automatically on first request if
-- this migration was never run by hand (see ensure_users_room_column in
-- config.php), so running this file manually is optional.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v12_admin_room.sql

USE meeting_room_reservation;

ALTER TABLE users
    ADD COLUMN room ENUM('general', 'ceo') NULL AFTER role;

UPDATE users
SET room = 'general'
WHERE role = 'admin' AND room IS NULL;
