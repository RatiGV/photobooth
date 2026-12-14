-- English start text for the bilingual booth
ALTER TABLE pb_events ADD COLUMN start_text_en VARCHAR(255) NULL AFTER start_text;
