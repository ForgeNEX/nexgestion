ALTER TABLE mod_transfers_reservations
    ADD COLUMN payment_order_id BIGINT UNSIGNED NULL AFTER status,
    ADD COLUMN payment_status VARCHAR(20) NOT NULL DEFAULT 'on_arrival' AFTER payment_order_id,
    ADD COLUMN payment_method VARCHAR(40) NULL AFTER payment_status,
    ADD COLUMN payment_provider VARCHAR(40) NULL AFTER payment_method,
    ADD COLUMN paid_at DATETIME NULL AFTER payment_provider,
    ADD KEY idx_mod_transfers_reservations_payment (payment_order_id, payment_status);
