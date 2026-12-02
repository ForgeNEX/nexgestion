CREATE TABLE IF NOT EXISTS zulip_settings (
    id INTEGER PRIMARY KEY,
    base_url TEXT NOT NULL DEFAULT '',
    bot_email TEXT NOT NULL DEFAULT '',
    channel TEXT NOT NULL DEFAULT '',
    enabled INTEGER NOT NULL DEFAULT 0,
    webhook_endpoint_id INTEGER NULL,
    trigger_id INTEGER NULL,
    last_queued_at DATETIME NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS zulip_ticket_notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_id INTEGER NOT NULL,
    request_id TEXT NOT NULL,
    job_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'queued',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_zulip_ticket_notification_ticket
    ON zulip_ticket_notifications(ticket_id);
CREATE INDEX IF NOT EXISTS idx_zulip_ticket_notification_status
    ON zulip_ticket_notifications(status);
