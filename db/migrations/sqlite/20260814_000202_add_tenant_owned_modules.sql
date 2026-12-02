CREATE TABLE IF NOT EXISTS tenant_owned_modules (
    module_slug TEXT PRIMARY KEY,
    status TEXT NOT NULL DEFAULT 'active',
    source TEXT NOT NULL DEFAULT 'env_reconciliation',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_tenant_owned_modules_status ON tenant_owned_modules(status);
