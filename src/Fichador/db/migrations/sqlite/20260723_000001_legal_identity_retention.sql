ALTER TABLE time_clock_staff ADD COLUMN legal_first_name TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN legal_surnames TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN legal_document_type TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN legal_document_number TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN legal_identity_locked_at TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN contact_email TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN address_line1 TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN address_postal_code TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN address_locality TEXT NULL;
ALTER TABLE time_clock_staff ADD COLUMN address_country_code TEXT NULL;

ALTER TABLE time_clock_entries ADD COLUMN legal_name_snapshot TEXT NULL;
ALTER TABLE time_clock_entries ADD COLUMN legal_document_snapshot TEXT NULL;
ALTER TABLE time_clock_entries ADD COLUMN legal_identity_version INTEGER NOT NULL DEFAULT 1;

CREATE UNIQUE INDEX IF NOT EXISTS uq_time_clock_staff_legal_document ON time_clock_staff (legal_document_number);
