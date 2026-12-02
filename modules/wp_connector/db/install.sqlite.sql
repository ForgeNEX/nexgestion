CREATE TABLE IF NOT EXISTS wp_connector_sites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_key TEXT NOT NULL UNIQUE,
    site_name TEXT NOT NULL,
    base_url TEXT NOT NULL,
    mode TEXT NOT NULL DEFAULT 'pull',
    auth_type TEXT NOT NULL DEFAULT 'application_password',
    auth_user TEXT NULL,
    auth_secret TEXT NULL,
    webhook_secret TEXT NULL,
    last_pull_at DATETIME NULL,
    last_push_at DATETIME NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_wp_connector_sites_active ON wp_connector_sites(is_active);

CREATE TABLE IF NOT EXISTS wp_connector_sync_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    run_type TEXT NOT NULL DEFAULT 'pull',
    status TEXT NOT NULL DEFAULT 'queued',
    entity TEXT NOT NULL DEFAULT 'all',
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    stats_json TEXT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_wp_connector_runs_site_created ON wp_connector_sync_runs(site_id, created_at);
CREATE INDEX IF NOT EXISTS idx_wp_connector_runs_status ON wp_connector_sync_runs(status);

CREATE TABLE IF NOT EXISTS wp_connector_webhook_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NULL,
    event_id TEXT NOT NULL UNIQUE,
    event_type TEXT NOT NULL,
    signature TEXT NULL,
    payload TEXT NULL,
    status TEXT NOT NULL DEFAULT 'received',
    processed_at DATETIME NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_wp_connector_webhooks_status ON wp_connector_webhook_events(status);
CREATE INDEX IF NOT EXISTS idx_wp_connector_webhooks_site ON wp_connector_webhook_events(site_id);

CREATE TABLE IF NOT EXISTS wp_connector_checkpoints (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    entity TEXT NOT NULL,
    checkpoint_value TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (site_id, entity),
    FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS wp_connector_client_map (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    external_customer_id TEXT NOT NULL,
    client_id INTEGER NOT NULL,
    email TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (site_id, external_customer_id),
    FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_wp_connector_client_map_client ON wp_connector_client_map(client_id);

CREATE TABLE IF NOT EXISTS wp_connector_order_map (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    external_order_id TEXT NOT NULL,
    external_customer_id TEXT NULL,
    local_client_id INTEGER NULL,
    order_number TEXT NULL,
    order_status TEXT NULL,
    total_amount REAL NULL,
    currency TEXT NULL,
    payload_json TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (site_id, external_order_id),
    FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
    FOREIGN KEY (local_client_id) REFERENCES clients(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_wp_connector_order_map_client ON wp_connector_order_map(local_client_id);
