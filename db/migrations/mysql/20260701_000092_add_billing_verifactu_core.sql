CREATE TABLE IF NOT EXISTS billing_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_module VARCHAR(120) NOT NULL DEFAULT 'crm_core',
    source_ref VARCHAR(190) NULL,
    series_code VARCHAR(40) NOT NULL DEFAULT 'A',
    invoice_number VARCHAR(120) NOT NULL,
    issue_date DATE NOT NULL,
    operation_date DATE NOT NULL,
    currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    customer_name VARCHAR(190) NOT NULL,
    customer_tax_id VARCHAR(64) NULL,
    description VARCHAR(500) NOT NULL,
    subtotal_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    payload_json LONGTEXT NULL,
    verifactu_status VARCHAR(40) NOT NULL DEFAULT 'draft',
    verifactu_hash CHAR(64) NULL,
    verifactu_qr_url VARCHAR(1024) NULL,
    verifactu_record_xml LONGTEXT NULL,
    verifactu_response_csv VARCHAR(255) NULL,
    verifactu_last_error TEXT NULL,
    submitted_to_aeat_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_invoice_number (series_code, invoice_number),
    KEY idx_billing_invoice_status (status),
    KEY idx_billing_invoice_verifactu_status (verifactu_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_invoice_breakdowns (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    tax_type VARCHAR(32) NOT NULL,
    operation_type VARCHAR(32) NOT NULL,
    tax_rate DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    base_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    surcharge_amount DECIMAL(14,2) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_billing_breakdown_invoice (invoice_id),
    CONSTRAINT fk_billing_breakdown_invoice
        FOREIGN KEY (invoice_id) REFERENCES billing_invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_verifactu_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    record_type VARCHAR(32) NOT NULL DEFAULT 'registration',
    request_xml LONGTEXT NOT NULL,
    response_status VARCHAR(40) NULL,
    response_csv VARCHAR(255) NULL,
    response_payload_json LONGTEXT NULL,
    submitted_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_billing_verifactu_invoice (invoice_id),
    KEY idx_billing_verifactu_status (response_status),
    CONSTRAINT fk_billing_verifactu_invoice
        FOREIGN KEY (invoice_id) REFERENCES billing_invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
