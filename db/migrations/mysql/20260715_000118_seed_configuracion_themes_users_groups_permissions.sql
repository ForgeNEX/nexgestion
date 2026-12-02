INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_temas.gestionar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_temas.gestionar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion_temas.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_usuarios.crear', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_usuarios.crear'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'usuarios.crear'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_usuarios.editar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_usuarios.editar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'usuarios.editar'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_usuarios.eliminar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_usuarios.eliminar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'usuarios.eliminar'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_grupos.crear', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_grupos.crear'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'grupos.crear'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_grupos.editar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_grupos.editar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'grupos.editar'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_grupos.eliminar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_grupos.eliminar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'grupos.eliminar'
  AND p.is_allowed = 1
  AND x.id IS NULL;
