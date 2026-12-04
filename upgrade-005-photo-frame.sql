-- Run once: option to turn off the white frame around the photos on the print
ALTER TABLE pb_events ADD COLUMN photo_frame TINYINT(1) NOT NULL DEFAULT 1 AFTER mirror_output;
