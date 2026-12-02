CREATE TABLE IF NOT EXISTS mobile_push_devices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    audience VARCHAR(24) NOT NULL DEFAULT 'staff',
    platform VARCHAR(24) NOT NULL,
    token TEXT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    device_id VARCHAR(191) NULL,
    app_version VARCHAR(80) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mobile_push_devices_token_hash (token_hash),
    INDEX idx_mobile_push_devices_user_active (user_id, audience, is_active),
    INDEX idx_mobile_push_devices_device (device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
