ALTER TABLE billing_subscriptions ADD COLUMN IF NOT EXISTS past_due_at DATETIME NULL;
ALTER TABLE billing_subscriptions ADD COLUMN IF NOT EXISTS retention_ends_at DATETIME NULL;
ALTER TABLE billing_subscriptions ADD COLUMN IF NOT EXISTS last_notified_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS billing_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    billing_subscription_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(60) NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivery_status VARCHAR(20) NOT NULL DEFAULT 'sent',
    detail TEXT NULL,
    UNIQUE KEY uniq_billing_notifications_subscription_type (billing_subscription_id, notification_type),
    KEY idx_billing_notifications_sent_at (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
