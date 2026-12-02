CREATE TABLE IF NOT EXISTS core_entity_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    operation TEXT NOT NULL DEFAULT 'before_update',
    actor_user_id INTEGER NULL,
    actor_label TEXT NULL,
    payload_json TEXT NOT NULL,
    diff_json TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_entity_snapshots_entity
    ON core_entity_snapshots(entity_type, entity_id, created_at DESC);

