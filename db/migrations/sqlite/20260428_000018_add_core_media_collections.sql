CREATE TABLE IF NOT EXISTS core_media_collections (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    slug                TEXT NOT NULL UNIQUE,
    name                TEXT NOT NULL,
    module_slug         TEXT NULL,
    entity_type_prefix  TEXT NOT NULL,
    default_entity_id   INTEGER NULL,
    is_active           INTEGER NOT NULL DEFAULT 1,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_media_collections_module ON core_media_collections (module_slug);
CREATE INDEX IF NOT EXISTS idx_core_media_collections_prefix ON core_media_collections (entity_type_prefix);

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'general', 'General', NULL, '', NULL, 1
WHERE NOT EXISTS (
    SELECT 1 FROM core_media_collections WHERE slug = 'general'
);
