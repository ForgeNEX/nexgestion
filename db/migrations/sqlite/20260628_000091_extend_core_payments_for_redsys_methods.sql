ALTER TABLE payment_orders ADD COLUMN payment_method TEXT NULL;
ALTER TABLE payment_orders ADD COLUMN return_url_ok TEXT NULL;
ALTER TABLE payment_orders ADD COLUMN return_url_ko TEXT NULL;

ALTER TABLE payment_attempts ADD COLUMN provider_operation_type TEXT NULL;
ALTER TABLE payment_attempts ADD COLUMN external_status_code TEXT NULL;
ALTER TABLE payment_attempts ADD COLUMN external_auth_code TEXT NULL;
ALTER TABLE payment_attempts ADD COLUMN external_terminal TEXT NULL;

ALTER TABLE payment_transactions ADD COLUMN provider_method TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_payment_orders_method ON payment_orders(payment_method);
CREATE INDEX IF NOT EXISTS idx_payment_attempts_auth_code ON payment_attempts(external_auth_code);
