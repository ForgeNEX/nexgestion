ALTER TABLE clients ADD COLUMN marketing_consent_status TEXT NOT NULL DEFAULT 'unknown';
ALTER TABLE clients ADD COLUMN marketing_consent_updated_at DATETIME NULL;
ALTER TABLE clients ADD COLUMN marketing_consent_source TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_clients_marketing_consent_status ON clients (marketing_consent_status);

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
