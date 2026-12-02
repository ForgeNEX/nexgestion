CREATE TABLE IF NOT EXISTS tenant_invitations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invited_by_user_id BIGINT UNSIGNED NOT NULL,
    invited_by_role VARCHAR(40) NOT NULL DEFAULT 'partner',
    partner_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    recipient_name VARCHAR(190) NULL,
    token_hash VARCHAR(64) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    expires_at DATETIME NOT NULL,
    accepted_at DATETIME NULL,
    consumed_at DATETIME NULL,
    request_id BIGINT UNSIGNED NULL,
    accepted_slug VARCHAR(190) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_invitations_token_hash (token_hash),
    KEY idx_tenant_invitations_partner_id (partner_id),
    KEY idx_tenant_invitations_status_expires_at (status, expires_at),
    KEY idx_tenant_invitations_request_id (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_requests
    ADD COLUMN IF NOT EXISTS source_type VARCHAR(40) NOT NULL DEFAULT 'partner_manual' AFTER approval_status;
