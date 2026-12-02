CREATE TABLE IF NOT EXISTS email_campaign_delivery_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    delivery_id INTEGER NULL,
    campaign_id INTEGER NOT NULL,
    recipient_email TEXT NOT NULL,
    provider_key TEXT NOT NULL DEFAULT 'brevo',
    provider_message_id TEXT NULL,
    event_key TEXT NOT NULL,
    event_fingerprint TEXT NOT NULL,
    event_at DATETIME NULL,
    payload_json TEXT NULL,
    summary TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (event_fingerprint),
    FOREIGN KEY (delivery_id) REFERENCES email_campaign_deliveries(id) ON DELETE SET NULL,
    FOREIGN KEY (campaign_id) REFERENCES email_campaigns(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_ecde_delivery ON email_campaign_delivery_events(delivery_id);
CREATE INDEX IF NOT EXISTS idx_ecde_campaign ON email_campaign_delivery_events(campaign_id);
CREATE INDEX IF NOT EXISTS idx_ecde_provider_message ON email_campaign_delivery_events(provider_message_id);
CREATE INDEX IF NOT EXISTS idx_ecde_event_key ON email_campaign_delivery_events(event_key);
CREATE INDEX IF NOT EXISTS idx_ecde_created ON email_campaign_delivery_events(created_at);
