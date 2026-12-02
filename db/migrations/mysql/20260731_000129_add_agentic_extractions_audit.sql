CREATE TABLE IF NOT EXISTS core_extraction_agent_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    record_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    actor_type VARCHAR(40) NOT NULL DEFAULT 'api',
    actor_reference VARCHAR(190) NOT NULL DEFAULT '',
    payload_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_extraction_agent_events_record_created (record_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
