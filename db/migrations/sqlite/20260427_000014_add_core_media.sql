CREATE TABLE IF NOT EXISTS core_media (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    filename        TEXT NOT NULL,
    original_name   TEXT NOT NULL,
    mime_type       TEXT NOT NULL,
    size            INTEGER NOT NULL DEFAULT 0,
    path            TEXT NOT NULL,
    thumbnail_path  TEXT NULL,
    uploaded_by     INTEGER NULL,
    entity_type     TEXT NULL,
    entity_id       INTEGER NULL,
    access_scope    TEXT NOT NULL DEFAULT 'owner_admin',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_core_media_entity ON core_media (entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_core_media_uploaded_by ON core_media (uploaded_by);
CREATE INDEX IF NOT EXISTS idx_core_media_scope ON core_media (access_scope);
CREATE INDEX IF NOT EXISTS idx_core_media_created ON core_media (created_at);
