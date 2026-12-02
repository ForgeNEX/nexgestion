CREATE TABLE IF NOT EXISTS core_integration_secrets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(120) NOT NULL,
    secret_key VARCHAR(120) NOT NULL,
    secret_value_enc TEXT NOT NULL,
    created_by_user_id INT UNSIGNED NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_core_integration_secret UNIQUE (provider, secret_key),
    INDEX idx_core_integration_provider (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_integration_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(120) NOT NULL,
    operation VARCHAR(120) NOT NULL,
    endpoint TEXT NULL,
    method VARCHAR(10) NOT NULL DEFAULT 'GET',
    status_code INT NULL,
    is_success TINYINT(1) NOT NULL DEFAULT 0,
    attempt SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    response_excerpt TEXT NULL,
    request_id VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_core_integration_logs_provider (provider),
    INDEX idx_core_integration_logs_created_at (created_at),
    INDEX idx_core_integration_logs_success (is_success)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
