INSERT INTO groups (name, description)
VALUES ('Usuarios', 'Acceso estándar para gestión operativa')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);

UPDATE users
SET group_id = (SELECT id FROM groups WHERE name = 'Usuarios' LIMIT 1)
WHERE group_id IS NULL OR group_id <= 0;

ALTER TABLE users
    DROP FOREIGN KEY fk_users_group,
    MODIFY group_id INT UNSIGNED NOT NULL,
    ADD CONSTRAINT fk_users_group_required
    FOREIGN KEY (group_id) REFERENCES groups(id)
    ON DELETE RESTRICT;
