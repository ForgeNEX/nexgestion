-- Informatica TI: documentacion tecnica indexada por cliente (manuales,
-- contratos, configuraciones, runbooks). El archivo real se adjunta con el
-- selector de medios ya usado por activos/incidencias/credenciales
-- (core_media con entity_type = 'it_document'); esta tabla es el indice con
-- titulo, categoria, cliente, activo relacionado y responsable.

CREATE TABLE IF NOT EXISTS mod_it_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NULL,
    assigned_user_id INT UNSIGNED NULL,
    title VARCHAR(220) NOT NULL,
    doc_type VARCHAR(30) NOT NULL DEFAULT 'otro',
    external_url VARCHAR(500) NULL,
    notes TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'vigente',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_documents_client (client_id),
    KEY idx_it_documents_asset (asset_id),
    KEY idx_it_documents_type (doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_documentos.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.ver'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_documentos.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_servicios.gestionar'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;
