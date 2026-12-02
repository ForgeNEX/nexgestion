CREATE TABLE IF NOT EXISTS mod_it_companion_pairings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER NOT NULL,
    pairing_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (asset_id) REFERENCES mod_it_assets(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_it_companion_pairing_asset ON mod_it_companion_pairings(asset_id);

CREATE TABLE IF NOT EXISTS mod_it_companion_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER NOT NULL UNIQUE,
    device_token_hash TEXT NOT NULL UNIQUE,
    hostname TEXT,
    device_name TEXT,
    os_name TEXT,
    os_version TEXT,
    architecture TEXT,
    cpu_model TEXT,
    cpu_cores INTEGER,
    ram_total_gb REAL,
    serial_number TEXT,
    mac_address TEXT,
    agent_version TEXT,
    status TEXT NOT NULL DEFAULT 'active',
    last_seen_at TEXT,
    last_inventory_at TEXT,
    last_ip TEXT,
    enrolled_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at TEXT,
    rotated_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (asset_id) REFERENCES mod_it_assets(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_it_companion_device_client ON mod_it_companion_devices(client_id);
CREATE INDEX IF NOT EXISTS idx_it_companion_device_status ON mod_it_companion_devices(status);

CREATE TABLE IF NOT EXISTS mod_it_companion_inventory (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL UNIQUE,
    services_json TEXT,
    software_json TEXT,
    startup_json TEXT,
    services_count INTEGER NOT NULL DEFAULT 0,
    software_count INTEGER NOT NULL DEFAULT 0,
    startup_count INTEGER NOT NULL DEFAULT 0,
    payload_hash TEXT NOT NULL,
    collected_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_it_companion_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    cpu_percent REAL,
    memory_percent REAL,
    memory_used_gb REAL,
    uptime_seconds INTEGER,
    disks_json TEXT,
    processes_json TEXT,
    network_json TEXT,
    battery_json TEXT,
    connections_count INTEGER,
    local_ip TEXT,
    collected_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_it_companion_snapshot_device_date ON mod_it_companion_snapshots(device_id, collected_at);

CREATE TABLE IF NOT EXISTS mod_it_companion_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'info',
    event_json TEXT,
    occurred_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_it_companion_event_device_date ON mod_it_companion_events(device_id, occurred_at);

CREATE TABLE IF NOT EXISTS mod_it_companion_alerts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    alert_key TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'warning',
    status TEXT NOT NULL DEFAULT 'open',
    title TEXT NOT NULL,
    details_json TEXT,
    first_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_it_companion_alert_device_status ON mod_it_companion_alerts(device_id, status);
CREATE INDEX IF NOT EXISTS idx_it_companion_alert_last_seen ON mod_it_companion_alerts(last_seen_at);

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_companion.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_mantenimiento.ver'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_companion.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_mantenimiento.gestionar'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;
