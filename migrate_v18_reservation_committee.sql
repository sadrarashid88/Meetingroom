-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add the "کمیته" (committee) field: a short, manually-typed line on the
-- reservation form (e.g. which committee the meeting belongs to),
-- separate from the title (`description`) and the "دستور جلسه"
-- (`agenda`).
--
-- Visibility follows the exact same rule as the title/agenda/reserver:
-- a private reservation (is_private = 1) hides it from everyone except
-- the admin and the person who booked it.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v18_reservation_committee.sql
--
-- You normally don't need to run this by hand: config.php's
-- ensure_reservations_committee_column() guard (same pattern as the
-- other ensure_*() guards already in that file) adds this column
-- automatically the first time it's found missing.

USE meeting_room_reservation;

ALTER TABLE reservations
    ADD COLUMN committee VARCHAR(150) NULL AFTER agenda;
