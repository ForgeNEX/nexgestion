-- Informatica TI: proveedores generales (hardware, conectividad, hosting...),
-- distintos de mod_it_license_providers (que es especifico de la venta de
-- licencias y no se toca para no romper IT Licencias). Un activo puede
-- referenciar su proveedor de compra via mod_it_assets.supplier_id.

CREATE TABLE IF NOT EXISTS mod_it_suppliers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'otro',
    contact_name TEXT,
    phone TEXT,
    email TEXT,
    website_url TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_suppliers_active ON mod_it_suppliers(is_active);
CREATE INDEX IF NOT EXISTS idx_it_suppliers_category ON mod_it_suppliers(category);

-- El nuevo menu IT Proveedores hereda por defecto lo que ya tuviera
-- concedido IT Servicios en cada grupo, igual que hizo IT Companion con
-- IT Mantenimiento: sin esto, el menu apareceria sin permiso para nadie.
INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_proveedores.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_proveedores.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET is_allowed = excluded.is_allowed, updated_at = CURRENT_TIMESTAMP;
