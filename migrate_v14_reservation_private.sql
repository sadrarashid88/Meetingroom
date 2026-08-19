-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add the "private reservation" flag: when set, only the admin and the
-- person who booked the reservation can see its title/reserver/office —
-- everyone else only sees the time and the word "رزرو شده" on the
-- timeline.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v14_reservation_private.sql
--
-- You normally don't need to run this by hand: config.php's
-- ensure_reservations_private_column() guard (same pattern as the other
-- ensure_*() guards already in that file) adds this column automatically
-- the first time it's found missing.

USE meeting_room_reservation;

ALTER TABLE reservations
    ADD COLUMN is_private TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER status;
