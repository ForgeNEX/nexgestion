CREATE TABLE IF NOT EXISTS billing_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    service_code VARCHAR(80) NOT NULL,
    name VARCHAR(190) NOT NULL,
    service_kind VARCHAR(30) NOT NULL,
    stripe_product_id VARCHAR(190) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_billing_services_code (service_code),
    KEY idx_billing_services_kind_status (service_kind, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    billing_service_id BIGINT UNSIGNED NOT NULL,
    offer_code VARCHAR(100) NOT NULL,
    name VARCHAR(190) NOT NULL,
    sales_channel VARCHAR(20) NOT NULL,
    currency CHAR(3) NOT NULL,
    amount_cents INT UNSIGNED NOT NULL,
    billing_interval VARCHAR(20) NOT NULL DEFAULT 'month',
    trial_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
    stripe_price_id VARCHAR(190) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'published',
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_at DATETIME NULL,
    UNIQUE KEY uniq_billing_offers_code (offer_code),
    UNIQUE KEY uniq_billing_offers_stripe_price (stripe_price_id),
    KEY idx_billing_offers_service_status (billing_service_id, status),
    KEY idx_billing_offers_channel_status (sales_channel, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_type VARCHAR(20) NOT NULL,
    partner_id BIGINT UNSIGNED NULL,
    contact_email VARCHAR(190) NOT NULL,
    stripe_customer_id VARCHAR(190) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_billing_accounts_stripe_customer (stripe_customer_id),
    UNIQUE KEY uniq_billing_accounts_partner (partner_id),
    KEY idx_billing_accounts_type_status (account_type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    billing_account_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NULL,
    stripe_subscription_id VARCHAR(190) NULL,
    stripe_checkout_session_id VARCHAR(190) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending_checkout',
    trial_ends_at DATETIME NULL,
    current_period_ends_at DATETIME NULL,
    cancel_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_billing_subscriptions_stripe_subscription (stripe_subscription_id),
    UNIQUE KEY uniq_billing_subscriptions_checkout (stripe_checkout_session_id),
    KEY idx_billing_subscriptions_account_status (billing_account_id, status),
    KEY idx_billing_subscriptions_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_entitlements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    billing_subscription_id BIGINT UNSIGNED NULL,
    billing_offer_id BIGINT UNSIGNED NULL,
    entitlement_code VARCHAR(100) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_entitlements_tenant_code (tenant_id, entitlement_code),
    KEY idx_tenant_entitlements_subscription_status (billing_subscription_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_webhook_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stripe_event_id VARCHAR(190) NOT NULL,
    event_type VARCHAR(120) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    processing_status VARCHAR(20) NOT NULL DEFAULT 'received',
    processed_at DATETIME NULL,
    error_detail TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_billing_webhook_events_event (stripe_event_id),
    KEY idx_billing_webhook_events_status_created (processing_status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS billing_offer_id BIGINT UNSIGNED NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS billing_account_id BIGINT UNSIGNED NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS billing_subscription_id BIGINT UNSIGNED NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS billing_checkout_session_id VARCHAR(190) NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS billing_status VARCHAR(30) NOT NULL DEFAULT 'pending';
ALTER TABLE tenant_requests ADD KEY idx_tenant_requests_billing_status (billing_status);
