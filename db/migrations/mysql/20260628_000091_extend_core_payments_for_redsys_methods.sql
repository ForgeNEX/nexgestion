ALTER TABLE payment_orders
    ADD COLUMN IF NOT EXISTS payment_method VARCHAR(60) NULL AFTER provider_code,
    ADD COLUMN IF NOT EXISTS return_url_ok VARCHAR(1024) NULL AFTER customer_name,
    ADD COLUMN IF NOT EXISTS return_url_ko VARCHAR(1024) NULL AFTER return_url_ok;

ALTER TABLE payment_attempts
    ADD COLUMN IF NOT EXISTS provider_operation_type VARCHAR(60) NULL AFTER provider_code,
    ADD COLUMN IF NOT EXISTS external_status_code VARCHAR(60) NULL AFTER external_reference,
    ADD COLUMN IF NOT EXISTS external_auth_code VARCHAR(120) NULL AFTER external_status_code,
    ADD COLUMN IF NOT EXISTS external_terminal VARCHAR(60) NULL AFTER external_auth_code;

ALTER TABLE payment_transactions
    ADD COLUMN IF NOT EXISTS provider_method VARCHAR(60) NULL AFTER provider_code;

CREATE INDEX IF NOT EXISTS idx_payment_orders_method ON payment_orders(payment_method);
CREATE INDEX IF NOT EXISTS idx_payment_attempts_auth_code ON payment_attempts(external_auth_code);
