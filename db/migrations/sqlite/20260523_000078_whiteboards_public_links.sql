CREATE TABLE IF NOT EXISTS core_whiteboard_public_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    whiteboard_id INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at TEXT NULL,
    FOREIGN KEY (whiteboard_id) REFERENCES core_whiteboards(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_whiteboard_public_board
ON core_whiteboard_public_links(whiteboard_id);
