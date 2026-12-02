CREATE TABLE IF NOT EXISTS api_idempotency_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    api_key_id INTEGER NOT NULL,
    request_method TEXT NOT NULL,
    request_path TEXT NOT NULL,
    idempotency_key TEXT NOT NULL,
    request_fingerprint TEXT NOT NULL,
    client_operation_id TEXT NULL,
    response_status INTEGER NULL,
    response_body TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finalized_at DATETIME NULL,
    UNIQUE (api_key_id, request_method, request_path, idempotency_key)
);

CREATE INDEX IF NOT EXISTS idx_api_idempotency_finalized
    ON api_idempotency_records (finalized_at);
CREATE INDEX IF NOT EXISTS idx_api_idempotency_client_operation
    ON api_idempotency_records (client_operation_id);
