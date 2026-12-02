CREATE TABLE IF NOT EXISTS email_campaign_suppressions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    reason_key VARCHAR(64) NOT NULL,
    source_provider VARCHAR(40) NULL,
    source_event VARCHAR(64) NULL,
    source_campaign_id INT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ecs_email (email),
    INDEX idx_ecs_active (is_active),
    INDEX idx_ecs_reason (reason_key),
    INDEX idx_ecs_campaign (source_campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
