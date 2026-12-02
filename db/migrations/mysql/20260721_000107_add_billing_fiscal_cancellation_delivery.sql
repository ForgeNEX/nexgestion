ALTER TABLE billing_fiscal_cancellations
    ADD COLUMN response_payload_json LONGTEXT NULL AFTER response_csv;
