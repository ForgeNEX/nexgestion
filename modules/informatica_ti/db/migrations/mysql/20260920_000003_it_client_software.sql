-- Informatica TI: catalogo de software instalado/usado por cliente, distinto
-- de IT Licencias (que es venta y facturacion). Puede enlazar el activo
-- donde vive, la licencia comercial que lo cubre y el responsable tecnico.

CREATE TABLE IF NOT EXISTS mod_it_client_software (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NULL,
    license_catalog_id INT UNSIGNED NULL,
    assigned_user_id INT UNSIGNED NULL,
    software_name VARCHAR(180) NOT NULL,
    publisher VARCHAR(180) NULL,
    version VARCHAR(80) NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'otro',
    install_type VARCHAR(20) NOT NULL DEFAULT 'perpetua',
    seats INT NOT NULL DEFAULT 1,
    expires_at DATE NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'activo',
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_client_software_client (client_id),
    KEY idx_it_client_software_asset (asset_id),
    KEY idx_it_client_software_expires (expires_at),
    KEY idx_it_client_software_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_software.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_software.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;
