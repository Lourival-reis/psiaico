-- Migration v7: Google Calendar + Meet columns
ALTER TABLE sessoes ADD COLUMN meet_link VARCHAR(500) NULL AFTER modalidade;
ALTER TABLE sessoes ADD COLUMN google_event_id VARCHAR(255) NULL AFTER meet_link;
