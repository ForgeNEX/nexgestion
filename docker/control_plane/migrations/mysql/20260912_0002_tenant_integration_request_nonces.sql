CREATE TABLE IF NOT EXISTS tenant_integration_request_nonces (
    client_id VARCHAR(190) NOT NULL,
    nonce VARCHAR(190) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (client_id, nonce),
    KEY idx_tenant_integration_request_nonces_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
