ALTER TABLE api_keys
    ADD COLUMN rotation_interval_days INT UNSIGNED NULL AFTER rate_limit_per_min,
    ADD COLUMN rotate_after_at DATETIME NULL AFTER rotation_interval_days,
    ADD COLUMN last_rotation_alert_days INT UNSIGNED NULL AFTER rotate_after_at,
    ADD COLUMN last_rotation_alert_at DATETIME NULL AFTER last_rotation_alert_days;

CREATE INDEX idx_api_keys_rotate_after ON api_keys (is_active, rotate_after_at);

UPDATE api_keys
SET rotate_after_at = DATE_ADD(created_at, INTERVAL 90 DAY),
    rotation_interval_days = 90
WHERE rotate_after_at IS NULL
  AND is_active = 1;
