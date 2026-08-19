-- Run this against your EXISTING meeting_room_reservation database.
-- It converts reservations from the old fixed "slot_time" format
-- (e.g. '07:00-09:00') into two real TIME columns, start_time and
-- end_time, which the new timeline-bar UI needs.

USE meeting_room_reservation;

-- 1) Add the new columns (nullable for now, so the migration can run
--    on a table that already has rows).
ALTER TABLE reservations
    ADD COLUMN start_time TIME NULL AFTER slot_time,
    ADD COLUMN end_time TIME NULL AFTER start_time;

-- 2) Backfill start_time/end_time from the old slot_time values
--    (format was 'HH:MM-HH:MM').
UPDATE reservations
SET
    start_time = SUBSTRING_INDEX(slot_time, '-', 1),
    end_time   = SUBSTRING_INDEX(slot_time, '-', -1)
WHERE slot_time IS NOT NULL AND slot_time <> '';

-- 3) Make the new columns required now that they're filled in.
ALTER TABLE reservations
    MODIFY COLUMN start_time TIME NOT NULL,
    MODIFY COLUMN end_time TIME NOT NULL;

-- 4) Drop the old unique constraint tied to slot_time (it no longer
--    makes sense once times are continuous instead of fixed slots),
--    then drop the slot_time column itself.
ALTER TABLE reservations
    DROP INDEX uq_reservation_slot;

ALTER TABLE reservations
    DROP COLUMN slot_time;

-- 5) Add a plain index on the date column (overlap checks now filter
--    by date + time range instead of an exact slot match).
ALTER TABLE reservations
    ADD KEY idx_reservation_date (reservation_date);
