CREATE TABLE IF NOT EXISTS hestia_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    host VARCHAR(255) NOT NULL,
    port INT NOT NULL DEFAULT 8083,
    api_user VARCHAR(255) NOT NULL,
    api_password VARCHAR(255) NOT NULL,
    auth_mode VARCHAR(20) NOT NULL DEFAULT 'legacy',
    ssl_verify TINYINT(1) NOT NULL DEFAULT 0,
    cache_ttl_minutes INT NOT NULL DEFAULT 30,
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE hestia_settings
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE hestia_settings
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

CREATE TABLE IF NOT EXISTS hestia_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    hestia_username VARCHAR(255) NOT NULL,
    sftp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    sftp_host VARCHAR(255) NULL,
    sftp_port INT NULL DEFAULT 22,
    sftp_user VARCHAR(255) NULL,
    sftp_pass VARCHAR(255) NULL,
    sftp_home VARCHAR(255) NULL,
    last_sync DATETIME NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_hestia_accounts_client (client_id),
    KEY idx_hestia_accounts_username (hestia_username),
    UNIQUE KEY uq_hestia_client_user (client_id, hestia_username),
    CONSTRAINT fk_hestia_accounts_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hestia_cache_snapshots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    hestia_username VARCHAR(255) NOT NULL,
    snapshot_type VARCHAR(40) NOT NULL DEFAULT 'summary',
    payload_json LONGTEXT NULL,
    fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_hestia_cache (client_id, hestia_username, snapshot_type),
    KEY idx_hestia_cache_client (client_id),
    KEY idx_hestia_cache_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE hestia_accounts
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE hestia_accounts
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- Normalizar las FKs si ya existían con otro tipo (hacerlas consistentes con clients.id INT UNSIGNED)
-- (El instalador es idempotente)
