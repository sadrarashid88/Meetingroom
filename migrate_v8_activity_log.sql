-- Run this ONCE against an EXISTING meeting_room_reservation database to add
-- the admin-only activity log (every reservation/user/comment/login action
-- taken by anyone on the site).
--
-- usage: mysql -u root meeting_room_reservation < migrate_v8_activity_log.sql

USE meeting_room_reservation;

-- Every row is one action. Everything is kept forever (nothing is ever
-- deleted automatically) — the admin log page just *displays* one week
-- at a time and always opens on the current week, but older weeks stay
-- in this table and can still be browsed with the "هفته قبل" button.
--
-- actor_user_id / actor_name / actor_role are a SNAPSHOT taken at the time
-- of the action (not a live join to `users`), so the log still reads
-- correctly even if that user is later renamed, promoted/demoted, or
-- deleted entirely. actor_user_id is nullable because the fixed
-- "روابط عمومی" admin account (see login_action.php) has no row in `users`.
CREATE TABLE IF NOT EXISTS activity_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT NULL,
  actor_name VARCHAR(120) NOT NULL,
  actor_role VARCHAR(50) NOT NULL,
  action_type VARCHAR(50) NOT NULL,
  description TEXT NOT NULL,
  target_type VARCHAR(50) NULL,
  target_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_logs_created_at (created_at),
  KEY idx_activity_logs_actor (actor_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
