CREATE TABLE IF NOT EXISTS data_erasure_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    requester_client_id INTEGER NOT NULL,
    target_client_id INTEGER NOT NULL,
    requester_email TEXT NOT NULL,
    reason TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    admin_notes TEXT NULL,
    resolution_summary TEXT NULL,
    resolved_by_user_id INTEGER NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (requester_client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (target_client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (resolved_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_der_status_created ON data_erasure_requests (status, created_at);
CREATE INDEX IF NOT EXISTS idx_der_target ON data_erasure_requests (target_client_id);
CREATE INDEX IF NOT EXISTS idx_der_requester ON data_erasure_requests (requester_client_id);
