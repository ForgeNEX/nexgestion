DELETE FROM module_group_permissions WHERE module_slug = 'tickets';
DELETE FROM module_group_access WHERE module_slug = 'tickets';
DELETE FROM modules WHERE slug = 'tickets';
