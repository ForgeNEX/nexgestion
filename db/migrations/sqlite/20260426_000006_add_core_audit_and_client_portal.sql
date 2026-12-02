CREATE TABLE IF NOT EXISTS core_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_type TEXT NOT NULL,
    actor_user_id INTEGER NULL,
    actor_client_id INTEGER NULL,
    actor_label TEXT NULL,
    event_type TEXT NOT NULL,
    event_name TEXT NOT NULL,
    resource_type TEXT NULL,
    resource_id TEXT NULL,
    ip_address TEXT NULL,
    user_agent TEXT NULL,
    metadata TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (actor_client_id) REFERENCES clients(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_core_audit_created_at ON core_audit_log(created_at);
CREATE INDEX IF NOT EXISTS idx_core_audit_actor_user ON core_audit_log(actor_user_id);
CREATE INDEX IF NOT EXISTS idx_core_audit_actor_client ON core_audit_log(actor_client_id);
CREATE INDEX IF NOT EXISTS idx_core_audit_event ON core_audit_log(event_name);

CREATE TABLE IF NOT EXISTS client_portal_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    login_email TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER NULL,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (client_id),
    UNIQUE (login_email),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_client_portal_accounts_active ON client_portal_accounts(is_active);

CREATE TABLE IF NOT EXISTS client_portal_mount_visibility (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    module_slug TEXT NOT NULL,
    mount_id TEXT NOT NULL,
    is_enabled INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 999,
    updated_by_user_id INTEGER NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (module_slug, mount_id),
    FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_client_portal_mount_enabled ON client_portal_mount_visibility(is_enabled, sort_order);
