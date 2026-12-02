ALTER TABLE client_notes
    ADD COLUMN automation_key VARCHAR(190) NULL AFTER media_id;

ALTER TABLE core_notes
    ADD COLUMN automation_key VARCHAR(190) NULL AFTER source_ref;

ALTER TABLE core_calendar_events
    ADD COLUMN automation_key VARCHAR(190) NULL AFTER context_id;

ALTER TABLE notifications
    ADD COLUMN idempotency_key VARCHAR(190) NULL AFTER href;

ALTER TABLE jobs
    ADD COLUMN idempotency_key VARCHAR(190) NULL AFTER payload;

ALTER TABLE client_notes
    ADD UNIQUE KEY uq_client_notes_automation_key (automation_key);

ALTER TABLE core_notes
    ADD UNIQUE KEY uq_core_notes_automation_key (automation_key);

ALTER TABLE core_calendar_events
    ADD UNIQUE KEY uq_core_calendar_automation_key (automation_key);

ALTER TABLE notifications
    ADD UNIQUE KEY uq_notifications_idempotency_key (idempotency_key);

ALTER TABLE jobs
    ADD UNIQUE KEY uq_jobs_idempotency_key (idempotency_key);
