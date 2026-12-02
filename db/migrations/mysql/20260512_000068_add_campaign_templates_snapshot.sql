CREATE TABLE IF NOT EXISTS email_campaign_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    kind ENUM('html','text') NOT NULL DEFAULT 'html',
    subject VARCHAR(255) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email_campaign_templates_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE email_campaigns
    ADD COLUMN template_id INT UNSIGNED NULL AFTER scheduled_at,
    ADD COLUMN template_snapshot_subject VARCHAR(255) NULL AFTER template_id,
    ADD COLUMN template_snapshot_content MEDIUMTEXT NULL AFTER template_snapshot_subject,
    ADD COLUMN delivery_provider VARCHAR(20) NOT NULL DEFAULT 'default' AFTER template_snapshot_content;

ALTER TABLE email_campaigns
    ADD INDEX idx_email_campaigns_template_id (template_id),
    ADD INDEX idx_email_campaigns_delivery_provider (delivery_provider);

