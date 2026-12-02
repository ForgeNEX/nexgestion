CREATE TABLE IF NOT EXISTS core_media (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    filename        VARCHAR(190) NOT NULL,
    original_name   VARCHAR(255) NOT NULL,
    mime_type       VARCHAR(120) NOT NULL,
    size            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    path            VARCHAR(255) NOT NULL,
    thumbnail_path  VARCHAR(255) NULL,
    uploaded_by     INT UNSIGNED NULL,
    entity_type     VARCHAR(80) NULL,
    entity_id       BIGINT NULL,
    access_scope    VARCHAR(20) NOT NULL DEFAULT 'owner_admin',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_core_media_uploaded_by
        FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ON DELETE SET NULL,
    INDEX idx_core_media_entity (entity_type, entity_id),
    INDEX idx_core_media_uploaded_by (uploaded_by),
    INDEX idx_core_media_scope (access_scope),
    INDEX idx_core_media_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
