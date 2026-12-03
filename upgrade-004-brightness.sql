-- Run once: brightness per event in percent (20 = +20%) for photos and boomerang GIFs, and USB print quality
ALTER TABLE pb_events ADD COLUMN brightness TINYINT NOT NULL DEFAULT 20 AFTER default_filter, ADD COLUMN gif_brightness TINYINT NOT NULL DEFAULT 20 AFTER brightness, ADD COLUMN print_quality ENUM('high','normal','draft') NOT NULL DEFAULT 'high' AFTER agent_token;
