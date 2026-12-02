CREATE TABLE IF NOT EXISTS billing_invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_module TEXT NOT NULL DEFAULT 'crm_core',
    source_ref TEXT NULL,
    series_code TEXT NOT NULL DEFAULT 'A',
    invoice_number TEXT NOT NULL,
    issue_date TEXT NOT NULL,
    operation_date TEXT NOT NULL,
    currency TEXT NOT NULL DEFAULT 'EUR',
    status TEXT NOT NULL DEFAULT 'draft',
    customer_name TEXT NOT NULL,
    customer_tax_id TEXT NULL,
    description TEXT NOT NULL,
    subtotal_amount TEXT NOT NULL DEFAULT '0.00',
    tax_amount TEXT NOT NULL DEFAULT '0.00',
    total_amount TEXT NOT NULL DEFAULT '0.00',
    payload_json TEXT NULL,
    verifactu_status TEXT NOT NULL DEFAULT 'draft',
    verifactu_hash TEXT NULL,
    verifactu_qr_url TEXT NULL,
    verifactu_record_xml TEXT NULL,
    verifactu_response_csv TEXT NULL,
    verifactu_last_error TEXT NULL,
    submitted_to_aeat_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_billing_invoice_number ON billing_invoices(series_code, invoice_number);
CREATE INDEX IF NOT EXISTS idx_billing_invoice_status ON billing_invoices(status);
CREATE INDEX IF NOT EXISTS idx_billing_invoice_verifactu_status ON billing_invoices(verifactu_status);

CREATE TABLE IF NOT EXISTS billing_invoice_breakdowns (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    tax_type TEXT NOT NULL,
    operation_type TEXT NOT NULL,
    tax_rate TEXT NOT NULL DEFAULT '0.00',
    base_amount TEXT NOT NULL DEFAULT '0.00',
    tax_amount TEXT NOT NULL DEFAULT '0.00',
    surcharge_amount TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(invoice_id) REFERENCES billing_invoices(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_billing_breakdown_invoice ON billing_invoice_breakdowns(invoice_id);

CREATE TABLE IF NOT EXISTS billing_verifactu_submissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    record_type TEXT NOT NULL DEFAULT 'registration',
    request_xml TEXT NOT NULL,
    response_status TEXT NULL,
    response_csv TEXT NULL,
    response_payload_json TEXT NULL,
    submitted_at TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(invoice_id) REFERENCES billing_invoices(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_billing_verifactu_invoice ON billing_verifactu_submissions(invoice_id);
CREATE INDEX IF NOT EXISTS idx_billing_verifactu_status ON billing_verifactu_submissions(response_status);
