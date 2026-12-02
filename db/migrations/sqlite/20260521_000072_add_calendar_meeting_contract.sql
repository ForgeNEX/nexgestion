ALTER TABLE core_calendar_events ADD COLUMN meeting_channel TEXT NULL;
ALTER TABLE core_calendar_events ADD COLUMN meeting_link TEXT NULL;
ALTER TABLE core_calendar_events ADD COLUMN meeting_duration_minutes INTEGER NULL;
ALTER TABLE core_calendar_events ADD COLUMN reminder_policy TEXT NOT NULL DEFAULT 'inherit';
ALTER TABLE core_calendar_events ADD COLUMN reminder_windows TEXT NULL;
ALTER TABLE core_calendar_events ADD COLUMN reminder_targets TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_core_calendar_events_reminder
    ON core_calendar_events (event_type, start_at, reminder_policy);
