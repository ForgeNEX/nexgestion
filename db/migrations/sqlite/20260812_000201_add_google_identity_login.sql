CREATE TABLE IF NOT EXISTS auth_external_identities (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    subject TEXT NOT NULL,
    audience TEXT NOT NULL,
    local_id INTEGER NOT NULL,
    email_snapshot TEXT NULL,
    linked_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(provider, subject, audience)
);
CREATE INDEX IF NOT EXISTS idx_auth_external_identity_local ON auth_external_identities(audience, local_id);
