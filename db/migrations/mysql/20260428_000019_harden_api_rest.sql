ALTER TABLE api_keys
    ADD COLUMN requests_count BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_used_at,
    ADD COLUMN last_ip VARCHAR(45) NULL AFTER requests_count,
    ADD COLUMN rate_limit_per_min INT UNSIGNED NULL AFTER expires_at;

INSERT INTO settings (`key`, `value`)
VALUES ('api_config_v1', '{"cors_allow_origins":"*","rate_limit_per_min":60,"rate_limit_window_sec":60}')
ON DUPLICATE KEY UPDATE `value` = `value`;
