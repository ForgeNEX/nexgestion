CREATE TABLE IF NOT EXISTS res_hospitality_operators (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    activity_mode TEXT NOT NULL DEFAULT 'professional',
    legal_name_enc TEXT NOT NULL,
    tax_id_enc TEXT NOT NULL,
    municipality TEXT NOT NULL,
    province TEXT NOT NULL,
    contact_phone_enc TEXT NULL,
    contact_email_enc TEXT NULL,
    website_url TEXT NULL,
    listing_url TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(property_id),
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS res_hospitality_establishments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    operator_id INTEGER NOT NULL,
    establishment_type TEXT NOT NULL,
    display_name TEXT NOT NULL,
    address_line TEXT NOT NULL,
    postal_code TEXT NOT NULL,
    city TEXT NOT NULL,
    province TEXT NOT NULL,
    country_code TEXT NOT NULL DEFAULT 'ES',
    room_count INTEGER NOT NULL DEFAULT 0,
    has_internet INTEGER NOT NULL DEFAULT 0,
    valid_from TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(property_id),
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (operator_id) REFERENCES res_hospitality_operators(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_hospitality_establishments_operator ON res_hospitality_establishments(operator_id);

CREATE TABLE IF NOT EXISTS res_stay_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    property_id INTEGER NOT NULL,
    contract_reference TEXT NOT NULL,
    contract_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    planned_checkin_at TEXT NOT NULL,
    planned_checkout_at TEXT NOT NULL,
    actual_checkin_at TEXT NULL,
    actual_checkout_at TEXT NULL,
    traveler_count INTEGER NOT NULL DEFAULT 0,
    legal_source_version TEXT NOT NULL DEFAULT 'rd933_2021_annex_i_a',
    retention_until TEXT NULL,
    legal_hold_until TEXT NULL,
    locked_at TEXT NULL,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(reservation_id),
    UNIQUE(property_id, contract_reference),
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE RESTRICT,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_stay_records_property_status ON res_stay_records(property_id, status);
CREATE INDEX IF NOT EXISTS idx_res_stay_records_retention ON res_stay_records(retention_until);

CREATE TABLE IF NOT EXISTS res_travelers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    stay_record_id INTEGER NOT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    given_name_enc TEXT NOT NULL,
    first_surname_enc TEXT NOT NULL,
    second_surname_enc TEXT NULL,
    sex_code_enc TEXT NULL,
    document_type_enc TEXT NULL,
    document_number_enc TEXT NULL,
    document_support_number_enc TEXT NULL,
    nationality_code_enc TEXT NULL,
    birth_date_enc TEXT NULL,
    residence_address_enc TEXT NULL,
    residence_city_enc TEXT NULL,
    residence_country_code_enc TEXT NULL,
    phone_enc TEXT NULL,
    mobile_enc TEXT NULL,
    email_enc TEXT NULL,
    is_minor INTEGER NOT NULL DEFAULT 0,
    signature_required INTEGER NOT NULL DEFAULT 1,
    responsible_traveler_id INTEGER NULL,
    relationship_to_responsible_enc TEXT NULL,
    verification_status TEXT NOT NULL DEFAULT 'unverified',
    verification_method TEXT NULL,
    verified_at TEXT NULL,
    verified_by INTEGER NULL,
    record_version INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (stay_record_id) REFERENCES res_stay_records(id) ON DELETE RESTRICT,
    FOREIGN KEY (responsible_traveler_id) REFERENCES res_travelers(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_travelers_stay ON res_travelers(stay_record_id);
CREATE INDEX IF NOT EXISTS idx_res_travelers_minor ON res_travelers(stay_record_id, is_minor);
CREATE INDEX IF NOT EXISTS idx_res_travelers_verification ON res_travelers(stay_record_id, verification_status);

CREATE TABLE IF NOT EXISTS res_entry_forms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    stay_record_id INTEGER NOT NULL,
    traveler_id INTEGER NOT NULL,
    form_reference TEXT NOT NULL,
    form_version INTEGER NOT NULL DEFAULT 1,
    legal_source_version TEXT NOT NULL DEFAULT 'rd933_2021_annex_i_a',
    content_snapshot_enc TEXT NOT NULL,
    content_hash TEXT NOT NULL,
    signature_method TEXT NOT NULL,
    signature_evidence_enc TEXT NOT NULL,
    signature_hash TEXT NOT NULL,
    signed_at TEXT NOT NULL,
    witnessed_by INTEGER NULL,
    supersedes_entry_form_id INTEGER NULL,
    retention_until TEXT NOT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(form_reference, form_version),
    UNIQUE(traveler_id, form_version),
    FOREIGN KEY (stay_record_id) REFERENCES res_stay_records(id) ON DELETE RESTRICT,
    FOREIGN KEY (traveler_id) REFERENCES res_travelers(id) ON DELETE RESTRICT,
    FOREIGN KEY (supersedes_entry_form_id) REFERENCES res_entry_forms(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_entry_forms_stay ON res_entry_forms(stay_record_id);
CREATE INDEX IF NOT EXISTS idx_res_entry_forms_signed ON res_entry_forms(signed_at);
CREATE INDEX IF NOT EXISTS idx_res_entry_forms_retention ON res_entry_forms(retention_until);

CREATE TABLE IF NOT EXISTS res_compliance_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    stay_record_id INTEGER NOT NULL,
    property_id INTEGER NOT NULL,
    reservation_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    event_key TEXT NOT NULL,
    schema_version TEXT NOT NULL,
    payload_snapshot_enc TEXT NOT NULL,
    payload_hash TEXT NOT NULL,
    occurred_at TEXT NOT NULL,
    deadline_at TEXT NULL,
    supersedes_snapshot_id INTEGER NULL,
    retention_until TEXT NOT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(event_key),
    FOREIGN KEY (stay_record_id) REFERENCES res_stay_records(id) ON DELETE RESTRICT,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE RESTRICT,
    FOREIGN KEY (supersedes_snapshot_id) REFERENCES res_compliance_snapshots(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_compliance_snapshots_stay_event ON res_compliance_snapshots(stay_record_id, event_type);
CREATE INDEX IF NOT EXISTS idx_res_compliance_snapshots_deadline ON res_compliance_snapshots(deadline_at);
CREATE INDEX IF NOT EXISTS idx_res_compliance_snapshots_retention ON res_compliance_snapshots(retention_until);

CREATE TABLE IF NOT EXISTS res_compliance_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    reservation_id INTEGER NULL,
    actor_user_id INTEGER NULL,
    action_key TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    reason_code TEXT NULL,
    metadata_safe_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_compliance_audit_entity ON res_compliance_audit_log(entity_type, entity_id, created_at);
CREATE INDEX IF NOT EXISTS idx_res_compliance_audit_reservation ON res_compliance_audit_log(reservation_id, created_at);
CREATE INDEX IF NOT EXISTS idx_res_compliance_audit_actor ON res_compliance_audit_log(actor_user_id, created_at);
