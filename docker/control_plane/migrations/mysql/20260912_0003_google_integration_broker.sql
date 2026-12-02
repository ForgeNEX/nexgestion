CREATE TABLE IF NOT EXISTS google_integration_states (
    state_token VARCHAR(190) NOT NULL PRIMARY KEY,
    code_verifier VARCHAR(255) NOT NULL,
    tenant_slug VARCHAR(190) NOT NULL,
    actor_ref VARCHAR(20) NOT NULL,
    capability VARCHAR(60) NOT NULL,
    completion_ref VARCHAR(190) NOT NULL,
    return_url VARCHAR(500) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_google_integration_states_completion (completion_ref),
    KEY idx_google_integration_states_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS google_integration_grants (
    completion_ref VARCHAR(190) NOT NULL PRIMARY KEY,
    tenant_slug VARCHAR(190) NOT NULL,
    actor_ref VARCHAR(20) NOT NULL,
    capability VARCHAR(60) NOT NULL,
    google_subject VARCHAR(255) NOT NULL,
    scopes TEXT NOT NULL,
    refresh_token_encrypted TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    redeemed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_google_integration_grants_expiry (expires_at),
    KEY idx_google_integration_grants_tenant_actor (tenant_slug, actor_ref, capability)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
