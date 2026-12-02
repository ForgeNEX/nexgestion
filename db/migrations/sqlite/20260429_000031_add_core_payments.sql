CREATE TABLE IF NOT EXISTS payment_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_module TEXT NOT NULL,
    source_ref TEXT NOT NULL,
    title TEXT NOT NULL,
    currency TEXT NOT NULL DEFAULT 'EUR',
    amount_total_cents INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    provider_code TEXT NULL,
    customer_email TEXT NULL,
    customer_name TEXT NULL,
    metadata_json TEXT NULL,
    created_by_user_id INTEGER NULL,
    paid_at TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_payment_orders_source ON payment_orders(source_module, source_ref);
CREATE INDEX IF NOT EXISTS idx_payment_orders_status ON payment_orders(status);
CREATE INDEX IF NOT EXISTS idx_payment_orders_provider ON payment_orders(provider_code);

CREATE TABLE IF NOT EXISTS payment_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    provider_code TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'created',
    external_reference TEXT NULL,
    external_checkout_url TEXT NULL,
    idempotency_key TEXT NULL,
    error_message TEXT NULL,
    raw_response_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(order_id) REFERENCES payment_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_payment_attempts_order ON payment_attempts(order_id);
CREATE INDEX IF NOT EXISTS idx_payment_attempts_provider ON payment_attempts(provider_code);
CREATE INDEX IF NOT EXISTS idx_payment_attempts_external ON payment_attempts(external_reference);

CREATE TABLE IF NOT EXISTS payment_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    attempt_id INTEGER NULL,
    provider_code TEXT NOT NULL,
    external_payment_id TEXT NOT NULL,
    amount_cents INTEGER NOT NULL,
    currency TEXT NOT NULL DEFAULT 'EUR',
    status TEXT NOT NULL DEFAULT 'succeeded',
    raw_payload_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(order_id) REFERENCES payment_orders(id) ON DELETE CASCADE,
    FOREIGN KEY(attempt_id) REFERENCES payment_attempts(id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_payment_tx_provider_external ON payment_transactions(provider_code, external_payment_id);
CREATE INDEX IF NOT EXISTS idx_payment_tx_order ON payment_transactions(order_id);

CREATE TABLE IF NOT EXISTS payment_webhook_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider_code TEXT NOT NULL,
    external_event_id TEXT NOT NULL,
    event_type TEXT NOT NULL,
    payload_json TEXT NULL,
    processed_ok INTEGER NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    processed_at TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_payment_webhook_event ON payment_webhook_events(provider_code, external_event_id);
CREATE INDEX IF NOT EXISTS idx_payment_webhook_provider ON payment_webhook_events(provider_code);

