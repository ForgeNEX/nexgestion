ALTER TABLE webhook_endpoints
    ADD COLUMN consecutive_failures INT UNSIGNED NOT NULL DEFAULT 0 AFTER is_active,
    ADD COLUMN suspended_until DATETIME NULL AFTER consecutive_failures,
    ADD COLUMN last_failure_at DATETIME NULL AFTER suspended_until,
    ADD COLUMN last_error TEXT NULL AFTER last_failure_at;

CREATE INDEX idx_webhook_endpoints_suspended_until
    ON webhook_endpoints (suspended_until);
