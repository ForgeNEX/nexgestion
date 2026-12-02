CREATE TABLE IF NOT EXISTS mobile_push_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    audience TEXT NOT NULL DEFAULT 'staff',
    platform TEXT NOT NULL,
    token TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    device_id TEXT NULL,
    app_version TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mobile_push_devices_user_active
    ON mobile_push_devices (user_id, audience, is_active);
CREATE INDEX IF NOT EXISTS idx_mobile_push_devices_device
    ON mobile_push_devices (device_id);
