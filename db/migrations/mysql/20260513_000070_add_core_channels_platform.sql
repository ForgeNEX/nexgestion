CREATE TABLE IF NOT EXISTS channel_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(50) NOT NULL,
    account_key VARCHAR(120) NOT NULL,
    display_name VARCHAR(180) NOT NULL DEFAULT '',
    status VARCHAR(30) NOT NULL DEFAULT 'inactive',
    config_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_channel_provider_account (provider, account_key),
    KEY idx_channel_provider_status (provider, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS channel_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(50) NOT NULL,
    event_name VARCHAR(80) NOT NULL,
    external_event_id VARCHAR(255) NOT NULL,
    remote_chat_id VARCHAR(140) NOT NULL DEFAULT '',
    contact_ref VARCHAR(120) NOT NULL DEFAULT '',
    payload_json LONGTEXT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_channel_event_dedupe (provider, external_event_id, remote_chat_id),
    KEY idx_channel_event_received_at (received_at),
    KEY idx_channel_event_provider_name (provider, event_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS channel_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(50) NOT NULL,
    direction VARCHAR(12) NOT NULL,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    channel_account_id BIGINT UNSIGNED NULL,
    remote_chat_id VARCHAR(140) NOT NULL DEFAULT '',
    remote_message_id VARCHAR(255) NOT NULL DEFAULT '',
    contact_ref VARCHAR(120) NOT NULL DEFAULT '',
    message_type VARCHAR(40) NOT NULL DEFAULT 'text',
    body LONGTEXT NULL,
    payload_json LONGTEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'received',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_channel_msg_provider_created (provider, created_at),
    KEY idx_channel_msg_client_created (client_id, created_at),
    KEY idx_channel_msg_chat_created (remote_chat_id, created_at),
    CONSTRAINT fk_channel_messages_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_channel_messages_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    CONSTRAINT fk_channel_messages_account FOREIGN KEY (channel_account_id) REFERENCES channel_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

