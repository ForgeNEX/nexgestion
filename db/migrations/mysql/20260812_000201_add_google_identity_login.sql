CREATE TABLE IF NOT EXISTS auth_external_identities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(40) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    audience VARCHAR(20) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    email_snapshot VARCHAR(190) NULL,
    linked_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_auth_external_identity (provider, subject, audience),
    KEY idx_auth_external_identity_local (audience, local_id),
    CONSTRAINT fk_auth_external_identity_linker FOREIGN KEY (linked_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
