CREATE TABLE IF NOT EXISTS core_media_collections (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug                VARCHAR(120) NOT NULL,
    name                VARCHAR(190) NOT NULL,
    module_slug         VARCHAR(120) NULL,
    entity_type_prefix  VARCHAR(120) NOT NULL,
    default_entity_id   BIGINT NULL,
    is_active           TINYINT(1) NOT NULL DEFAULT 1,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_core_media_collections_slug (slug),
    INDEX idx_core_media_collections_module (module_slug),
    INDEX idx_core_media_collections_prefix (entity_type_prefix)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'general', 'General', NULL, '', NULL, 1
WHERE NOT EXISTS (
    SELECT 1 FROM core_media_collections WHERE slug = 'general'
);
