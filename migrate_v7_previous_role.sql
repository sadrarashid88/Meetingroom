-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- support demoting an admin back to their original department role.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v7_previous_role.sql

USE meeting_room_reservation;

-- Remembers what a user's role was right before they got promoted to
-- admin, so the "demote" action in the user-management popup can restore
-- it instead of guessing. NULL means "not currently an admin promoted
-- through the panel" (or promoted before this column existed).
ALTER TABLE users
    ADD COLUMN previous_role ENUM(
        'bahrebardari',
        'barnamehrizi',
        'mali',
        'it',
        'ravabet',
        'mohandesi'
    ) NULL AFTER role;
