CREATE TABLE IF NOT EXISTS tenant_request_modules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_request_id BIGINT UNSIGNED NOT NULL,
    module_slug VARCHAR(120) NOT NULL,
    module_name VARCHAR(190) NOT NULL,
    module_version VARCHAR(60) NOT NULL,
    billing_type VARCHAR(20) NOT NULL DEFAULT 'one_time',
    amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    sales_channels VARCHAR(80) NOT NULL DEFAULT '',
    selected_by_role VARCHAR(30) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_request_modules_request_slug (tenant_request_id, module_slug),
    KEY idx_tenant_request_modules_slug (module_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
