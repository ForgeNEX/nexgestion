CREATE TABLE IF NOT EXISTS mod_it_companion_pairings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    pairing_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_it_companion_pairing_hash (pairing_hash),
    KEY idx_it_companion_pairing_asset (asset_id),
    CONSTRAINT fk_it_companion_pairing_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_it_companion_pairing_asset FOREIGN KEY (asset_id) REFERENCES mod_it_assets(id) ON DELETE CASCADE,
    CONSTRAINT fk_it_companion_pairing_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_companion_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    device_token_hash CHAR(64) NOT NULL,
    hostname VARCHAR(180) NULL,
    device_name VARCHAR(180) NULL,
    os_name VARCHAR(120) NULL,
    os_version VARCHAR(120) NULL,
    architecture VARCHAR(40) NULL,
    cpu_model VARCHAR(180) NULL,
    cpu_cores SMALLINT UNSIGNED NULL,
    ram_total_gb DECIMAL(10,2) NULL,
    serial_number VARCHAR(180) NULL,
    mac_address VARCHAR(80) NULL,
    agent_version VARCHAR(40) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    last_seen_at DATETIME NULL,
    last_inventory_at DATETIME NULL,
    last_ip VARCHAR(80) NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    rotated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_it_companion_device_asset (asset_id),
    UNIQUE KEY uq_it_companion_device_token (device_token_hash),
    KEY idx_it_companion_device_client (client_id),
    KEY idx_it_companion_device_status (status),
    CONSTRAINT fk_it_companion_device_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_it_companion_device_asset FOREIGN KEY (asset_id) REFERENCES mod_it_assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_companion_inventory (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    services_json JSON NULL,
    software_json JSON NULL,
    startup_json JSON NULL,
    services_count INT UNSIGNED NOT NULL DEFAULT 0,
    software_count INT UNSIGNED NOT NULL DEFAULT 0,
    startup_count INT UNSIGNED NOT NULL DEFAULT 0,
    payload_hash CHAR(64) NOT NULL,
    collected_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_it_companion_inventory_device (device_id),
    CONSTRAINT fk_it_companion_inventory_device FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_companion_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    cpu_percent DECIMAL(6,2) NULL,
    memory_percent DECIMAL(6,2) NULL,
    memory_used_gb DECIMAL(10,2) NULL,
    uptime_seconds BIGINT UNSIGNED NULL,
    disks_json JSON NULL,
    processes_json JSON NULL,
    network_json JSON NULL,
    battery_json JSON NULL,
    connections_count INT UNSIGNED NULL,
    local_ip VARCHAR(80) NULL,
    collected_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_companion_snapshot_device_date (device_id, collected_at),
    CONSTRAINT fk_it_companion_snapshot_device FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_companion_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'info',
    event_json JSON NULL,
    occurred_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_companion_event_device_date (device_id, occurred_at),
    CONSTRAINT fk_it_companion_event_device FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_companion_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    alert_key VARCHAR(140) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'warning',
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    title VARCHAR(180) NOT NULL,
    details_json JSON NULL,
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_companion_alert_device_status (device_id, status),
    KEY idx_it_companion_alert_last_seen (last_seen_at),
    CONSTRAINT fk_it_companion_alert_device FOREIGN KEY (device_id) REFERENCES mod_it_companion_devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_companion.ver', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_mantenimiento.ver'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;

INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
SELECT 'informatica_ti', group_id, 'it_companion.gestionar', is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM module_group_permissions
WHERE module_slug = 'informatica_ti' AND permission_key = 'it_mantenimiento.gestionar'
ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_at = CURRENT_TIMESTAMP;
