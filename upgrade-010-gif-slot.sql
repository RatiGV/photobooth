-- Run once: boomerang GIF photo position and size on the 1-photo design (starts equal to the 1-photo area)
ALTER TABLE pb_events ADD COLUMN gif_slot_x SMALLINT UNSIGNED NOT NULL DEFAULT 350 AFTER single_slot_h, ADD COLUMN gif_slot_y SMALLINT UNSIGNED NOT NULL DEFAULT 330 AFTER gif_slot_x, ADD COLUMN gif_slot_w SMALLINT UNSIGNED NOT NULL DEFAULT 460 AFTER gif_slot_y, ADD COLUMN gif_slot_h SMALLINT UNSIGNED NOT NULL DEFAULT 818 AFTER gif_slot_w;
UPDATE pb_events SET gif_slot_x = single_slot_x, gif_slot_y = single_slot_y, gif_slot_w = single_slot_w, gif_slot_h = single_slot_h;
