CREATE TABLE IF NOT EXISTS task_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    color VARCHAR(20) NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS task_steps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(80) NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_done TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_steps_name (name),
    UNIQUE KEY uq_task_steps_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tasks
    ADD COLUMN category_id INT UNSIGNED NULL AFTER client_id,
    ADD COLUMN step_id INT UNSIGNED NULL AFTER category_id;

INSERT INTO task_steps (name, slug, sort_order, is_done, is_active)
VALUES
    ('Por Hacer', 'por_hacer', 10, 0, 1),
    ('En Progreso', 'en_progreso', 20, 0, 1),
    ('Review', 'review', 30, 0, 1),
    ('Realizada', 'realizada', 40, 1, 1)
ON DUPLICATE KEY UPDATE
    sort_order = VALUES(sort_order),
    is_done = VALUES(is_done),
    is_active = VALUES(is_active),
    updated_at = CURRENT_TIMESTAMP;

UPDATE tasks t
LEFT JOIN task_steps s_hacer ON s_hacer.slug = 'por_hacer'
LEFT JOIN task_steps s_prog ON s_prog.slug = 'en_progreso'
LEFT JOIN task_steps s_rev ON s_rev.slug = 'review'
LEFT JOIN task_steps s_done ON s_done.slug = 'realizada'
SET t.step_id = CASE
    WHEN t.step_id IS NOT NULL THEN t.step_id
    WHEN t.status IN ('en_progreso') THEN s_prog.id
    WHEN t.status IN ('review') THEN s_rev.id
    WHEN t.status IN ('realizada', 'completada') THEN s_done.id
    ELSE s_hacer.id
END
WHERE t.step_id IS NULL;

UPDATE tasks t
JOIN task_steps s_default ON s_default.slug = 'por_hacer'
SET t.step_id = s_default.id
WHERE t.step_id IS NULL;

ALTER TABLE tasks
    ADD INDEX idx_tasks_category_id (category_id),
    ADD INDEX idx_tasks_step_id (step_id),
    ADD CONSTRAINT fk_tasks_category
        FOREIGN KEY (category_id) REFERENCES task_categories(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT fk_tasks_step
        FOREIGN KEY (step_id) REFERENCES task_steps(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

