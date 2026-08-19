-- Run this ONCE against an EXISTING meeting_room_reservation database to add
-- the "پرش موج" mini-game leaderboard (game.php / game_score_action.php).
--
-- usage: mysql -u root meeting_room_reservation < migrate_v13_game_scores.sql
--
-- You normally don't need to run this by hand: config.php's
-- ensure_game_scores_table() guard (same pattern as the other ensure_*()
-- guards already in that file) creates this table automatically the first
-- time it's found missing, the first time any page opens a DB connection
-- after this update is deployed.

USE meeting_room_reservation;

-- Every row is one finished round. Nothing is ever deleted automatically —
-- the leaderboard on game.php just queries the best score per user out of
-- the full history, so a bad run never overwrites a better earlier one.
CREATE TABLE IF NOT EXISTS game_scores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  user_full_name VARCHAR(120) NOT NULL,
  score INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_game_scores_user_id (user_id),
  KEY idx_game_scores_score (score),
  CONSTRAINT fk_game_scores_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
