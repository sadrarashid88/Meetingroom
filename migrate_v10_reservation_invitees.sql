-- Run this ONCE against an EXISTING meeting_room_reservation database to
-- add support for listing the people invited to a reservation.
--
-- usage: mysql -u root meeting_room_reservation < migrate_v10_reservation_invitees.sql

USE meeting_room_reservation;

-- One row per invitee per reservation, entered one-by-one on the
-- reservation form. sort_order keeps them in the order they were typed
-- so the list looks the same every time it's shown. Deleting the
-- reservation deletes its invitees automatically.
CREATE TABLE IF NOT EXISTS reservation_invitees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reservation_invitees_reservation (reservation_id),
  CONSTRAINT fk_reservation_invitees_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
