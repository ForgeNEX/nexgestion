CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    password_hash TEXT NOT NULL,
    role VARCHAR(20) NOT NULL,
    partner_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_users_email (email),
    KEY idx_users_partner_id (partner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partners (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    contact_email VARCHAR(190) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_partners_contact_email (contact_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    slug VARCHAR(190) NOT NULL,
    domain VARCHAR(255) NOT NULL,
    tenant_port VARCHAR(20) NOT NULL DEFAULT '8180',
    admin_name VARCHAR(190) NOT NULL,
    admin_email VARCHAR(190) NOT NULL,
    admin_password TEXT NULL,
    mariadb_container VARCHAR(190) NOT NULL DEFAULT 'nexgestion_mariadb',
    mariadb_root_password TEXT NULL,
    db_name VARCHAR(190) NULL,
    db_user VARCHAR(190) NULL,
    db_pass TEXT NULL,
    notify_email_to VARCHAR(190) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    provision_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tenant_requests_partner_id (partner_id),
    KEY idx_tenant_requests_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    slug VARCHAR(190) NOT NULL,
    domain VARCHAR(255) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    request_id BIGINT UNSIGNED NULL,
    approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    billing_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    billing_started_at DATETIME NULL,
    next_payment_due_at DATETIME NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenants_slug (slug),
    KEY idx_tenants_partner_id (partner_id),
    KEY idx_tenants_request_id (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS tenant_port VARCHAR(20) NOT NULL DEFAULT '8180';
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS admin_password TEXT NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS mariadb_container VARCHAR(190) NOT NULL DEFAULT 'nexgestion_mariadb';
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS mariadb_root_password TEXT NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS db_name VARCHAR(190) NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS db_user VARCHAR(190) NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS db_pass TEXT NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS notify_email_to VARCHAR(190) NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS provision_status VARCHAR(20) NOT NULL DEFAULT 'pending';
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'pending';

ALTER TABLE tenants ADD COLUMN IF NOT EXISTS request_id BIGINT UNSIGNED NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'pending';
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS billing_status VARCHAR(20) NOT NULL DEFAULT 'pending';
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS billing_started_at DATETIME NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS next_payment_due_at DATETIME NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS notes TEXT NULL;

