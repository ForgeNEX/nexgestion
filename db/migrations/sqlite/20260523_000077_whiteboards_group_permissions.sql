CREATE TABLE IF NOT EXISTS core_whiteboard_group_permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    whiteboard_id INTEGER NOT NULL,
    group_id INTEGER NOT NULL,
    can_edit INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (whiteboard_id, group_id),
    FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_whiteboard_group_permissions_board ON core_whiteboard_group_permissions(whiteboard_id);
CREATE INDEX IF NOT EXISTS idx_whiteboard_group_permissions_group ON core_whiteboard_group_permissions(group_id);
