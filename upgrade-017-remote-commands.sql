-- Commands sent from the admin to the booth screen (refresh / full screen)
ALTER TABLE pb_events ADD COLUMN remote_cmd VARCHAR(16) NULL, ADD COLUMN remote_cmd_id INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN remote_cmd_at DATETIME NULL, ADD COLUMN remote_ack_id INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN remote_ack_at DATETIME NULL;
