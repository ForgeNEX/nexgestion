CREATE TABLE IF NOT EXISTS whatsapp_inbound_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_name TEXT NOT NULL,
    message_id TEXT NOT NULL,
    chat_id TEXT NOT NULL,
    phone_digits TEXT NOT NULL DEFAULT '',
    payload_json TEXT NULL,
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_wa_inbound_received_at ON whatsapp_inbound_events(received_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_wa_inbound_message_chat ON whatsapp_inbound_events(message_id, chat_id);

