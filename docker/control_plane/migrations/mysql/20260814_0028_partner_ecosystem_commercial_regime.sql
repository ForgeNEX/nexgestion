-- Clasificación explícita para el modelo Partner simplificado. Los contratos
-- existentes se conservan como legacy y no se cambian de pagador.
ALTER TABLE tenant_requests
    ADD COLUMN IF NOT EXISTS commercial_regime VARCHAR(40) NOT NULL DEFAULT 'legacy' AFTER source_type;

CREATE INDEX IF NOT EXISTS idx_tenant_requests_commercial_regime
    ON tenant_requests (commercial_regime, requester_user_id, created_at);

UPDATE tenant_requests
SET commercial_regime = 'legacy_partner_reseller'
WHERE commercial_regime = 'legacy' AND COALESCE(partner_id, 0) > 0;

UPDATE tenant_requests
SET commercial_regime = 'legacy_direct'
WHERE commercial_regime = 'legacy';

CREATE TABLE IF NOT EXISTS partner_courtesy_tenants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    partner_id BIGINT UNSIGNED NOT NULL,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    tenant_request_id BIGINT UNSIGNED NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'reserved',
    activated_at DATETIME NULL,
    direct_trial_started_at DATETIME NULL,
    converted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_partner_courtesy_tenants_partner (partner_id),
    UNIQUE KEY uniq_partner_courtesy_tenants_request (tenant_request_id),
    KEY idx_partner_courtesy_tenants_owner_status (owner_user_id, status),
    CONSTRAINT fk_partner_courtesy_tenants_partner
        FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE RESTRICT,
    CONSTRAINT fk_partner_courtesy_tenants_owner
        FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_partner_courtesy_tenants_request
        FOREIGN KEY (tenant_request_id) REFERENCES tenant_requests(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
