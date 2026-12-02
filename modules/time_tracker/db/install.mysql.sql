CREATE TABLE IF NOT EXISTS mod_time_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL COMMENT 'Usuario del staff que registra el tiempo',
    client_id INT UNSIGNED NULL COMMENT 'Cliente asociado',
    prospect_id INT UNSIGNED NULL COMMENT 'Lead asociado',
    start_at DATETIME NOT NULL,
    end_at DATETIME NULL DEFAULT NULL,
    duration_sec INT NULL DEFAULT NULL,
    start_note TEXT NULL DEFAULT NULL,
    end_note TEXT NULL DEFAULT NULL,
    status ENUM('running','stopped') NOT NULL DEFAULT 'running',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_time_user (user_id),
    KEY idx_mod_time_client (client_id),
    KEY idx_mod_time_prospect (prospect_id),
    KEY idx_mod_time_status (status),
    CONSTRAINT fk_mod_time_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_time_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_mod_time_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mod_time_entries
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
