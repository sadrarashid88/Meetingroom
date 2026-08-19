-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add the "دستور جلسه" (meeting agenda) field: a second, optional block of
-- text on the reservation, separate from the required "عنوان جلسه" (title)
-- which already lives in the `description` column.
--
-- Visibility follows the exact same rule as the title/reserver/office: a
-- private reservation (is_private = 1) hides the agenda from everyone
-- except the admin and the person who booked it.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v16_reservation_agenda.sql
--
-- You normally don't need to run this by hand: config.php's
-- ensure_reservations_agenda_column() guard (same pattern as the other
-- ensure_*() guards already in that file) adds this column automatically
-- the first time it's found missing.

USE meeting_room_reservation;

ALTER TABLE reservations
    ADD COLUMN agenda TEXT NULL AFTER description;
