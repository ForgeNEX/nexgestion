ALTER TABLE billing_invoices
    ADD COLUMN corrects_invoice_id INTEGER NULL;

CREATE INDEX IF NOT EXISTS idx_billing_invoice_corrects
    ON billing_invoices(corrects_invoice_id);
