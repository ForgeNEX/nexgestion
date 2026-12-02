ALTER TABLE billing_subscriptions
    ADD COLUMN IF NOT EXISTS retention_policy VARCHAR(20) NOT NULL DEFAULT 'standard',
    ADD COLUMN IF NOT EXISTS fiscal_activity_detected TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS purged_at DATETIME NULL;

ALTER TABLE billing_notifications DROP INDEX uniq_billing_notifications_subscription_type;
ALTER TABLE billing_notifications
    ADD UNIQUE KEY uniq_billing_notifications_subscription_type_recipient (billing_subscription_id, notification_type, recipient_email);

ALTER TABLE billing_subscriptions
    ADD KEY idx_billing_subscriptions_retention_due (status, retention_ends_at, purged_at);
