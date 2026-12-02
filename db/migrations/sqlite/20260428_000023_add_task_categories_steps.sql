CREATE TABLE IF NOT EXISTS task_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    color TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS task_steps (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    slug TEXT NULL UNIQUE,
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_done INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE tasks ADD COLUMN category_id INTEGER NULL;
ALTER TABLE tasks ADD COLUMN step_id INTEGER NULL;

INSERT OR IGNORE INTO task_steps (name, slug, sort_order, is_done, is_active)
VALUES
    ('Por Hacer', 'por_hacer', 10, 0, 1),
    ('En Progreso', 'en_progreso', 20, 0, 1),
    ('Review', 'review', 30, 0, 1),
    ('Realizada', 'realizada', 40, 1, 1);

UPDATE tasks
SET step_id = (
    CASE
        WHEN status IN ('en_progreso') THEN (SELECT id FROM task_steps WHERE slug = 'en_progreso' LIMIT 1)
        WHEN status IN ('review') THEN (SELECT id FROM task_steps WHERE slug = 'review' LIMIT 1)
        WHEN status IN ('realizada', 'completada') THEN (SELECT id FROM task_steps WHERE slug = 'realizada' LIMIT 1)
        ELSE (SELECT id FROM task_steps WHERE slug = 'por_hacer' LIMIT 1)
    END
)
WHERE step_id IS NULL;

CREATE INDEX IF NOT EXISTS idx_tasks_category_id ON tasks (category_id);
CREATE INDEX IF NOT EXISTS idx_tasks_step_id ON tasks (step_id);

