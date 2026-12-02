CREATE TABLE IF NOT EXISTS core_entity_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(80) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    operation VARCHAR(40) NOT NULL DEFAULT 'before_update',
    actor_user_id BIGINT UNSIGNED NULL,
    actor_label VARCHAR(190) NULL,
    payload_json LONGTEXT NOT NULL,
    diff_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_core_entity_snapshots_entity (entity_type, entity_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

