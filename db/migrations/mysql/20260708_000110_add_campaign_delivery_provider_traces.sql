ALTER TABLE email_campaign_deliveries
    ADD COLUMN provider_key VARCHAR(40) NULL AFTER recipient_email,
    ADD COLUMN provider_message_id VARCHAR(190) NULL AFTER provider_key,
    ADD COLUMN provider_trace_summary VARCHAR(255) NULL AFTER provider_message_id,
    ADD COLUMN provider_response_json LONGTEXT NULL AFTER provider_trace_summary;

ALTER TABLE email_campaign_deliveries
    ADD INDEX idx_ecd_provider_key (provider_key),
    ADD INDEX idx_ecd_provider_message (provider_message_id);
