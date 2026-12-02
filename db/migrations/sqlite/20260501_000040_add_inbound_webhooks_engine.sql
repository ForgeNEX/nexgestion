CREATE TABLE IF NOT EXISTS webhook_inbound_mappings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    event_name TEXT NOT NULL,
    target_entity TEXT NOT NULL,
    field_map_json TEXT NOT NULL,
    transformation_rules_json TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_inbound_event_active ON webhook_inbound_mappings (event_name, is_active);
CREATE INDEX IF NOT EXISTS idx_inbound_target ON webhook_inbound_mappings (target_entity);

CREATE TABLE IF NOT EXISTS inbound_events_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    mapping_id INTEGER NULL,
    event_name TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'processed',
    message TEXT NULL,
    payload_json TEXT NULL,
    created_entity_type TEXT NULL,
    created_entity_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mapping_id) REFERENCES webhook_inbound_mappings(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_inbound_log_event_created ON inbound_events_log (event_name, created_at);
CREATE INDEX IF NOT EXISTS idx_inbound_log_status_created ON inbound_events_log (status, created_at);
