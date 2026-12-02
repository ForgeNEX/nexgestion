CREATE TABLE IF NOT EXISTS labs_invitations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_slug TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    invited_name TEXT NULL,
    invited_email TEXT NULL,
    role_name TEXT NOT NULL DEFAULT 'developer',
    scopes_json TEXT NOT NULL,
    next_path TEXT NOT NULL DEFAULT '/dashboard',
    max_uses INTEGER NOT NULL DEFAULT 1,
    uses_count INTEGER NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    last_used_at DATETIME NULL,
    consumed_by_ip TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_labs_invitations_tenant ON labs_invitations (tenant_slug);
CREATE INDEX IF NOT EXISTS idx_labs_invitations_expires ON labs_invitations (expires_at);
CREATE INDEX IF NOT EXISTS idx_labs_invitations_revoked ON labs_invitations (revoked_at);
CREATE INDEX IF NOT EXISTS idx_labs_invitations_creator ON labs_invitations (created_by_user_id);
