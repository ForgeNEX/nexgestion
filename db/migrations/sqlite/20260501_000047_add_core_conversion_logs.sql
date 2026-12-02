CREATE TABLE IF NOT EXISTS core_conversion_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    staff_id INTEGER NULL,
    source_type TEXT NOT NULL DEFAULT 'manual',
    source_id TEXT NULL,
    days_to_convert INTEGER NOT NULL DEFAULT 0,
    metadata TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_conversion_source_created
    ON core_conversion_logs (source_type, created_at);

CREATE INDEX IF NOT EXISTS idx_conversion_prospect
    ON core_conversion_logs (prospect_id);

CREATE INDEX IF NOT EXISTS idx_conversion_client
    ON core_conversion_logs (client_id);

CREATE INDEX IF NOT EXISTS idx_conversion_staff
    ON core_conversion_logs (staff_id);
