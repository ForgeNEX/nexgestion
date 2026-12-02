CREATE TABLE IF NOT EXISTS core_triggers (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    name               TEXT    NOT NULL,
    event              TEXT    NOT NULL,
    condition_json     TEXT    NULL,
    action             TEXT    NOT NULL,
    action_params_json TEXT    NULL,
    priority           INTEGER NOT NULL DEFAULT 10,
    is_system          INTEGER NOT NULL DEFAULT 0,
    is_active          INTEGER NOT NULL DEFAULT 1,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_triggers_event_active ON core_triggers (event, is_active);
CREATE INDEX IF NOT EXISTS idx_triggers_priority ON core_triggers (priority);
