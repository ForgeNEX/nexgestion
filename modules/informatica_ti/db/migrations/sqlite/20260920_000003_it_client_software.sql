-- Informatica TI: catalogo de software instalado/usado por cliente, distinto
-- de IT Licencias (que es venta y facturacion). Puede enlazar el activo
-- donde vive, la licencia comercial que lo cubre y el responsable tecnico.

CREATE TABLE IF NOT EXISTS mod_it_client_software (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER,
    license_catalog_id INTEGER,
    assigned_user_id INTEGER,
    software_name TEXT NOT NULL,
    publisher TEXT,
    version TEXT,
    category TEXT NOT NULL DEFAULT 'otro',
    install_type TEXT NOT NULL DEFAULT 'perpetua',
    seats INTEGER NOT NULL DEFAULT 1,
    expires_at TEXT,
    status TEXT NOT NULL DEFAULT 'activo',
    notes TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_client_software_client ON mod_it_client_software(client_id);
CREATE INDEX IF NOT EXISTS idx_it_client_software_asset ON mod_it_client_software(asset_id);
CREATE INDEX IF NOT EXISTS idx_it_client_software_expires ON mod_it_client_software(expires_at);
CREATE INDEX IF NOT EXISTS idx_it_client_software_status ON mod_it_client_software(status);

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_software.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_software.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;
