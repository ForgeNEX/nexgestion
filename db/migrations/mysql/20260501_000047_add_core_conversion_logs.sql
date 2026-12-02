CREATE TABLE IF NOT EXISTS core_conversion_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    staff_id INT UNSIGNED NULL,
    source_type VARCHAR(40) NOT NULL DEFAULT 'manual',
    source_id VARCHAR(120) NULL,
    days_to_convert INT UNSIGNED NOT NULL DEFAULT 0,
    metadata JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_conversion_source_created (source_type, created_at),
    INDEX idx_conversion_prospect (prospect_id),
    INDEX idx_conversion_client (client_id),
    INDEX idx_conversion_staff (staff_id)
);
