CREATE TABLE IF NOT EXISTS core_layouts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    scope TEXT NOT NULL,
    scope_entity_id INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER NULL,
    group_id INTEGER NULL,
    breakpoint TEXT NOT NULL DEFAULT 'desktop',
    layout_json TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
    UNIQUE(scope, scope_entity_id, user_id, group_id, breakpoint)
);

CREATE INDEX IF NOT EXISTS idx_core_layouts_scope ON core_layouts(scope, scope_entity_id);
CREATE INDEX IF NOT EXISTS idx_core_layouts_user ON core_layouts(user_id);
CREATE INDEX IF NOT EXISTS idx_core_layouts_group ON core_layouts(group_id);