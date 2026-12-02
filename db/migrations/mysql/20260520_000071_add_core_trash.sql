CREATE TABLE IF NOT EXISTS core_trash_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(64) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL DEFAULT '',
    snapshot_json LONGTEXT NULL,
    deleted_by_user_id INT UNSIGNED NULL,
    deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    restored_at DATETIME NULL,
    purged_at DATETIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'trashed',
    KEY idx_core_trash_status_deleted (status, deleted_at),
    KEY idx_core_trash_entity_active (entity_type, entity_id, status),
    KEY idx_core_trash_deleted_by (deleted_by_user_id),
    CONSTRAINT fk_core_trash_deleted_by_user FOREIGN KEY (deleted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_papelera.ver', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_papelera.ver'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_papelera.gestionar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_papelera.gestionar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion_seguridad.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;
