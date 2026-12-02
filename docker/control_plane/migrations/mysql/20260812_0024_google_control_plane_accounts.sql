CREATE TABLE IF NOT EXISTS google_control_login_states (
    state_token VARCHAR(190) NOT NULL PRIMARY KEY,
    code_verifier VARCHAR(255) NOT NULL,
    purpose VARCHAR(30) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_google_control_login_states_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS google_control_registration_claims (
    claim_token VARCHAR(190) NOT NULL PRIMARY KEY,
    google_subject VARCHAR(255) NOT NULL,
    email VARCHAR(190) NOT NULL,
    display_name VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_google_control_registration_subject (google_subject),
    KEY idx_google_control_registration_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS control_plane_external_identities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(40) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    email_snapshot VARCHAR(190) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_control_plane_external_identity (provider, subject),
    KEY idx_control_plane_external_identity_user (user_id),
    CONSTRAINT fk_control_plane_external_identity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
