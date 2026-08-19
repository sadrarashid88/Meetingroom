-- Run this ONCE against an EXISTING meeting_room_reservation database to add
-- admin approval for new sign-ups: from now on a new account starts as
-- 'pending' and cannot log in until an admin approves it (or is rejected).
--
-- The DEFAULT 'approved' below applies automatically to every row that
-- already exists, so current users are grandfathered in and keep logging in
-- exactly as before. Only brand-new sign-ups (inserted explicitly with
-- status = 'pending' by signup_action.php) go through the approval step.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v10_signup_status.sql

USE meeting_room_reservation;

ALTER TABLE users
    ADD COLUMN status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved' AFTER role;
