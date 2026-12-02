CREATE TABLE IF NOT EXISTS core_entity_ratings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    rating INTEGER NOT NULL DEFAULT 0,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_entity_ratings_entity
    ON core_entity_ratings (entity_type, entity_id);

CREATE INDEX IF NOT EXISTS idx_core_entity_ratings_updated_by
    ON core_entity_ratings (updated_by);

CREATE INDEX IF NOT EXISTS idx_core_entity_ratings_rating
    ON core_entity_ratings (rating);
