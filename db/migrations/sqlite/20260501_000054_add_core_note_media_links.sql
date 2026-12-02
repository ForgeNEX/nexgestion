CREATE TABLE IF NOT EXISTS core_note_media_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL,
    media_id INTEGER NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_note_media_links_note_media
ON core_note_media_links (note_id, media_id);

CREATE INDEX IF NOT EXISTS idx_core_note_media_links_note
ON core_note_media_links (note_id);

