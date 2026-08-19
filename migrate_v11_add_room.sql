-- Adds support for a second meeting room ("اتاق جلسات مدیر عامل") alongside
-- the original room ("رزرو سالن اجتماعات"). Existing reservations are all
-- assigned to the original room ('general') so nothing changes for them.
-- Note: config.php also adds this column automatically on first request if
-- this migration was never run by hand (see ensure_reservations_room_column
-- in config.php), so running this file manually is optional.

ALTER TABLE reservations
    ADD COLUMN room ENUM('general', 'ceo') NOT NULL DEFAULT 'general' AFTER office;
