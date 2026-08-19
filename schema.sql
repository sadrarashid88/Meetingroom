CREATE DATABASE IF NOT EXISTS meeting_room_reservation
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE meeting_room_reservation;

CREATE TABLE IF NOT EXISTS reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  description TEXT NOT NULL,
  user_full_name VARCHAR(120) NOT NULL,
  office VARCHAR(120) NOT NULL DEFAULT '',
  room ENUM('general', 'ceo') NOT NULL DEFAULT 'general',
  user_id INT NULL,
  reserved_by_role ENUM('manager', 'employee') NOT NULL DEFAULT 'employee',
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_reservation_date (reservation_date),
  KEY idx_user_id (user_id),
  CONSTRAINT fk_reservations_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
