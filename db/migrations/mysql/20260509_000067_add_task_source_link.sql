ALTER TABLE tasks
    ADD COLUMN source_type VARCHAR(40) NULL AFTER media_id,
    ADD COLUMN source_id BIGINT UNSIGNED NULL AFTER source_type;

CREATE INDEX idx_tasks_source_type ON tasks (source_type);
CREATE INDEX idx_tasks_source_id ON tasks (source_id);
CREATE INDEX idx_tasks_source_pair ON tasks (source_type, source_id);

