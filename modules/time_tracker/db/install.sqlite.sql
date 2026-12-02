CREATE TABLE IF NOT EXISTS mod_time_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NULL DEFAULT NULL,
    duration_sec INTEGER NULL DEFAULT NULL,
    start_note TEXT NULL DEFAULT NULL,
    end_note TEXT NULL DEFAULT NULL,
    status TEXT NOT NULL DEFAULT 'running',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_time_user ON mod_time_entries(user_id);
CREATE INDEX IF NOT EXISTS idx_mod_time_client ON mod_time_entries(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_time_prospect ON mod_time_entries(prospect_id);
CREATE INDEX IF NOT EXISTS idx_mod_time_status ON mod_time_entries(status);
