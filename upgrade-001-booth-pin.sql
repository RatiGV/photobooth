-- Run once on installs created before short links + booth PIN
ALTER TABLE pb_events ADD COLUMN booth_pin_hash VARCHAR(255) NULL AFTER booth_token;
