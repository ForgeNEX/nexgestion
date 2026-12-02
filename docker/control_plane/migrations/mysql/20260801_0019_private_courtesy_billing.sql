-- Contratos privados para convertir una cortesía administrativa en una oferta
-- cerrada por tenant sin alterar el catálogo comercial global.
CREATE TABLE IF NOT EXISTS tenant_private_billing_contracts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_request_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NULL,
    billing_account_id BIGINT UNSIGNED NULL,
    billing_subscription_id BIGINT UNSIGNED NULL,
    contract_kind VARCHAR(40) NOT NULL DEFAULT 'admin_courtesy',
    status VARCHAR(30) NOT NULL DEFAULT 'draft',
    contract_note VARCHAR(500) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    stripe_checkout_session_id VARCHAR(190) NULL,
    stripe_subscription_id VARCHAR(190) NULL,
    checkout_url VARCHAR(1024) NULL,
    link_sent_at DATETIME NULL,
    link_expires_at DATETIME NULL,
    activation_deadline_at DATETIME NULL,
    reminder_sent_at DATETIME NULL,
    activated_at DATETIME NULL,
    suspended_at DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_private_contract_checkout (stripe_checkout_session_id),
    UNIQUE KEY uniq_private_contract_subscription (stripe_subscription_id),
    KEY idx_private_contract_tenant_status (tenant_request_id, status),
    KEY idx_private_contract_deadline (status, activation_deadline_at),
    KEY idx_private_contract_link_expiry (status, link_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_private_billing_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    contract_id BIGINT UNSIGNED NOT NULL,
    line_kind VARCHAR(20) NOT NULL,
    label VARCHAR(190) NOT NULL,
    module_slug VARCHAR(120) NULL,
    amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    stripe_product_id VARCHAR(190) NULL,
    stripe_price_id VARCHAR(190) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    stripe_invoice_id VARCHAR(190) NULL,
    charged_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_private_billing_lines_contract (contract_id, status),
    KEY idx_private_billing_lines_invoice (stripe_invoice_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
