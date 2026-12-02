CREATE TABLE IF NOT EXISTS core_trash_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    snapshot_json TEXT NULL,
    deleted_by_user_id INTEGER NULL,
    deleted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    restored_at TEXT NULL,
    purged_at TEXT NULL,
    status TEXT NOT NULL DEFAULT 'trashed',
    FOREIGN KEY (deleted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_core_trash_status_deleted
    ON core_trash_items(status, deleted_at);
CREATE INDEX IF NOT EXISTS idx_core_trash_entity_active
    ON core_trash_items(entity_type, entity_id, status);
CREATE INDEX IF NOT EXISTS idx_core_trash_deleted_by
    ON core_trash_items(deleted_by_user_id);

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
