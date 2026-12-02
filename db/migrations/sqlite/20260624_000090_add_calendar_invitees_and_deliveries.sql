CREATE TABLE IF NOT EXISTS core_calendar_event_invitees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id INTEGER NOT NULL,
    email TEXT NOT NULL,
    display_name TEXT NULL,
    invite_role TEXT NOT NULL DEFAULT 'guest',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES core_calendar_events(id) ON DELETE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_core_calendar_invitees_event_email
    ON core_calendar_event_invitees (event_id, email);

CREATE INDEX IF NOT EXISTS idx_core_calendar_invitees_email
    ON core_calendar_event_invitees (email);

CREATE TABLE IF NOT EXISTS core_calendar_event_deliveries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id INTEGER NOT NULL,
    recipient_email TEXT NOT NULL,
    recipient_name TEXT NULL,
    recipient_type TEXT NOT NULL DEFAULT 'guest',
    delivery_kind TEXT NOT NULL,
    delivery_key TEXT NOT NULL,
    window_label TEXT NULL,
    status TEXT NOT NULL DEFAULT 'sent',
    error_message TEXT NULL,
    sent_by_user_id INTEGER NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES core_calendar_events(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_core_calendar_deliveries_event_kind
    ON core_calendar_event_deliveries (event_id, delivery_kind);

CREATE INDEX IF NOT EXISTS idx_core_calendar_deliveries_email
    ON core_calendar_event_deliveries (recipient_email);

CREATE INDEX IF NOT EXISTS idx_core_calendar_deliveries_key_status
    ON core_calendar_event_deliveries (delivery_key, status);
