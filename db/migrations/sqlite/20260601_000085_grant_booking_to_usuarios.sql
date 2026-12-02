INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
SELECT 'booking', g.id, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM "groups" g
LEFT JOIN module_group_access a
  ON a.module_slug = 'booking'
 AND a.group_id = g.id
WHERE lower(trim(g.name)) = 'usuarios'
  AND a.id IS NULL;

UPDATE module_group_access
SET can_access = 1,
    updated_at = CURRENT_TIMESTAMP
WHERE module_slug = 'booking'
  AND group_id IN (
    SELECT id
    FROM "groups"
    WHERE lower(trim(name)) = 'usuarios'
  );

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'booking', g.id, perms.permission_key, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM "groups" g
JOIN (
  SELECT 'booking_panel.ver' AS permission_key
  UNION ALL SELECT 'booking_panel.gestionar'
) perms
LEFT JOIN module_group_permissions p
  ON p.module_slug = 'booking'
 AND p.group_id = g.id
 AND p.permission_key = perms.permission_key
WHERE lower(trim(g.name)) = 'usuarios'
  AND p.id IS NULL;

UPDATE module_group_permissions
SET is_allowed = 1,
    updated_at = CURRENT_TIMESTAMP
WHERE module_slug = 'booking'
  AND permission_key IN ('booking_panel.ver', 'booking_panel.gestionar')
  AND group_id IN (
    SELECT id
    FROM "groups"
    WHERE lower(trim(name)) = 'usuarios'
  );
