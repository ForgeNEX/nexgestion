ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_hash VARCHAR(255) NULL;
ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_failures INT NOT NULL DEFAULT 0;
ALTER TABLE time_clock_staff ADD COLUMN kiosk_pin_locked_until DATETIME NULL;
CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(120) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    status ENUM('active','revoked') NOT NULL DEFAULT 'active',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_kiosk_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
