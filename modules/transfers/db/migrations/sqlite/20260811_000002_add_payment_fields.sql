ALTER TABLE mod_transfers_reservations ADD COLUMN payment_order_id INTEGER NULL;
ALTER TABLE mod_transfers_reservations ADD COLUMN payment_status TEXT NOT NULL DEFAULT 'on_arrival';
ALTER TABLE mod_transfers_reservations ADD COLUMN payment_method TEXT NULL;
ALTER TABLE mod_transfers_reservations ADD COLUMN payment_provider TEXT NULL;
ALTER TABLE mod_transfers_reservations ADD COLUMN paid_at TEXT NULL;
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_payment ON mod_transfers_reservations(payment_order_id, payment_status);
