CREATE TABLE IF NOT EXISTS whatsapp_inbound_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(80) NOT NULL,
    message_id VARCHAR(255) NOT NULL,
    chat_id VARCHAR(120) NOT NULL,
    phone_digits VARCHAR(40) NOT NULL DEFAULT '',
    payload_json LONGTEXT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_inbound_received_at (received_at),
    UNIQUE KEY uq_wa_inbound_message_chat (message_id, chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

