-- Run once: photo size on the print in percent (100 = full size)
ALTER TABLE pb_events ADD COLUMN photo_scale TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER photo_frame;
