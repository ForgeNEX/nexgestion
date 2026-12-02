CREATE TABLE IF NOT EXISTS mod_signatures_envelopes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    public_id TEXT NOT NULL UNIQUE,
    source_type TEXT NOT NULL,
    source_id TEXT NOT NULL,
    document_media_id INTEGER NULL,
    final_media_id INTEGER NULL,
    evidence_media_id INTEGER NULL,
    document_name TEXT NOT NULL,
    mime_type TEXT NOT NULL,
    document_size INTEGER NOT NULL DEFAULT 0,
    content_sha256 TEXT NOT NULL,
    snapshot_version TEXT NOT NULL DEFAULT '1',
    profile TEXT NOT NULL DEFAULT 'simple',
    provider_key TEXT NULL,
    provider_operation_id TEXT NULL,
    state TEXT NOT NULL DEFAULT 'draft',
    authentication_policy_json TEXT NULL,
    locale TEXT NULL,
    metadata_json TEXT NULL,
    expires_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    viewed_at TEXT NULL,
    signed_at TEXT NULL,
    closed_at TEXT NULL,
    cancelled_at TEXT NULL,
    retention_until TEXT NULL,
    legal_hold INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_envelope_source ON mod_signatures_envelopes (source_type, source_id);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_envelope_state ON mod_signatures_envelopes (state);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_envelope_expiry ON mod_signatures_envelopes (expires_at);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_envelope_provider ON mod_signatures_envelopes (provider_key, provider_operation_id);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_envelope_content_hash ON mod_signatures_envelopes (content_sha256);

CREATE TABLE IF NOT EXISTS mod_signatures_signers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NOT NULL,
    public_id TEXT NOT NULL UNIQUE,
    signer_order INTEGER NOT NULL DEFAULT 1,
    role TEXT NULL,
    name TEXT NOT NULL,
    email TEXT NULL,
    phone TEXT NULL,
    client_ref TEXT NULL,
    prospect_ref TEXT NULL,
    staff_user_id INTEGER NULL,
    auth_method TEXT NULL,
    auth_policy_json TEXT NULL,
    state TEXT NOT NULL DEFAULT 'pending',
    provider_signer_id TEXT NULL,
    token_hash TEXT NULL UNIQUE,
    token_expires_at TEXT NULL,
    token_consumed_at TEXT NULL,
    first_viewed_at TEXT NULL,
    consent_at TEXT NULL,
    signed_at TEXT NULL,
    rejected_at TEXT NULL,
    rejection_reason TEXT NULL,
    last_ip TEXT NULL,
    last_user_agent TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_signer_envelope_order ON mod_signatures_signers (envelope_id, signer_order);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_signer_state ON mod_signatures_signers (envelope_id, state);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_signer_email ON mod_signatures_signers (email);

CREATE TABLE IF NOT EXISTS mod_signatures_idempotency (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operation TEXT NOT NULL,
    idempotency_key_hash TEXT NOT NULL,
    request_hash TEXT NULL,
    envelope_id INTEGER NULL,
    response_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NULL,
    UNIQUE (operation, idempotency_key_hash),
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_idempotency_envelope ON mod_signatures_idempotency (envelope_id);

CREATE TABLE IF NOT EXISTS mod_signatures_provider_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NULL,
    signer_id INTEGER NULL,
    provider_key TEXT NOT NULL,
    operation TEXT NOT NULL,
    idempotency_key_hash TEXT NULL,
    remote_id TEXT NULL,
    request_hash TEXT NULL,
    response_metadata_json TEXT NULL,
    state TEXT NOT NULL DEFAULT 'pending',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (provider_key, operation, idempotency_key_hash),
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE SET NULL,
    FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_provider_remote ON mod_signatures_provider_transactions (provider_key, remote_id);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_provider_envelope ON mod_signatures_provider_transactions (envelope_id);

CREATE TABLE IF NOT EXISTS mod_signatures_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NOT NULL,
    signer_id INTEGER NULL,
    event_type TEXT NOT NULL,
    event_source TEXT NOT NULL DEFAULT 'local',
    provider_event_id TEXT NULL,
    dedupe_key TEXT NOT NULL UNIQUE,
    previous_event_hash TEXT NULL,
    event_hash TEXT NOT NULL,
    payload_json TEXT NULL,
    actor_type TEXT NULL,
    actor_user_id INTEGER NULL,
    occurred_at TEXT NULL,
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE CASCADE,
    FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_event_envelope ON mod_signatures_events (envelope_id, occurred_at, id);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_event_provider ON mod_signatures_events (event_source, provider_event_id);

CREATE TABLE IF NOT EXISTS mod_signatures_deliveries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NOT NULL,
    signer_id INTEGER NULL,
    channel TEXT NOT NULL,
    destination_hash TEXT NULL,
    provider_key TEXT NULL,
    provider_message_id TEXT NULL,
    state TEXT NOT NULL DEFAULT 'queued',
    metadata_json TEXT NULL,
    sent_at TEXT NULL,
    delivered_at TEXT NULL,
    opened_at TEXT NULL,
    failed_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE CASCADE,
    FOREIGN KEY (signer_id) REFERENCES mod_signatures_signers(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_delivery_envelope ON mod_signatures_deliveries (envelope_id, channel);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_delivery_provider ON mod_signatures_deliveries (provider_key, provider_message_id);

CREATE TABLE IF NOT EXISTS mod_signatures_validations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NOT NULL,
    status TEXT NOT NULL,
    qualification TEXT NOT NULL DEFAULT 'unknown',
    provider_validation TEXT NOT NULL DEFAULT 'unknown',
    policy_version TEXT NOT NULL,
    technical_checks_json TEXT NULL,
    reasons_json TEXT NULL,
    certificate_metadata_json TEXT NULL,
    report_media_id INTEGER NULL,
    validator_key TEXT NULL,
    validated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_validation_envelope ON mod_signatures_validations (envelope_id, validated_at);
CREATE INDEX IF NOT EXISTS idx_mod_signatures_validation_status ON mod_signatures_validations (status);

CREATE TABLE IF NOT EXISTS mod_signatures_evidence_packages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    envelope_id INTEGER NOT NULL,
    package_version TEXT NOT NULL DEFAULT '1',
    original_media_id INTEGER NULL,
    final_media_id INTEGER NULL,
    validation_id INTEGER NULL,
    package_media_id INTEGER NULL,
    manifest_json TEXT NOT NULL,
    package_sha256 TEXT NOT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (envelope_id, package_version),
    FOREIGN KEY (envelope_id) REFERENCES mod_signatures_envelopes(id) ON DELETE CASCADE,
    FOREIGN KEY (validation_id) REFERENCES mod_signatures_validations(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_signatures_evidence_hash ON mod_signatures_evidence_packages (package_sha256);
