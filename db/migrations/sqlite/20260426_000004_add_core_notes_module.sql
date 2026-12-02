CREATE TABLE IF NOT EXISTS core_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    content TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'General',
    source_type TEXT NOT NULL DEFAULT 'manual',
    source_module TEXT NULL,
    source_ref TEXT NULL,
    is_editable INTEGER NOT NULL DEFAULT 1,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    task_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS core_note_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (note_id, user_id),
    FOREIGN KEY (note_id) REFERENCES core_notes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_core_notes_created_at ON core_notes(created_at);
CREATE INDEX IF NOT EXISTS idx_core_notes_category ON core_notes(category);
CREATE INDEX IF NOT EXISTS idx_core_notes_source ON core_notes(source_type, source_module);
CREATE INDEX IF NOT EXISTS idx_core_notes_client ON core_notes(client_id);
CREATE INDEX IF NOT EXISTS idx_core_notes_prospect ON core_notes(prospect_id);
CREATE INDEX IF NOT EXISTS idx_core_notes_task ON core_notes(task_id);
CREATE INDEX IF NOT EXISTS idx_core_note_assignments_user ON core_note_assignments(user_id);
