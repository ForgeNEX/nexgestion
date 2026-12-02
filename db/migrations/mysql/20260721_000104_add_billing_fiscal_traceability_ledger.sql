CREATE TABLE IF NOT EXISTS billing_fiscal_chains (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope_key CHAR(64) NOT NULL,
    taxpayer_tax_id VARCHAR(32) NOT NULL,
    sif_id VARCHAR(120) NOT NULL,
    installation_number VARCHAR(120) NOT NULL,
    next_sequence BIGINT UNSIGNED NOT NULL DEFAULT 1,
    last_record_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_fiscal_chain_scope (scope_key),
    KEY idx_billing_fiscal_chain_taxpayer (taxpayer_tax_id, sif_id, installation_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_fiscal_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chain_id BIGINT UNSIGNED NOT NULL,
    sequence_no BIGINT UNSIGNED NOT NULL,
    record_type VARCHAR(32) NOT NULL DEFAULT 'registration',
    invoice_id BIGINT UNSIGNED NULL,
    taxpayer_tax_id VARCHAR(32) NOT NULL,
    document_number VARCHAR(120) NULL,
    document_issue_date DATE NULL,
    previous_record_id BIGINT UNSIGNED NULL,
    previous_hash CHAR(64) NULL,
    record_hash CHAR(64) NOT NULL,
    hash_generated_at VARCHAR(40) NOT NULL,
    record_xml LONGTEXT NOT NULL,
    record_xml_sha256 CHAR(64) NOT NULL,
    fiscal_snapshot_json LONGTEXT NOT NULL,
    sif_snapshot_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_fiscal_record_sequence (chain_id, sequence_no),
    UNIQUE KEY uq_billing_fiscal_record_invoice (invoice_id),
    KEY idx_billing_fiscal_record_taxpayer_date (taxpayer_tax_id, document_issue_date),
    KEY idx_billing_fiscal_record_hash (record_hash),
    CONSTRAINT fk_billing_fiscal_record_chain FOREIGN KEY (chain_id) REFERENCES billing_fiscal_chains(id),
    CONSTRAINT fk_billing_fiscal_record_invoice FOREIGN KEY (invoice_id) REFERENCES billing_invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE billing_fiscal_chains
    ADD CONSTRAINT fk_billing_fiscal_chain_last_record
    FOREIGN KEY (last_record_id) REFERENCES billing_fiscal_records(id);

DELIMITER $$

CREATE TRIGGER trg_billing_fiscal_records_immutable_update
BEFORE UPDATE ON billing_fiscal_records
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El ledger de trazabilidad fiscal es inmutable.';
END$$

CREATE TRIGGER trg_billing_fiscal_records_immutable_delete
BEFORE DELETE ON billing_fiscal_records
FOR EACH ROW
BEGIN
    IF COALESCE(@billing_allow_local_reversal, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El ledger de trazabilidad fiscal no se puede borrar.';
    END IF;
END$$

CREATE TRIGGER trg_billing_verifactu_submissions_immutable_update
BEFORE UPDATE ON billing_verifactu_submissions
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un envío fiscal registrado no se puede alterar.';
END$$

CREATE TRIGGER trg_billing_verifactu_submissions_immutable_delete
BEFORE DELETE ON billing_verifactu_submissions
FOR EACH ROW
BEGIN
    IF COALESCE(@billing_allow_local_reversal, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un envío fiscal registrado no se puede borrar.';
    END IF;
END$$

DELIMITER ;
