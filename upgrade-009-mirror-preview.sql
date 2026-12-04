-- Run once: mirror the live camera on the booth screen (1 = like a mirror)
ALTER TABLE pb_events ADD COLUMN mirror_preview TINYINT(1) NOT NULL DEFAULT 1 AFTER mirror_output;
