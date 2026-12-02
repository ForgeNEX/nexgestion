CREATE TABLE IF NOT EXISTS notification_entities (
    notification_id INT UNSIGNED NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id, entity_type, entity_id),
    INDEX idx_notification_entities_entity (entity_type, entity_id),
    CONSTRAINT fk_notification_entities_notification
        FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
