INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'cliente_ficha.ver', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'cliente_ficha.ver'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'clientes.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'prospecto_ficha.ver', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'prospecto_ficha.ver'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'prospectos.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;
