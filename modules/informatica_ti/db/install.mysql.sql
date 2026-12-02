-- Modulo Informatica TI
-- Fase 1: servicios por cliente + accesos rapidos.

CREATE TABLE IF NOT EXISTS mod_it_meta (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    meta_key VARCHAR(100) NOT NULL,
    meta_value TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_it_meta_key (meta_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mod_it_meta (meta_key, meta_value)
SELECT 'module_version', '0.1.0'
WHERE NOT EXISTS (
    SELECT 1 FROM mod_it_meta WHERE meta_key = 'module_version'
);

CREATE TABLE IF NOT EXISTS mod_it_client_services (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    service_name VARCHAR(180) NOT NULL,
    service_type VARCHAR(80) NOT NULL,
    billing_mode VARCHAR(40) NOT NULL DEFAULT 'recurrente',
    billing_cycle VARCHAR(20) NULL,
    recurrence_interval INT NOT NULL DEFAULT 1,
    recurrence_unit VARCHAR(20) NOT NULL DEFAULT 'month',
    started_at DATE NULL,
    last_billed_at DATE NULL,
    price_amount DECIMAL(12,2) NULL,
    next_charge_at DATE NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'activo',
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_it_services_client (client_id),
    KEY idx_mod_it_services_next_charge (next_charge_at),
    CONSTRAINT fk_mod_it_services_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_it_services_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_service_billing_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    billed_for_date DATE NOT NULL,
    billed_amount DECIMAL(12,2) NULL,
    currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
    status VARCHAR(30) NOT NULL DEFAULT 'facturado',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_billing_history_service (service_id),
    KEY idx_it_billing_history_client (client_id),
    KEY idx_it_billing_history_date (billed_for_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_license_providers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider_name VARCHAR(180) NOT NULL,
    website_url VARCHAR(500) NULL,
    payment_url VARCHAR(500) NULL,
    cost_notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_license_providers_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_license_catalog (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider_id INT UNSIGNED NOT NULL,
    software_name VARCHAR(200) NOT NULL,
    license_type VARCHAR(80) NOT NULL DEFAULT 'suscripcion',
    billing_model VARCHAR(30) NOT NULL DEFAULT 'vencimiento',
    term_months INT NULL,
    cost_price DECIMAL(12,2) NULL,
    sale_price DECIMAL(12,2) NULL,
    payment_url VARCHAR(500) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_license_catalog_provider (provider_id),
    KEY idx_it_license_catalog_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_client_licenses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    catalog_id INT UNSIGNED NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    purchase_date DATE NOT NULL,
    starts_at DATE NULL,
    expires_at DATE NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'activa',
    cost_unit_price DECIMAL(12,2) NULL,
    sale_unit_price DECIMAL(12,2) NULL,
    total_sale_amount DECIMAL(12,2) NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_client_licenses_client (client_id),
    KEY idx_it_client_licenses_catalog (catalog_id),
    KEY idx_it_client_licenses_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_assets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_type VARCHAR(60) NOT NULL,
    asset_name VARCHAR(180) NOT NULL,
    brand_model VARCHAR(180) NULL,
    serial_number VARCHAR(180) NULL,
    location_text VARCHAR(200) NULL,
    system_version VARCHAR(120) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'activo',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_assets_client (client_id),
    KEY idx_it_assets_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_maintenance_plans (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NULL,
    plan_title VARCHAR(220) NOT NULL,
    frequency_unit VARCHAR(20) NOT NULL DEFAULT 'month',
    frequency_interval INT NOT NULL DEFAULT 1,
    next_run_at DATE NULL,
    owner_user_id INT UNSIGNED NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'activa',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_plans_client (client_id),
    KEY idx_it_plans_next (next_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_maintenance_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NULL,
    plan_id INT UNSIGNED NULL,
    executed_at DATETIME NOT NULL,
    spent_minutes INT NOT NULL DEFAULT 0,
    result_status VARCHAR(30) NOT NULL DEFAULT 'completada',
    summary TEXT NULL,
    technician_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_it_logs_client (client_id),
    KEY idx_it_logs_executed (executed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_incidents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NULL,
    title VARCHAR(220) NOT NULL,
    priority VARCHAR(20) NOT NULL DEFAULT 'media',
    status VARCHAR(30) NOT NULL DEFAULT 'abierta',
    sla_target_at DATETIME NULL,
    root_cause TEXT NULL,
    resolution_notes TEXT NULL,
    opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_it_incidents_client (client_id),
    KEY idx_it_incidents_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_quick_access (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    access_label VARCHAR(160) NOT NULL,
    access_type VARCHAR(40) NOT NULL DEFAULT 'portal',
    target_url VARCHAR(500) NULL,
    host VARCHAR(200) NULL,
    port INT NULL,
    username VARCHAR(180) NULL,
    open_mode VARCHAR(20) NOT NULL DEFAULT 'external',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_it_access_client (client_id),
    KEY idx_mod_it_access_sort (client_id, sort_order),
    CONSTRAINT fk_mod_it_access_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_it_access_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_it_credentials (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    credential_label VARCHAR(180) NOT NULL,
    credential_type VARCHAR(40) NOT NULL DEFAULT 'otro',
    username VARCHAR(180) NULL,
    secret_value TEXT NULL,
    access_url VARCHAR(500) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mod_it_credentials_client (client_id),
    KEY idx_mod_it_credentials_type (credential_type),
    CONSTRAINT fk_mod_it_credentials_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_it_credentials_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
