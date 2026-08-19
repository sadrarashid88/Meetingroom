-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add SMS support: a mobile number per invitee, a mobile number in the
-- added_users autocomplete directory, and a generic app_settings table
-- that holds the admin's on/off switch for the feature.
--
-- Note: config.php already adds all of this automatically the first time
-- it's needed (see ensure_reservation_invitees_mobile_column(),
-- ensure_added_users_table(), ensure_app_settings_table()), so running
-- this file by hand is optional — it's here only if you prefer to apply
-- migrations manually instead of relying on that self-healing behaviour.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v19_sms.sql

USE meeting_room_reservation;

-- Mobile number for an invitee, so an SMS can be sent to them.
ALTER TABLE reservation_invitees
  ADD COLUMN IF NOT EXISTS mobile VARCHAR(20) NULL AFTER full_name;

-- Local invitee directory (used for autocomplete) also gets a mobile
-- column so a previously-seen number can be reused later.
CREATE TABLE IF NOT EXISTS added_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  mobile VARCHAR(20) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_added_users_full_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE added_users
  ADD COLUMN IF NOT EXISTS mobile VARCHAR(20) NULL AFTER full_name;

-- Tiny generic key/value settings table. Currently holds one row:
-- whether the "ارسال پیامک به افراد دعوت‌شده" checkbox is turned on.
CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('sms_enabled', '0');
