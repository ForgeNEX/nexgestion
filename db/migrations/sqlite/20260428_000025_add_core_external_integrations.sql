CREATE TABLE IF NOT EXISTS core_integration_secrets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    secret_key TEXT NOT NULL,
    secret_value_enc TEXT NOT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_integration_secret
    ON core_integration_secrets(provider, secret_key);
CREATE INDEX IF NOT EXISTS idx_core_integration_provider
    ON core_integration_secrets(provider);

CREATE TABLE IF NOT EXISTS core_integration_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    operation TEXT NOT NULL,
    endpoint TEXT NULL,
    method TEXT NOT NULL DEFAULT 'GET',
    status_code INTEGER NULL,
    is_success INTEGER NOT NULL DEFAULT 0,
    attempt INTEGER NOT NULL DEFAULT 1,
    duration_ms INTEGER NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    response_excerpt TEXT NULL,
    request_id TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_integration_logs_provider
    ON core_integration_logs(provider);
CREATE INDEX IF NOT EXISTS idx_core_integration_logs_created_at
    ON core_integration_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_core_integration_logs_success
    ON core_integration_logs(is_success);
