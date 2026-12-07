-- Start screen background: show the whole image (contain) or fill the screen and crop (cover)
ALTER TABLE pb_events ADD COLUMN start_bg_fit ENUM('contain','cover') NOT NULL DEFAULT 'contain' AFTER start_bg_file;
