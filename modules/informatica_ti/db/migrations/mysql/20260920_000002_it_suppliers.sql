-- Informatica TI: proveedores generales (hardware, conectividad, hosting...),
-- distintos de mod_it_license_providers (que es especifico de la venta de
-- licencias y no se toca para no romper IT Licencias). Un activo puede
-- referenciar su proveedor de compra via mod_it_assets.supplier_id.

CREATE TABLE IF NOT EXISTS mod_it_suppliers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(180) NOT NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'otro',
    contact_name VARCHAR(180) NULL,
    phone VARCHAR(60) NULL,
    email VARCHAR(180) NULL,
    website_url VARCHAR(255) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_suppliers_active (is_active),
    KEY idx_it_suppliers_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_proveedores.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_proveedores.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;
