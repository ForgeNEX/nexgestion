CREATE TABLE IF NOT EXISTS task_thread_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_task_thread_task_created ON task_thread_messages(task_id, created_at);
CREATE INDEX IF NOT EXISTS idx_task_thread_user ON task_thread_messages(user_id);

CREATE TABLE IF NOT EXISTS task_notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    task_id INTEGER NULL,
    type TEXT NOT NULL DEFAULT 'task_update',
    title TEXT NOT NULL,
    detail TEXT NULL,
    href TEXT NULL,
    created_by_user_id INTEGER NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_task_notifications_user_read_created ON task_notifications(user_id, is_read, created_at);
CREATE INDEX IF NOT EXISTS idx_task_notifications_created ON task_notifications(created_at);
