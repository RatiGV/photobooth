-- Gallery password can be turned off (1 = gallery needs the password)
ALTER TABLE pb_events ADD COLUMN gallery_password_enabled TINYINT NOT NULL DEFAULT 1 AFTER gallery_password_hash;
