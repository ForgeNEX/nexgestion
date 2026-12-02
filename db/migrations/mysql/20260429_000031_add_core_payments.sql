CREATE TABLE IF NOT EXISTS payment_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_module VARCHAR(120) NOT NULL,
    source_ref VARCHAR(190) NOT NULL,
    title VARCHAR(255) NOT NULL,
    currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
    amount_total_cents INT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'draft',
    provider_code VARCHAR(120) NULL,
    customer_email VARCHAR(190) NULL,
    customer_name VARCHAR(190) NULL,
    metadata_json LONGTEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    paid_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_orders_source (source_module, source_ref),
    KEY idx_payment_orders_status (status),
    KEY idx_payment_orders_provider (provider_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    provider_code VARCHAR(120) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'created',
    external_reference VARCHAR(190) NULL,
    external_checkout_url VARCHAR(1024) NULL,
    idempotency_key VARCHAR(190) NULL,
    error_message TEXT NULL,
    raw_response_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_attempts_order (order_id),
    KEY idx_payment_attempts_provider (provider_code),
    KEY idx_payment_attempts_external (external_reference),
    CONSTRAINT fk_payment_attempts_order
        FOREIGN KEY (order_id) REFERENCES payment_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    attempt_id BIGINT UNSIGNED NULL,
    provider_code VARCHAR(120) NOT NULL,
    external_payment_id VARCHAR(190) NOT NULL,
    amount_cents INT UNSIGNED NOT NULL,
    currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
    status VARCHAR(30) NOT NULL DEFAULT 'succeeded',
    raw_payload_json LONGTEXT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_tx_provider_external (provider_code, external_payment_id),
    KEY idx_payment_tx_order (order_id),
    CONSTRAINT fk_payment_tx_order
        FOREIGN KEY (order_id) REFERENCES payment_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_payment_tx_attempt
        FOREIGN KEY (attempt_id) REFERENCES payment_attempts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_webhook_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_code VARCHAR(120) NOT NULL,
    external_event_id VARCHAR(190) NOT NULL,
    event_type VARCHAR(190) NOT NULL,
    payload_json LONGTEXT NULL,
    processed_ok TINYINT(1) NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    processed_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_webhook_event (provider_code, external_event_id),
    KEY idx_payment_webhook_provider (provider_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

