CREATE TABLE IF NOT EXISTS core_note_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL,
    tag TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_note_tags_note ON core_note_tags (note_id);
CREATE INDEX IF NOT EXISTS idx_core_note_tags_tag ON core_note_tags (tag);
CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_tags_note_tag ON core_note_tags (note_id, tag);

