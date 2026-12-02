ALTER TABLE core_calendar_events
    ADD COLUMN notify_policy TEXT NOT NULL DEFAULT 'staff_and_clients';

CREATE INDEX IF NOT EXISTS idx_core_calendar_events_notify_policy
    ON core_calendar_events (notify_policy);
