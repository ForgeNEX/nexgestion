CREATE TABLE IF NOT EXISTS reminder_dispatches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reminder_scope TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    window_key TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (reminder_scope, entity_id, window_key)
);

CREATE INDEX IF NOT EXISTS idx_reminder_dispatches_created_at
    ON reminder_dispatches (created_at);
