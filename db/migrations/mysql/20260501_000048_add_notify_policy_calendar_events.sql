ALTER TABLE core_calendar_events
    ADD COLUMN notify_policy VARCHAR(32) NOT NULL DEFAULT 'staff_and_clients' AFTER status;

CREATE INDEX idx_core_calendar_events_notify_policy
    ON core_calendar_events (notify_policy);
