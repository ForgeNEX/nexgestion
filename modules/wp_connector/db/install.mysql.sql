CREATE TABLE IF NOT EXISTS wp_connector_sites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_key VARCHAR(80) NOT NULL,
    site_name VARCHAR(160) NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    mode VARCHAR(20) NOT NULL DEFAULT 'pull',
    auth_type VARCHAR(30) NOT NULL DEFAULT 'application_password',
    auth_user VARCHAR(190) NULL,
    auth_secret TEXT NULL,
    webhook_secret VARCHAR(190) NULL,
    last_pull_at DATETIME NULL,
    last_push_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wp_connector_site_key (site_key),
    KEY idx_wp_connector_sites_active (is_active),
    CONSTRAINT fk_wp_connector_sites_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_connector_sync_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_id INT UNSIGNED NOT NULL,
    run_type VARCHAR(20) NOT NULL DEFAULT 'pull',
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    entity VARCHAR(40) NOT NULL DEFAULT 'all',
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    stats_json LONGTEXT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wp_connector_runs_site_created (site_id, created_at),
    KEY idx_wp_connector_runs_status (status),
    CONSTRAINT fk_wp_connector_runs_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_connector_webhook_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_id INT UNSIGNED NULL,
    event_id VARCHAR(120) NOT NULL,
    event_type VARCHAR(120) NOT NULL,
    signature VARCHAR(255) NULL,
    payload LONGTEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'received',
    processed_at DATETIME NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wp_connector_event_id (event_id),
    KEY idx_wp_connector_webhooks_status (status),
    KEY idx_wp_connector_webhooks_site (site_id),
    CONSTRAINT fk_wp_connector_webhooks_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_connector_checkpoints (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_id INT UNSIGNED NOT NULL,
    entity VARCHAR(50) NOT NULL,
    checkpoint_value VARCHAR(190) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wp_connector_checkpoint (site_id, entity),
    CONSTRAINT fk_wp_connector_checkpoints_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_connector_client_map (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_id INT UNSIGNED NOT NULL,
    external_customer_id VARCHAR(80) NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wp_connector_client_map (site_id, external_customer_id),
    KEY idx_wp_connector_client_map_client (client_id),
    CONSTRAINT fk_wp_connector_client_map_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
    CONSTRAINT fk_wp_connector_client_map_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wp_connector_order_map (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    site_id INT UNSIGNED NOT NULL,
    external_order_id VARCHAR(80) NOT NULL,
    external_customer_id VARCHAR(80) NULL,
    local_client_id INT UNSIGNED NULL,
    order_number VARCHAR(80) NULL,
    order_status VARCHAR(40) NULL,
    total_amount DECIMAL(12,2) NULL,
    currency VARCHAR(12) NULL,
    payload_json LONGTEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wp_connector_order_map (site_id, external_order_id),
    KEY idx_wp_connector_order_map_client (local_client_id),
    CONSTRAINT fk_wp_connector_order_map_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
    CONSTRAINT fk_wp_connector_order_map_client FOREIGN KEY (local_client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
