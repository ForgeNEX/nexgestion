ALTER TABLE tasks ADD COLUMN source_type TEXT NULL;
ALTER TABLE tasks ADD COLUMN source_id INTEGER NULL;

CREATE INDEX IF NOT EXISTS idx_tasks_source_type ON tasks (source_type);
CREATE INDEX IF NOT EXISTS idx_tasks_source_id ON tasks (source_id);
CREATE INDEX IF NOT EXISTS idx_tasks_source_pair ON tasks (source_type, source_id);

