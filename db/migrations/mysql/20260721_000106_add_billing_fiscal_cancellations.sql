-- Una anulación VERI*FACTU es un registro fiscal autónomo: no muta ni borra
-- la factura de alta a la que se refiere.
CREATE TABLE IF NOT EXISTS billing_fiscal_cancellations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'ready',
    record_hash CHAR(64) NOT NULL,
    record_xml LONGTEXT NOT NULL,
    queued_at DATETIME NULL,
    last_attempt_at DATETIME NULL,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    response_csv VARCHAR(128) NULL,
    last_error TEXT NULL,
    submitted_at DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_fiscal_cancellation_invoice (invoice_id),
    KEY idx_billing_fiscal_cancellation_status (status, queued_at),
    CONSTRAINT fk_billing_fiscal_cancellation_invoice FOREIGN KEY (invoice_id) REFERENCES billing_invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE billing_fiscal_records
    ADD COLUMN cancellation_id BIGINT UNSIGNED NULL AFTER invoice_id,
    ADD UNIQUE KEY uq_billing_fiscal_record_cancellation (cancellation_id),
    ADD KEY idx_billing_fiscal_record_cancellation (cancellation_id),
    ADD CONSTRAINT fk_billing_fiscal_record_cancellation
        FOREIGN KEY (cancellation_id) REFERENCES billing_fiscal_cancellations(id);

DELIMITER $$

CREATE TRIGGER trg_billing_fiscal_cancellations_immutable_update
BEFORE UPDATE ON billing_fiscal_cancellations
FOR EACH ROW
BEGIN
    IF NOT (NEW.invoice_id <=> OLD.invoice_id)
       OR NOT (NEW.record_hash <=> OLD.record_hash)
       OR NOT (NEW.record_xml <=> OLD.record_xml)
       OR NOT (NEW.created_by_user_id <=> OLD.created_by_user_id)
       OR NOT (NEW.created_at <=> OLD.created_at) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro de anulación fiscal es inmutable.';
    END IF;
END$$

CREATE TRIGGER trg_billing_fiscal_cancellations_immutable_delete
BEFORE DELETE ON billing_fiscal_cancellations
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un registro de anulación fiscal no se puede borrar.';
END$$

DELIMITER ;
