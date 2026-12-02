CREATE TABLE IF NOT EXISTS partner_delegated_admins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    control_plane_partner_id INTEGER NOT NULL,
    control_plane_user_id INTEGER NOT NULL UNIQUE,
    user_id INTEGER NOT NULL UNIQUE,
    email TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    granted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_partner_delegated_admins_status
    ON partner_delegated_admins(status);
