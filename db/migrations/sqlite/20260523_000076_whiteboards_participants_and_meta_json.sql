CREATE TABLE IF NOT EXISTS core_whiteboard_participants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    whiteboard_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    can_edit INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (whiteboard_id, user_id),
    FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_whiteboard_participants_board ON core_whiteboard_participants(whiteboard_id);
CREATE INDEX IF NOT EXISTS idx_whiteboard_participants_user ON core_whiteboard_participants(user_id);
