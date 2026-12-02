ALTER TABLE core_calendar_events
    ADD COLUMN meeting_channel VARCHAR(32) NULL AFTER notify_policy,
    ADD COLUMN meeting_link VARCHAR(500) NULL AFTER meeting_channel,
    ADD COLUMN meeting_duration_minutes INT NULL AFTER meeting_link,
    ADD COLUMN reminder_policy VARCHAR(20) NOT NULL DEFAULT 'inherit' AFTER meeting_duration_minutes,
    ADD COLUMN reminder_windows VARCHAR(120) NULL AFTER reminder_policy,
    ADD COLUMN reminder_targets VARCHAR(120) NULL AFTER reminder_windows;

CREATE INDEX idx_core_calendar_events_reminder
    ON core_calendar_events (event_type, start_at, reminder_policy);
