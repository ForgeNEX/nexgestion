ALTER TABLE client_notes ADD COLUMN automation_key TEXT NULL;
ALTER TABLE core_notes ADD COLUMN automation_key TEXT NULL;
ALTER TABLE core_calendar_events ADD COLUMN automation_key TEXT NULL;
ALTER TABLE notifications ADD COLUMN idempotency_key TEXT NULL;
ALTER TABLE jobs ADD COLUMN idempotency_key TEXT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_client_notes_automation_key
    ON client_notes (automation_key)
    WHERE automation_key IS NOT NULL AND automation_key <> '';

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_notes_automation_key
    ON core_notes (automation_key)
    WHERE automation_key IS NOT NULL AND automation_key <> '';

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_calendar_automation_key
    ON core_calendar_events (automation_key)
    WHERE automation_key IS NOT NULL AND automation_key <> '';

CREATE UNIQUE INDEX IF NOT EXISTS uq_notifications_idempotency_key
    ON notifications (idempotency_key)
    WHERE idempotency_key IS NOT NULL AND idempotency_key <> '';

CREATE UNIQUE INDEX IF NOT EXISTS uq_jobs_idempotency_key
    ON jobs (idempotency_key)
    WHERE idempotency_key IS NOT NULL AND idempotency_key <> '';
