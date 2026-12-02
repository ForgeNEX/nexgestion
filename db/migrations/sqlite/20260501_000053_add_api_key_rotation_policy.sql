ALTER TABLE api_keys ADD COLUMN rotation_interval_days INTEGER NULL;
ALTER TABLE api_keys ADD COLUMN rotate_after_at DATETIME NULL;
ALTER TABLE api_keys ADD COLUMN last_rotation_alert_days INTEGER NULL;
ALTER TABLE api_keys ADD COLUMN last_rotation_alert_at DATETIME NULL;

CREATE INDEX IF NOT EXISTS idx_api_keys_rotate_after ON api_keys (is_active, rotate_after_at);

UPDATE api_keys
SET rotate_after_at = datetime(created_at, '+90 days'),
    rotation_interval_days = 90
WHERE rotate_after_at IS NULL
  AND is_active = 1;
