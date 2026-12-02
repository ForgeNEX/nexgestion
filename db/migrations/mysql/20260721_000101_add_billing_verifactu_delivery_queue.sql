ALTER TABLE billing_invoices
    ADD COLUMN verifactu_queued_at DATETIME NULL AFTER verifactu_response_csv,
    ADD COLUMN verifactu_last_attempt_at DATETIME NULL AFTER verifactu_queued_at,
    ADD COLUMN verifactu_attempt_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER verifactu_last_attempt_at,
    ADD KEY idx_billing_invoice_verifactu_delivery (verifactu_status, verifactu_queued_at);
