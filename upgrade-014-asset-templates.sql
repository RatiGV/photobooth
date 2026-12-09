-- Image templates: several uploaded images per design field, one of them active (pb_events.<field>)
CREATE TABLE pb_event_assets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id INT UNSIGNED NOT NULL,
  field VARCHAR(32) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_event_field (event_id, field),
  CONSTRAINT fk_pb_assets_event FOREIGN KEY (event_id) REFERENCES pb_events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
