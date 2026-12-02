CREATE TABLE IF NOT EXISTS zulip_settings (
    id INT UNSIGNED NOT NULL,
    base_url VARCHAR(255) NOT NULL DEFAULT '',
    bot_email VARCHAR(190) NOT NULL DEFAULT '',
    channel VARCHAR(120) NOT NULL DEFAULT '',
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    webhook_endpoint_id INT UNSIGNED NULL,
    trigger_id INT UNSIGNED NULL,
    last_queued_at DATETIME NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS zulip_ticket_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id BIGINT UNSIGNED NOT NULL,
    request_id VARCHAR(64) NOT NULL,
    job_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_zulip_ticket_notification_ticket (ticket_id),
    KEY idx_zulip_ticket_notification_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
