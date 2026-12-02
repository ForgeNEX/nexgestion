CREATE TABLE IF NOT EXISTS automation_events (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    event_name   TEXT NOT NULL,
    payload_json TEXT NULL,
    fingerprint  TEXT NULL,
    status       TEXT NOT NULL DEFAULT 'queued',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_automation_events_name_created ON automation_events (event_name, created_at);
CREATE INDEX IF NOT EXISTS idx_automation_events_fingerprint ON automation_events (fingerprint);

CREATE TABLE IF NOT EXISTS automation_event_locks (
    lock_key   TEXT PRIMARY KEY,
    expires_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_automation_event_locks_expires ON automation_event_locks (expires_at);

CREATE TABLE IF NOT EXISTS push_subscriptions (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id       INTEGER NOT NULL,
    endpoint      TEXT NOT NULL,
    p256dh        TEXT NOT NULL,
    auth_secret   TEXT NOT NULL,
    user_agent    TEXT NULL,
    is_active     INTEGER NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_push_subscriptions_user_endpoint ON push_subscriptions (user_id, endpoint);
CREATE INDEX IF NOT EXISTS idx_push_subscriptions_user_active ON push_subscriptions (user_id, is_active);

CREATE TABLE IF NOT EXISTS notification_deliveries (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    notification_id  INTEGER NOT NULL,
    channel          TEXT NOT NULL,
    status           TEXT NOT NULL DEFAULT 'queued',
    provider_message TEXT NULL,
    delivered_at     DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_notification_deliveries_notif ON notification_deliveries (notification_id, channel);

