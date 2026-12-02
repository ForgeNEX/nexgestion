INSERT OR IGNORE INTO groups (name, description)
VALUES ('Usuarios', 'Acceso estándar para gestión operativa');

UPDATE users
SET group_id = (SELECT id FROM groups WHERE name = 'Usuarios' LIMIT 1)
WHERE group_id IS NULL OR group_id <= 0;
