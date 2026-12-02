CREATE TABLE IF NOT EXISTS core_calendar_event_invitees (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    display_name VARCHAR(190) NULL,
    invite_role VARCHAR(32) NOT NULL DEFAULT 'guest',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_core_calendar_invitees_event
        FOREIGN KEY (event_id) REFERENCES core_calendar_events(id)
        ON DELETE CASCADE,
    UNIQUE KEY uq_core_calendar_invitees_event_email (event_id, email),
    KEY idx_core_calendar_invitees_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_calendar_event_deliveries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    recipient_name VARCHAR(190) NULL,
    recipient_type VARCHAR(32) NOT NULL DEFAULT 'guest',
    delivery_kind VARCHAR(32) NOT NULL,
    delivery_key CHAR(40) NOT NULL,
    window_label VARCHAR(64) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'sent',
    error_message TEXT NULL,
    sent_by_user_id INT UNSIGNED NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_core_calendar_deliveries_event
        FOREIGN KEY (event_id) REFERENCES core_calendar_events(id)
        ON DELETE CASCADE,
    KEY idx_core_calendar_deliveries_event_kind (event_id, delivery_kind),
    KEY idx_core_calendar_deliveries_email (recipient_email),
    KEY idx_core_calendar_deliveries_key_status (delivery_key, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
