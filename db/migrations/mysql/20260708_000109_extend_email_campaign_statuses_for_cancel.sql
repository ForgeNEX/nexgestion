ALTER TABLE email_campaigns
    MODIFY COLUMN status ENUM('draft','scheduled','processing','paused','cancelled','sent','failed') NOT NULL DEFAULT 'draft';

ALTER TABLE email_campaign_deliveries
    MODIFY COLUMN status ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending';
