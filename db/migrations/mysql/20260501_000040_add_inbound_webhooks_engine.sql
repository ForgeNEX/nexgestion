CREATE TABLE IF NOT EXISTS webhook_inbound_mappings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    event_name VARCHAR(120) NOT NULL,
    target_entity ENUM('prospect', 'client', 'task') NOT NULL,
    field_map_json JSON NOT NULL,
    transformation_rules_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_inbound_event_active (event_name, is_active),
    INDEX idx_inbound_target (target_entity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inbound_events_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mapping_id INT UNSIGNED NULL,
    event_name VARCHAR(120) NOT NULL,
    status ENUM('processed', 'failed', 'ignored') NOT NULL DEFAULT 'processed',
    message VARCHAR(255) NULL,
    payload_json LONGTEXT NULL,
    created_entity_type VARCHAR(32) NULL,
    created_entity_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inbound_log_event_created (event_name, created_at),
    INDEX idx_inbound_log_status_created (status, created_at),
    CONSTRAINT fk_inbound_log_mapping FOREIGN KEY (mapping_id) REFERENCES webhook_inbound_mappings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
