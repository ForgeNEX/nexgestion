CREATE TABLE IF NOT EXISTS mod_water_qr_credentials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'active',
    expires_at TEXT NULL,
    issued_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    issued_by_user_id INTEGER NULL,
    revoked_at TEXT NULL,
    revoked_by_user_id INTEGER NULL,
    revoke_reason TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_qr_student_status ON mod_water_qr_credentials (student_id, status);
CREATE INDEX IF NOT EXISTS idx_water_qr_active_expiry ON mod_water_qr_credentials (status, expires_at);

CREATE TABLE IF NOT EXISTS mod_water_qr_scan_audit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    credential_id INTEGER NULL,
    session_id INTEGER NULL,
    outcome TEXT NOT NULL,
    kiosk_label TEXT NULL,
    occurred_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_qr_audit_credential_time ON mod_water_qr_scan_audit (credential_id, occurred_at);
CREATE INDEX IF NOT EXISTS idx_water_qr_audit_session_time ON mod_water_qr_scan_audit (session_id, occurred_at);
