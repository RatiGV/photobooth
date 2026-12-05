-- Run once: separate (optionally animated) overlay for the boomerang GIF
ALTER TABLE pb_events ADD COLUMN gif_overlay_file VARCHAR(255) NULL AFTER gif_slot_h;
