-- Run once: overlay image (transparent PNG) drawn over the whole print
ALTER TABLE pb_events ADD COLUMN overlay_file VARCHAR(255) NULL AFTER start_bg_file;
