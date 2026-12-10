-- Reprints requested from the admin; the booth picks them up and prints them on its printer
CREATE TABLE pb_print_jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  photo_id INT UNSIGNED NOT NULL,
  copies TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('pending','printing','done','failed') NOT NULL DEFAULT 'pending',
  detail VARCHAR(255) NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_event_status (event_id, status),
  CONSTRAINT fk_pb_jobs_event FOREIGN KEY (event_id) REFERENCES pb_events(id) ON DELETE CASCADE,
  CONSTRAINT fk_pb_jobs_photo FOREIGN KEY (photo_id) REFERENCES pb_photos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
