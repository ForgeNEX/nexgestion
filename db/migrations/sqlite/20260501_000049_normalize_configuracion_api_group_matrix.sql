-- Normalización operativa de matriz API por grupos existentes
-- Reglas:
-- 1) Si un grupo tiene configuracion_api.ver=1 => habilitar secciones base.
-- 2) configuracion_api.ver_keys solo para grupos admin.
-- 3) Si configuracion_api.ver=0 => deshabilitar secciones finas existentes.

-- A) Desactivar finos para grupos sin permiso general
UPDATE module_group_permissions
SET is_allowed = 0,
    updated_at = CURRENT_TIMESTAMP
WHERE module_slug = 'crm_core'
  AND permission_key IN (
    'configuracion_api.ver_general',
    'configuracion_api.ver_keys',
    'configuracion_api.ver_webhooks',
    'configuracion_api.ver_inbound',
    'configuracion_api.ver_salud',
    'configuracion_api.ver_referencia'
  )
  AND group_id IN (
    SELECT fine.group_id
    FROM module_group_permissions fine
    JOIN module_group_permissions root
      ON root.module_slug = 'crm_core'
     AND root.group_id = fine.group_id
     AND root.permission_key = 'configuracion_api.ver'
    WHERE fine.module_slug = 'crm_core'
      AND fine.permission_key IN (
        'configuracion_api.ver_general',
        'configuracion_api.ver_keys',
        'configuracion_api.ver_webhooks',
        'configuracion_api.ver_inbound',
        'configuracion_api.ver_salud',
        'configuracion_api.ver_referencia'
      )
      AND COALESCE(root.is_allowed, 0) = 0
  );

-- B) Crear finos faltantes para grupos con permiso general
INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, perm.permission_key,
       CASE
           WHEN perm.permission_key = 'configuracion_api.ver_keys'
                AND LOWER(TRIM(g.name)) NOT IN ('administrador','admin','administrator','superadmin','root')
               THEN 0
           ELSE 1
       END,
       CURRENT_TIMESTAMP,
       CURRENT_TIMESTAMP
FROM module_group_permissions p
JOIN "groups" g ON g.id = p.group_id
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
  AND x.id IS NULL;

-- C) Normalizar existentes en grupos con permiso general
UPDATE module_group_permissions
SET is_allowed = CASE
        WHEN permission_key = 'configuracion_api.ver_keys'
             AND group_id IN (
                 SELECT g.id
                 FROM "groups" g
                 WHERE LOWER(TRIM(g.name)) NOT IN ('administrador','admin','administrator','superadmin','root')
             )
          THEN 0
        ELSE 1
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE module_slug = 'crm_core'
  AND permission_key IN (
    'configuracion_api.ver_general',
    'configuracion_api.ver_keys',
    'configuracion_api.ver_webhooks',
    'configuracion_api.ver_inbound',
    'configuracion_api.ver_salud',
    'configuracion_api.ver_referencia'
  )
  AND group_id IN (
      SELECT p.group_id
      FROM module_group_permissions p
      WHERE p.module_slug = 'crm_core'
        AND p.permission_key = 'configuracion_api.ver'
        AND p.is_allowed = 1
  );
