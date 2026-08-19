-- Run this ONCE against an EXISTING meeting_room_reservation database to add
-- the "office" (دفتر) field to reservations, shown next to the reserving
-- user's name.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v6_office.sql

USE meeting_room_reservation;

ALTER TABLE reservations
    ADD COLUMN office VARCHAR(120) NOT NULL DEFAULT '' AFTER user_full_name;
