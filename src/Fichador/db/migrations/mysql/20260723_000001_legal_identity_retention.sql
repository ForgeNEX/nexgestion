ALTER TABLE time_clock_staff
    ADD COLUMN legal_first_name VARCHAR(120) NULL AFTER user_id,
    ADD COLUMN legal_surnames VARCHAR(180) NULL AFTER legal_first_name,
    ADD COLUMN legal_document_type ENUM('dni', 'nie') NULL AFTER legal_surnames,
    ADD COLUMN legal_document_number VARCHAR(16) NULL AFTER legal_document_type,
    ADD COLUMN legal_identity_locked_at DATETIME NULL AFTER legal_document_number,
    ADD COLUMN contact_email VARCHAR(190) NULL AFTER legal_identity_locked_at,
    ADD COLUMN address_line1 VARCHAR(190) NULL AFTER contact_email,
    ADD COLUMN address_postal_code VARCHAR(16) NULL AFTER address_line1,
    ADD COLUMN address_locality VARCHAR(120) NULL AFTER address_postal_code,
    ADD COLUMN address_country_code CHAR(2) NULL AFTER address_locality;

ALTER TABLE time_clock_entries
    ADD COLUMN legal_name_snapshot VARCHAR(300) NULL AFTER user_id,
    ADD COLUMN legal_document_snapshot VARCHAR(20) NULL AFTER legal_name_snapshot,
    ADD COLUMN legal_identity_version SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER legal_document_snapshot;

CREATE UNIQUE INDEX uq_time_clock_staff_legal_document ON time_clock_staff (legal_document_number);
