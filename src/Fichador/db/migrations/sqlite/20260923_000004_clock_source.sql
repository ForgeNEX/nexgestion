ALTER TABLE time_clock_entries ADD COLUMN entry_source TEXT NOT NULL DEFAULT 'legacy';
ALTER TABLE time_clock_entries ADD COLUMN kiosk_device_id INTEGER NULL;
ALTER TABLE time_clock_entries ADD COLUMN recorded_by INTEGER NULL;
UPDATE time_clock_entries SET entry_source = 'automatic' WHERE user_agent = 'fichador:auto-close';
