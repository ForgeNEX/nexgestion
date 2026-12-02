-- Matriz por defecto de permisos finos para API & Webhooks
-- Regla:
-- 1) Grupos admin con configuracion_api.ver => acceso completo
-- 2) Resto de grupos con configuracion_api.ver => general + webhooks + inbound + salud + referencia
-- 3) Keys queda solo para admin por defecto

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, perm.permission_key, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
JOIN "groups" g
  ON g.id = p.group_id
JOIN (
    SELECT 'configuracion_api.ver_general' AS permission_key
    UNION ALL SELECT 'configuracion_api.ver_keys'
    UNION ALL SELECT 'configuracion_api.ver_webhooks'
    UNION ALL SELECT 'configuracion_api.ver_inbound'
    UNION ALL SELECT 'configuracion_api.ver_salud'
    UNION ALL SELECT 'configuracion_api.ver_referencia'
) perm
LEFT JOIN module_group_permissions x
  ON x.module_slug = 'crm_core'
 AND x.group_id = p.group_id
 AND x.permission_key = perm.permission_key
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion_api.ver'
  AND p.is_allowed = 1
  AND (
      LOWER(TRIM(g.name)) IN ('administrador', 'admin', 'administrator')
      OR perm.permission_key <> 'configuracion_api.ver_keys'
  )
  AND x.id IS NULL;
