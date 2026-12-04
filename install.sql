-- Smart Academy Photo Booth - MySQL schema
-- Default admin password: admin (change it in Admin > Password after first login)
CREATE TABLE pb_settings (
  name VARCHAR(64) NOT NULL PRIMARY KEY,
  value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO pb_settings (name, value) VALUES ('admin_password_hash', '$2y$10$W9cotpofqjmUAUVKrtHwPehmHeoovbsANWHWvk24q7OLNCcAXJLMO');
CREATE TABLE pb_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  slug VARCHAR(64) NOT NULL UNIQUE,
  booth_token CHAR(32) NOT NULL UNIQUE,
  booth_pin_hash VARCHAR(255) NULL,
  settings_pin_enabled TINYINT(1) NOT NULL DEFAULT 0,
  settings_pin_salt CHAR(32) NULL,
  settings_pin_hash CHAR(64) NULL,
  gallery_password_hash VARCHAR(255) NULL,
  start_text VARCHAR(255) NULL,
  footer_text VARCHAR(255) NULL,
  footer_color CHAR(7) NOT NULL DEFAULT '#ffffff',
  background_file VARCHAR(255) NULL,
  logo_file VARCHAR(255) NULL,
  start_bg_file VARCHAR(255) NULL,
  overlay_file VARCHAR(255) NULL,
  countdown_seconds TINYINT UNSIGNED NOT NULL DEFAULT 3,
  between_seconds TINYINT UNSIGNED NOT NULL DEFAULT 2,
  after_print_seconds TINYINT UNSIGNED NOT NULL DEFAULT 5,
  idle_seconds TINYINT UNSIGNED NOT NULL DEFAULT 30,
  print_copies TINYINT UNSIGNED NOT NULL DEFAULT 1,
  print_mode ENUM('browser','epson_email','local_agent') NOT NULL DEFAULT 'browser',
  agent_url VARCHAR(255) NULL,
  agent_token VARCHAR(64) NULL,
  print_quality ENUM('high','normal','draft') NOT NULL DEFAULT 'high',
  epson_email VARCHAR(255) NULL,
  filters VARCHAR(255) NOT NULL DEFAULT 'none,bw,vintage,warm,cool,vivid,soft',
  default_filter VARCHAR(20) NOT NULL DEFAULT 'none',
  brightness TINYINT NOT NULL DEFAULT 20,
  gif_brightness TINYINT NOT NULL DEFAULT 20,
  boomerang_enabled TINYINT(1) NOT NULL DEFAULT 1,
  boomerang_frames TINYINT UNSIGNED NOT NULL DEFAULT 16,
  mirror_output TINYINT(1) NOT NULL DEFAULT 0,
  photo_frame TINYINT(1) NOT NULL DEFAULT 1,
  photo_scale TINYINT UNSIGNED NOT NULL DEFAULT 100,
  save_to_device TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE pb_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  code VARCHAR(16) NOT NULL UNIQUE,
  kind ENUM('photo','boomerang') NOT NULL DEFAULT 'photo',
  file_path VARCHAR(255) NOT NULL,
  thumb_path VARCHAR(255) NULL,
  filter VARCHAR(20) NOT NULL DEFAULT 'none',
  printed_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  taken_at DATETIME NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_event_taken (event_id, taken_at),
  CONSTRAINT fk_pb_photos_event FOREIGN KEY (event_id) REFERENCES pb_events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
