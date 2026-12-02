CREATE TABLE IF NOT EXISTS core_entity_ratings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(32) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_core_entity_ratings_entity (entity_type, entity_id),
    KEY idx_core_entity_ratings_updated_by (updated_by),
    KEY idx_core_entity_ratings_rating (rating)
);
