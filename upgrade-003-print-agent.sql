-- Run once: silent USB printing through the local print helper (tools/print-agent)
ALTER TABLE pb_events MODIFY COLUMN print_mode ENUM('browser','epson_email','local_agent') NOT NULL DEFAULT 'browser', ADD COLUMN agent_url VARCHAR(255) NULL AFTER epson_email, ADD COLUMN agent_token VARCHAR(64) NULL AFTER agent_url;
