ALTER TABLE billing_invoices
    ADD COLUMN corrects_invoice_id BIGINT UNSIGNED NULL AFTER fiscal_series_id,
    ADD KEY idx_billing_invoice_corrects (corrects_invoice_id),
    ADD CONSTRAINT fk_billing_invoice_corrects
        FOREIGN KEY (corrects_invoice_id) REFERENCES billing_invoices(id);
