ALTER TABLE time_clock_entries ADD COLUMN entry_source VARCHAR(16) NOT NULL DEFAULT 'legacy';
ALTER TABLE time_clock_entries ADD COLUMN kiosk_device_id BIGINT UNSIGNED NULL;
ALTER TABLE time_clock_entries ADD COLUMN recorded_by INT NULL;
UPDATE time_clock_entries SET entry_source = 'automatic' WHERE user_agent = 'fichador:auto-close';
