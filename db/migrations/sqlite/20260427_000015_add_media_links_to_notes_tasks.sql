ALTER TABLE tasks ADD COLUMN media_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_tasks_media_id ON tasks(media_id);

ALTER TABLE core_notes ADD COLUMN media_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_core_notes_media_id ON core_notes(media_id);

ALTER TABLE client_notes ADD COLUMN media_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_client_notes_media_id ON client_notes(media_id);
