CREATE TABLE IF NOT EXISTS recurrent_service_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    payload_json TEXT NULL,
    changed_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES recurrent_services(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_service ON recurrent_service_history(service_id);
CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_event ON recurrent_service_history(event_type);
CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_created ON recurrent_service_history(created_at);
