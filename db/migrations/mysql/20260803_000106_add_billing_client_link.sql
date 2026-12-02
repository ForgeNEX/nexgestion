ALTER TABLE billing_invoices
    ADD COLUMN client_id BIGINT UNSIGNED NULL AFTER source_ref,
    ADD KEY idx_billing_invoice_client (client_id);
