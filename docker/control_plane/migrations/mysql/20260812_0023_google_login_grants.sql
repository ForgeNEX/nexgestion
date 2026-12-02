CREATE TABLE IF NOT EXISTS google_login_states (
    state_token VARCHAR(190) NOT NULL PRIMARY KEY,
    code_verifier VARCHAR(255) NOT NULL,
    tenant_slug VARCHAR(190) NOT NULL,
    audience VARCHAR(20) NOT NULL,
    return_url VARCHAR(500) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_google_login_states_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS google_login_grants (
    grant_token VARCHAR(190) NOT NULL PRIMARY KEY,
    tenant_slug VARCHAR(190) NOT NULL,
    audience VARCHAR(20) NOT NULL,
    google_subject VARCHAR(255) NOT NULL,
    email VARCHAR(190) NOT NULL,
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    display_name VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    redeemed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_google_login_grants_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
