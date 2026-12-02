CREATE TABLE IF NOT EXISTS email_campaign_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    kind TEXT NOT NULL DEFAULT 'html',
    subject TEXT NOT NULL,
    content TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE email_campaigns ADD COLUMN template_id INTEGER NULL;
ALTER TABLE email_campaigns ADD COLUMN template_snapshot_subject TEXT NULL;
ALTER TABLE email_campaigns ADD COLUMN template_snapshot_content TEXT NULL;
ALTER TABLE email_campaigns ADD COLUMN delivery_provider TEXT NOT NULL DEFAULT 'default';

CREATE INDEX IF NOT EXISTS idx_email_campaigns_template_id ON email_campaigns(template_id);
CREATE INDEX IF NOT EXISTS idx_email_campaigns_delivery_provider ON email_campaigns(delivery_provider);
CREATE INDEX IF NOT EXISTS idx_email_campaign_templates_updated ON email_campaign_templates(updated_at);

