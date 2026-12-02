ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_hash TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_failures INTEGER NOT NULL DEFAULT 0;
ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_locked_until TEXT NULL;
CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    label TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'active',
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at TEXT NULL,
    revoked_at TEXT NULL
);
