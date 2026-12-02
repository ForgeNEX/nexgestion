-- Reglas comerciales editables por nivel de partner y fotografías inmutables
-- de cada contrato creado antes de pasar a Stripe.
CREATE TABLE IF NOT EXISTS partner_discount_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    partner_tier VARCHAR(20) NOT NULL,
    applies_to VARCHAR(20) NOT NULL,
    min_amount_cents INT UNSIGNED NULL,
    max_amount_cents INT UNSIGNED NULL,
    discount_type VARCHAR(20) NOT NULL DEFAULT 'percent',
    discount_value DECIMAL(10,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archived_at DATETIME NULL,
    KEY idx_partner_discount_rules_lookup (partner_tier, applies_to, status, min_amount_cents, max_amount_cents)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_request_billing_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tenant_request_id BIGINT UNSIGNED NOT NULL,
    line_kind VARCHAR(20) NOT NULL,
    module_slug VARCHAR(120) NULL,
    label VARCHAR(190) NOT NULL,
    billing_offer_id BIGINT UNSIGNED NULL,
    stripe_price_id VARCHAR(190) NULL,
    billing_type VARCHAR(20) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    list_amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
    discount_rule_id BIGINT UNSIGNED NULL,
    discount_type VARCHAR(20) NULL,
    discount_value DECIMAL(10,2) NULL,
    discount_amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
    net_amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'selected',
    stripe_invoice_id VARCHAR(190) NULL,
    charged_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_request_billing_lines_request_kind_module (tenant_request_id, line_kind, module_slug),
    KEY idx_tenant_request_billing_lines_invoice_status (stripe_invoice_id, status),
    KEY idx_tenant_request_billing_lines_request_status (tenant_request_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS partner_tier_snapshot VARCHAR(20) NULL;
ALTER TABLE tenant_requests ADD COLUMN IF NOT EXISTS contract_locked_at DATETIME NULL;
ALTER TABLE billing_subscriptions ADD COLUMN IF NOT EXISTS stripe_coupon_id VARCHAR(190) NULL;

CREATE TABLE IF NOT EXISTS stripe_discount_coupons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    discount_type VARCHAR(20) NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    stripe_coupon_id VARCHAR(190) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_stripe_discount_coupon (discount_type, discount_value, currency),
    UNIQUE KEY uniq_stripe_discount_coupon_id (stripe_coupon_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
