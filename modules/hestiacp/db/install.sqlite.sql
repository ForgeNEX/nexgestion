CREATE TABLE IF NOT EXISTS hestia_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    host TEXT NOT NULL,
    port INTEGER NOT NULL DEFAULT 8083,
    api_user TEXT NOT NULL,
    api_password TEXT NOT NULL,
    auth_mode TEXT NOT NULL DEFAULT 'legacy',
    ssl_verify INTEGER NOT NULL DEFAULT 0,
    cache_ttl_minutes INTEGER NOT NULL DEFAULT 30,
    is_enabled INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS hestia_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    hestia_username TEXT NOT NULL,
    sftp_enabled INTEGER NOT NULL DEFAULT 0,
    sftp_host TEXT NULL,
    sftp_port INTEGER NULL DEFAULT 22,
    sftp_user TEXT NULL,
    sftp_pass TEXT NULL,
    sftp_home TEXT NULL,
    last_sync TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    UNIQUE(client_id, hestia_username)
);

CREATE TABLE IF NOT EXISTS hestia_cache_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    hestia_username TEXT NOT NULL,
    snapshot_type TEXT NOT NULL DEFAULT 'summary',
    payload_json TEXT NULL,
    fetched_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(client_id, hestia_username, snapshot_type)
);

CREATE INDEX IF NOT EXISTS idx_hestia_accounts_client ON hestia_accounts(client_id);
CREATE INDEX IF NOT EXISTS idx_hestia_accounts_username ON hestia_accounts(hestia_username);
CREATE INDEX IF NOT EXISTS idx_hestia_cache_client ON hestia_cache_snapshots(client_id);
CREATE INDEX IF NOT EXISTS idx_hestia_cache_expires ON hestia_cache_snapshots(expires_at);
