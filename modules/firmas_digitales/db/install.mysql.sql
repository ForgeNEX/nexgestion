CREATE TABLE IF NOT EXISTS mod_signatures_envelopes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(36) NOT NULL,
    source_type VARCHAR(80) NOT NULL,
    source_id VARCHAR(120) NOT NULL,
    document_media_id BIGINT UNSIGNED NULL,
    final_media_id BIGINT UNSIGNED NULL,
    evidence_media_id BIGINT UNSIGNED NULL,
    document_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    document_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    content_sha256 CHAR(64) NOT NULL,
    snapshot_version VARCHAR(32) NOT NULL DEFAULT '1',
    profile VARCHAR(20) NOT NULL DEFAULT 'simple',
    provider_key VARCHAR(80) NULL,
    provider_operation_id VARCHAR(190) NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'draft',
    authentication_policy_json LONGTEXT NULL,
    locale VARCHAR(20) NULL,
    metadata_json LONGTEXT NULL,
    expires_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    viewed_at DATETIME NULL,
    signed_at DATETIME NULL,
    closed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    retention_until DATETIME NULL,
    legal_hold TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_mod_signatures_envelope_public_id (public_id),
    KEY idx_mod_signatures_envelope_source (source_type, source_id),
    KEY idx_mod_signatures_envelope_state (state),
    KEY idx_mod_signatures_envelope_expiry (expires_at),
    KEY idx_mod_signatures_envelope_provider (provider_key, provider_operation_id),
    KEY idx_mod_signatures_envelope_content_hash (content_sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_signers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NOT NULL,
    public_id CHAR(36) NOT NULL,
    signer_order INT UNSIGNED NOT NULL DEFAULT 1,
    role VARCHAR(80) NULL,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(64) NULL,
    client_ref VARCHAR(120) NULL,
    prospect_ref VARCHAR(120) NULL,
    staff_user_id INT UNSIGNED NULL,
    auth_method VARCHAR(40) NULL,
    auth_policy_json LONGTEXT NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'pending',
    provider_signer_id VARCHAR(190) NULL,
    token_hash CHAR(64) NULL,
    token_expires_at DATETIME NULL,
    token_consumed_at DATETIME NULL,
    first_viewed_at DATETIME NULL,
    consent_at DATETIME NULL,
    signed_at DATETIME NULL,
    rejected_at DATETIME NULL,
    rejection_reason VARCHAR(500) NULL,
    last_ip VARCHAR(64) NULL,
    last_user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_signatures_signer_public_id (public_id),
    UNIQUE KEY uq_mod_signatures_signer_token (token_hash),
    KEY idx_mod_signatures_signer_envelope_order (envelope_id, signer_order),
    KEY idx_mod_signatures_signer_state (envelope_id, state),
    KEY idx_mod_signatures_signer_email (email),
    CONSTRAINT fk_mod_signatures_signer_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_idempotency (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operation VARCHAR(40) NOT NULL,
    idempotency_key_hash CHAR(64) NOT NULL,
    request_hash CHAR(64) NULL,
    envelope_id BIGINT UNSIGNED NULL,
    response_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    UNIQUE KEY uq_mod_signatures_idempotency (operation, idempotency_key_hash),
    KEY idx_mod_signatures_idempotency_envelope (envelope_id),
    CONSTRAINT fk_mod_signatures_idempotency_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_provider_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NULL,
    signer_id BIGINT UNSIGNED NULL,
    provider_key VARCHAR(80) NOT NULL,
    operation VARCHAR(40) NOT NULL,
    idempotency_key_hash CHAR(64) NULL,
    remote_id VARCHAR(190) NULL,
    request_hash CHAR(64) NULL,
    response_metadata_json LONGTEXT NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_signatures_provider_idempotency (provider_key, operation, idempotency_key_hash),
    KEY idx_mod_signatures_provider_remote (provider_key, remote_id),
    KEY idx_mod_signatures_provider_envelope (envelope_id),
    CONSTRAINT fk_mod_signatures_provider_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_mod_signatures_provider_signer
        FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NOT NULL,
    signer_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    event_source VARCHAR(40) NOT NULL DEFAULT 'local',
    provider_event_id VARCHAR(190) NULL,
    dedupe_key CHAR(64) NOT NULL,
    previous_event_hash CHAR(64) NULL,
    event_hash CHAR(64) NOT NULL,
    payload_json LONGTEXT NULL,
    actor_type VARCHAR(20) NULL,
    actor_user_id INT UNSIGNED NULL,
    occurred_at DATETIME NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_signatures_event_dedupe (dedupe_key),
    KEY idx_mod_signatures_event_envelope (envelope_id, occurred_at, id),
    KEY idx_mod_signatures_event_provider (event_source, provider_event_id),
    CONSTRAINT fk_mod_signatures_event_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_mod_signatures_event_signer
        FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NOT NULL,
    signer_id BIGINT UNSIGNED NULL,
    channel VARCHAR(30) NOT NULL,
    destination_hash CHAR(64) NULL,
    provider_key VARCHAR(80) NULL,
    provider_message_id VARCHAR(190) NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'queued',
    metadata_json LONGTEXT NULL,
    sent_at DATETIME NULL,
    delivered_at DATETIME NULL,
    opened_at DATETIME NULL,
    failed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_signatures_delivery_envelope (envelope_id, channel),
    KEY idx_mod_signatures_delivery_provider (provider_key, provider_message_id),
    CONSTRAINT fk_mod_signatures_delivery_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_mod_signatures_delivery_signer
        FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_validations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    qualification VARCHAR(20) NOT NULL DEFAULT 'unknown',
    provider_validation VARCHAR(30) NOT NULL DEFAULT 'unknown',
    policy_version VARCHAR(40) NOT NULL,
    technical_checks_json LONGTEXT NULL,
    reasons_json LONGTEXT NULL,
    certificate_metadata_json LONGTEXT NULL,
    report_media_id BIGINT UNSIGNED NULL,
    validator_key VARCHAR(80) NULL,
    validated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_signatures_validation_envelope (envelope_id, validated_at),
    KEY idx_mod_signatures_validation_status (status),
    CONSTRAINT fk_mod_signatures_validation_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_signatures_evidence_packages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envelope_id BIGINT UNSIGNED NOT NULL,
    package_version VARCHAR(32) NOT NULL DEFAULT '1',
    original_media_id BIGINT UNSIGNED NULL,
    final_media_id BIGINT UNSIGNED NULL,
    validation_id BIGINT UNSIGNED NULL,
    package_media_id BIGINT UNSIGNED NULL,
    manifest_json LONGTEXT NOT NULL,
    package_sha256 CHAR(64) NOT NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_signatures_evidence_version (envelope_id, package_version),
    KEY idx_mod_signatures_evidence_hash (package_sha256),
    CONSTRAINT fk_mod_signatures_evidence_envelope
        FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_mod_signatures_evidence_validation
        FOREIGN KEY (validation_id) REFERENCES mod_signatures_validations(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
