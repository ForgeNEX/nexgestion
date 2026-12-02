ALTER TABLE billing_invoices
    ADD COLUMN client_id INTEGER NULL;

CREATE INDEX IF NOT EXISTS idx_billing_invoice_client
    ON billing_invoices(client_id);
