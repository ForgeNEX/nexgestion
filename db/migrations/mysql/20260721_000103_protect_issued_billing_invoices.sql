-- Las facturas emitidas no son editables ni eliminables desde SQL ordinario.
-- La excepción local se habilita de forma efímera por VerifactuService tras
-- comprobar APP_ENV=local y que la factura es el extremo de su serie.
DELIMITER $$

CREATE TRIGGER trg_billing_invoices_immutable_update
BEFORE UPDATE ON billing_invoices
FOR EACH ROW
BEGIN
    IF OLD.status <> 'draft' AND (
        NOT (NEW.source_module <=> OLD.source_module) OR
        NOT (NEW.source_ref <=> OLD.source_ref) OR
        NOT (NEW.fiscal_exercise_id <=> OLD.fiscal_exercise_id) OR
        NOT (NEW.fiscal_series_id <=> OLD.fiscal_series_id) OR
        NOT (NEW.series_code <=> OLD.series_code) OR
        NOT (NEW.invoice_number <=> OLD.invoice_number) OR
        NOT (NEW.issue_date <=> OLD.issue_date) OR
        NOT (NEW.operation_date <=> OLD.operation_date) OR
        NOT (NEW.currency <=> OLD.currency) OR
        NOT (NEW.status <=> OLD.status) OR
        NOT (NEW.fiscal_mode <=> OLD.fiscal_mode) OR
        NOT (NEW.customer_name <=> OLD.customer_name) OR
        NOT (NEW.customer_tax_id <=> OLD.customer_tax_id) OR
        NOT (NEW.description <=> OLD.description) OR
        NOT (NEW.subtotal_amount <=> OLD.subtotal_amount) OR
        NOT (NEW.tax_amount <=> OLD.tax_amount) OR
        NOT (NEW.total_amount <=> OLD.total_amount) OR
        NOT (NEW.payload_json <=> OLD.payload_json) OR
        NOT (NEW.fiscal_profile_snapshot_json <=> OLD.fiscal_profile_snapshot_json) OR
        NOT (NEW.verifactu_hash <=> OLD.verifactu_hash) OR
        NOT (NEW.verifactu_qr_url <=> OLD.verifactu_qr_url) OR
        NOT (NEW.verifactu_record_xml <=> OLD.verifactu_record_xml) OR
        NOT (NEW.created_by_user_id <=> OLD.created_by_user_id)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una factura emitida es inmutable.';
    END IF;
END$$

CREATE TRIGGER trg_billing_invoices_immutable_delete
BEFORE DELETE ON billing_invoices
FOR EACH ROW
BEGIN
    IF OLD.status <> 'draft' AND COALESCE(@billing_allow_local_reversal, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una factura emitida no se puede borrar.';
    END IF;
END$$

CREATE TRIGGER trg_billing_breakdowns_immutable_update
BEFORE UPDATE ON billing_invoice_breakdowns
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM billing_invoices WHERE id = OLD.invoice_id AND status <> 'draft') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El desglose de una factura emitida es inmutable.';
    END IF;
END$$

CREATE TRIGGER trg_billing_breakdowns_immutable_delete
BEFORE DELETE ON billing_invoice_breakdowns
FOR EACH ROW
BEGIN
    IF COALESCE(@billing_allow_local_reversal, 0) <> 1
       AND EXISTS (SELECT 1 FROM billing_invoices WHERE id = OLD.invoice_id AND status <> 'draft') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El desglose de una factura emitida no se puede borrar.';
    END IF;
END$$

DELIMITER ;
