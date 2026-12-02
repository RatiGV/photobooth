-- Run once: PIN lock for the booth settings (gear) panel
ALTER TABLE pb_events ADD COLUMN settings_pin_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER booth_pin_hash, ADD COLUMN settings_pin_salt CHAR(32) NULL AFTER settings_pin_enabled, ADD COLUMN settings_pin_hash CHAR(64) NULL AFTER settings_pin_salt;
