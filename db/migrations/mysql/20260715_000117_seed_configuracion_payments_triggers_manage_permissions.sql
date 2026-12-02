INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_pagos.gestionar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_pagos.gestionar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion_pagos.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'crm_core', p.group_id, 'configuracion_triggers.gestionar', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions p
LEFT JOIN module_group_permissions x
    ON x.module_slug = 'crm_core'
   AND x.group_id = p.group_id
   AND x.permission_key = 'configuracion_triggers.gestionar'
WHERE p.module_slug = 'crm_core'
  AND p.permission_key = 'configuracion_triggers.ver'
  AND p.is_allowed = 1
  AND x.id IS NULL;
