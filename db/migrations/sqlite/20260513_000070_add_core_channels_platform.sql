CREATE TABLE IF NOT EXISTS channel_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    account_key TEXT NOT NULL,
    display_name TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'inactive',
    config_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_channel_provider_account
    ON channel_accounts(provider, account_key);
CREATE INDEX IF NOT EXISTS idx_channel_provider_status
    ON channel_accounts(provider, status);

CREATE TABLE IF NOT EXISTS channel_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    event_name TEXT NOT NULL,
    external_event_id TEXT NOT NULL,
    remote_chat_id TEXT NOT NULL DEFAULT '',
    contact_ref TEXT NOT NULL DEFAULT '',
    payload_json TEXT NULL,
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_channel_event_dedupe
    ON channel_events(provider, external_event_id, remote_chat_id);
CREATE INDEX IF NOT EXISTS idx_channel_event_received_at
    ON channel_events(received_at);
CREATE INDEX IF NOT EXISTS idx_channel_event_provider_name
    ON channel_events(provider, event_name);

CREATE TABLE IF NOT EXISTS channel_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider TEXT NOT NULL,
    direction TEXT NOT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    channel_account_id INTEGER NULL,
    remote_chat_id TEXT NOT NULL DEFAULT '',
    remote_message_id TEXT NOT NULL DEFAULT '',
    contact_ref TEXT NOT NULL DEFAULT '',
    message_type TEXT NOT NULL DEFAULT 'text',
    body TEXT NULL,
    payload_json TEXT NULL,
    status TEXT NOT NULL DEFAULT 'received',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (channel_account_id) REFERENCES channel_accounts(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_channel_msg_provider_created
    ON channel_messages(provider, created_at);
CREATE INDEX IF NOT EXISTS idx_channel_msg_client_created
    ON channel_messages(client_id, created_at);
CREATE INDEX IF NOT EXISTS idx_channel_msg_chat_created
    ON channel_messages(remote_chat_id, created_at);

