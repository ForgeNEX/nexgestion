CREATE TABLE IF NOT EXISTS core_whiteboards (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(190) NOT NULL,
    description TEXT NULL,
    scene_json LONGTEXT NULL,
    scene_version VARCHAR(32) NOT NULL DEFAULT 'fabric-v1',
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_whiteboards_client (client_id),
    KEY idx_whiteboards_prospect (prospect_id),
    KEY idx_whiteboards_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

