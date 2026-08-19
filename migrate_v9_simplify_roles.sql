-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- remove the department role selection (بهره‌برداری/برنامه‌ریزی/مالی/IT/
-- روابط عمومی/مهندسی) that used to be picked at signup.
--
-- After this migration every user is simply 'user' or 'admin'. Anyone who
-- previously had a department role is moved to 'user'; admins are left
-- untouched, and the previous_role column (added in migrate_v7, only ever
-- used to remember a department role) is no longer needed.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v9_simplify_roles.sql

USE meeting_room_reservation;

ALTER TABLE users
    MODIFY COLUMN role ENUM(
        'bahrebardari',
        'barnamehrizi',
        'mali',
        'it',
        'ravabet',
        'mohandesi',
        'user',
        'admin'
    ) NOT NULL;

UPDATE users
SET role = 'user'
WHERE role NOT IN ('admin');

ALTER TABLE users
    MODIFY COLUMN role ENUM('user', 'admin') NOT NULL DEFAULT 'user';

ALTER TABLE users
    DROP COLUMN previous_role;
