CREATE TABLE IF NOT EXISTS tenant_integration_clients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_slug VARCHAR(190) NOT NULL,
    client_id VARCHAR(190) NOT NULL,
    secret_encrypted TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    rotated_at DATETIME NULL,
    revoked_at DATETIME NULL,
    UNIQUE KEY uniq_tenant_integration_clients_slug (tenant_slug),
    UNIQUE KEY uniq_tenant_integration_clients_client (client_id),
    KEY idx_tenant_integration_clients_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
