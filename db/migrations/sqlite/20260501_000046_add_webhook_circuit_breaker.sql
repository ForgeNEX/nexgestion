ALTER TABLE webhook_endpoints ADD COLUMN consecutive_failures INTEGER NOT NULL DEFAULT 0;
ALTER TABLE webhook_endpoints ADD COLUMN suspended_until DATETIME NULL;
ALTER TABLE webhook_endpoints ADD COLUMN last_failure_at DATETIME NULL;
ALTER TABLE webhook_endpoints ADD COLUMN last_error TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_webhook_endpoints_suspended_until
    ON webhook_endpoints (suspended_until);
