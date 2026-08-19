-- Run this ONCE against an EXISTING meeting_room_reservation database to add
-- the reservation approval workflow (pending requests reviewed by the admin
-- / مدیرعامل account).
--
-- usage: mysql -u root meeting_room_reservation < migrate_v5_status.sql

USE meeting_room_reservation;

-- 1) Add the status column. Existing rows were already visible on the
--    calendar before this feature existed, so they default to 'approved'
--    (nothing disappears for people who already booked the room).
ALTER TABLE reservations
    ADD COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved';

-- 2) From now on, new reservations should default to 'pending' so they go
--    through the admin's approval queue. (Only affects rows inserted after
--    this migration runs — existing rows above stay 'approved'.)
ALTER TABLE reservations
    ALTER COLUMN status SET DEFAULT 'pending';
