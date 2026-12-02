ALTER TABLE time_clock_settings ADD COLUMN crm_clock_enabled INTEGER NOT NULL DEFAULT 1;
ALTER TABLE time_clock_settings ADD COLUMN kiosk_clock_enabled INTEGER NOT NULL DEFAULT 0;
