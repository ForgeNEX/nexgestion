ALTER TABLE email_campaign_deliveries ADD COLUMN provider_key TEXT NULL;
ALTER TABLE email_campaign_deliveries ADD COLUMN provider_message_id TEXT NULL;
ALTER TABLE email_campaign_deliveries ADD COLUMN provider_trace_summary TEXT NULL;
ALTER TABLE email_campaign_deliveries ADD COLUMN provider_response_json TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_campaign_deliveries_provider_key
    ON email_campaign_deliveries(provider_key);
CREATE INDEX IF NOT EXISTS idx_campaign_deliveries_provider_message
    ON email_campaign_deliveries(provider_message_id);
