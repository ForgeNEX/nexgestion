CREATE TABLE IF NOT EXISTS mod_contracts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    content TEXT NULL,
    content_json TEXT NULL,
    template_key TEXT NOT NULL DEFAULT 'marco_colaboracion_v1',
    attachment_path TEXT NULL,
    type TEXT DEFAULT 'one_time',
    amount REAL DEFAULT 0.00,
    valid_until TEXT NULL,
    status TEXT DEFAULT 'draft',
    signer_name TEXT NULL,
    signer_email TEXT NULL,
    signer_ip TEXT NULL,
    signature_data TEXT NULL,
    html_template TEXT NULL,
    signed_html_snapshot TEXT NULL,
    signature_token_hash TEXT NULL,
    signature_token_expires_at TEXT NULL,
    signature_token_created_at TEXT NULL,
    signature_failed_attempts INTEGER NOT NULL DEFAULT 0,
    signature_last_attempt_at TEXT NULL,
    signed_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_contracts_client ON mod_contracts(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_contracts_status ON mod_contracts(status);
CREATE INDEX IF NOT EXISTS idx_mod_contracts_sign_token ON mod_contracts(signature_token_hash);
