ALTER TABLE time_clock_settings
    ADD COLUMN crm_clock_enabled TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN kiosk_clock_enabled TINYINT(1) NOT NULL DEFAULT 0;
