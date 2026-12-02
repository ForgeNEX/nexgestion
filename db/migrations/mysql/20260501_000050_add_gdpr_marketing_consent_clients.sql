ALTER TABLE clients
    ADD COLUMN marketing_consent_status VARCHAR(20) NOT NULL DEFAULT 'unknown' AFTER email,
    ADD COLUMN marketing_consent_updated_at DATETIME NULL AFTER marketing_consent_status,
    ADD COLUMN marketing_consent_source VARCHAR(100) NULL AFTER marketing_consent_updated_at;

CREATE INDEX idx_clients_marketing_consent_status ON clients (marketing_consent_status);

UPDATE clients
SET marketing_consent_status = CASE
    WHEN TRIM(COALESCE(email, '')) <> '' THEN 'granted'
    ELSE 'unknown'
END,
marketing_consent_updated_at = CASE
    WHEN TRIM(COALESCE(email, '')) <> '' THEN CURRENT_TIMESTAMP
    ELSE NULL
END,
marketing_consent_source = CASE
    WHEN TRIM(COALESCE(email, '')) <> '' THEN 'legacy_migration_20260501_000050'
    ELSE NULL
END
WHERE marketing_consent_status = 'unknown';
