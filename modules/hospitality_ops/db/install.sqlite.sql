CREATE TABLE IF NOT EXISTS res_module_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS res_properties (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    code TEXT NOT NULL UNIQUE,
    property_type TEXT NOT NULL DEFAULT 'hotel',
    address_line TEXT NULL,
    postal_code TEXT NULL,
    city TEXT NULL,
    province TEXT NULL,
    country TEXT NULL,
    star_rating INTEGER NOT NULL DEFAULT 0,
    latitude REAL NULL,
    longitude REAL NULL,
    timezone TEXT NOT NULL DEFAULT 'Europe/Madrid',
    contact_phone TEXT NULL,
    contact_email TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_res_properties_active ON res_properties(is_active);

CREATE TABLE IF NOT EXISTS res_unit_types (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    code TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    default_capacity_base INTEGER NOT NULL DEFAULT 1,
    default_capacity_max INTEGER NOT NULL DEFAULT 1,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS res_units (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    unit_type_id INTEGER NULL,
    unit_code TEXT NOT NULL,
    name TEXT NOT NULL,
    floor_label TEXT NULL,
    capacity_base INTEGER NOT NULL DEFAULT 1,
    capacity_max INTEGER NOT NULL DEFAULT 1,
    bed_count INTEGER NOT NULL DEFAULT 1,
    has_air_conditioning INTEGER NOT NULL DEFAULT 0,
    has_tv INTEGER NOT NULL DEFAULT 0,
    has_heating INTEGER NOT NULL DEFAULT 0,
    has_cold_water INTEGER NOT NULL DEFAULT 1,
    has_hot_water INTEGER NOT NULL DEFAULT 1,
    status TEXT NOT NULL DEFAULT 'available',
    clean_status TEXT NOT NULL DEFAULT 'not_required',
    access_mode TEXT NOT NULL DEFAULT 'physical_key',
    default_nightly_rate REAL NOT NULL DEFAULT 0,
    notes TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_type_id) REFERENCES res_unit_types(id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_res_units_property_code ON res_units(property_id, unit_code);
CREATE INDEX IF NOT EXISTS idx_res_units_property ON res_units(property_id);
CREATE INDEX IF NOT EXISTS idx_res_units_status ON res_units(status);

CREATE TABLE IF NOT EXISTS res_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    source_channel TEXT NOT NULL DEFAULT 'manual',
    booking_reference TEXT NULL,
    guest_name TEXT NOT NULL,
    guest_email TEXT NULL,
    guest_phone TEXT NULL,
    checkin_date TEXT NOT NULL,
    checkout_date TEXT NOT NULL,
    arrival_time_expected TEXT NULL,
    departure_time_expected TEXT NULL,
    actual_checkin_at TEXT NULL,
    adults INTEGER NOT NULL DEFAULT 1,
    children INTEGER NOT NULL DEFAULT 0,
    babies INTEGER NOT NULL DEFAULT 0,
    pets INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'confirmed',
    stay_status TEXT NOT NULL DEFAULT 'booked',
    payment_status TEXT NOT NULL DEFAULT 'pending',
    nightly_rate REAL NOT NULL DEFAULT 0,
    subtotal_amount REAL NOT NULL DEFAULT 0,
    discount_amount REAL NOT NULL DEFAULT 0,
    total_amount REAL NOT NULL DEFAULT 0,
    balance_due_amount REAL NOT NULL DEFAULT 0,
    internal_notes TEXT NULL,
    guest_notes TEXT NULL,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_reservations_unit ON res_reservations(unit_id);
CREATE INDEX IF NOT EXISTS idx_res_reservations_dates ON res_reservations(checkin_date, checkout_date);
CREATE INDEX IF NOT EXISTS idx_res_reservations_status ON res_reservations(status);

CREATE TABLE IF NOT EXISTS res_reservation_guests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(reservation_id, client_id),
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_reservation ON res_reservation_guests(reservation_id, is_primary);
CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_client ON res_reservation_guests(client_id);

CREATE TABLE IF NOT EXISTS res_payment_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    source_type TEXT NOT NULL DEFAULT 'manual_url',
    provider_key TEXT NOT NULL DEFAULT 'manual',
    link_label TEXT NOT NULL,
    payment_url TEXT NULL,
    amount REAL NOT NULL DEFAULT 0,
    currency TEXT NOT NULL DEFAULT 'EUR',
    status TEXT NOT NULL DEFAULT 'draft',
    core_order_id INTEGER NULL,
    external_reference TEXT NULL,
    expires_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_res_payment_links_reservation ON res_payment_links(reservation_id);
CREATE INDEX IF NOT EXISTS idx_res_payment_links_status ON res_payment_links(status);
CREATE INDEX IF NOT EXISTS idx_res_payment_links_core_order ON res_payment_links(core_order_id);

CREATE TABLE IF NOT EXISTS res_maintenance_blocks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    block_type TEXT NOT NULL DEFAULT 'maintenance',
    title TEXT NOT NULL,
    reason TEXT NULL,
    start_date TEXT NOT NULL,
    end_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_blocks_unit ON res_maintenance_blocks(unit_id);
CREATE INDEX IF NOT EXISTS idx_res_blocks_dates ON res_maintenance_blocks(start_date, end_date);

CREATE TABLE IF NOT EXISTS res_access_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    provider_key TEXT NOT NULL DEFAULT 'manual',
    device_role TEXT NOT NULL DEFAULT 'unit',
    device_label TEXT NOT NULL,
    external_device_id TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_access_devices_unit ON res_access_devices(unit_id);
CREATE INDEX IF NOT EXISTS idx_res_access_devices_provider ON res_access_devices(provider_key);
CREATE INDEX IF NOT EXISTS idx_res_access_devices_property_role ON res_access_devices(property_id, device_role);

CREATE TABLE IF NOT EXISTS res_access_credentials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NULL,
    unit_id INTEGER NOT NULL,
    access_device_id INTEGER NULL,
    access_type TEXT NOT NULL DEFAULT 'manual_pin',
    provider_key TEXT NOT NULL DEFAULT 'manual',
    credential_label TEXT NULL,
    code_value TEXT NULL,
    external_credential_id TEXT NULL,
    valid_from TEXT NULL,
    valid_until TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    payload_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE SET NULL,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT,
    FOREIGN KEY (access_device_id) REFERENCES res_access_devices(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_res_access_credentials_reservation ON res_access_credentials(reservation_id);
CREATE INDEX IF NOT EXISTS idx_res_access_credentials_unit ON res_access_credentials(unit_id);
CREATE INDEX IF NOT EXISTS idx_res_access_credentials_status ON res_access_credentials(status);

CREATE TABLE IF NOT EXISTS res_access_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    access_credential_id INTEGER NULL,
    access_device_id INTEGER NULL,
    reservation_id INTEGER NULL,
    log_type TEXT NOT NULL,
    provider_key TEXT NOT NULL DEFAULT 'manual',
    message TEXT NULL,
    payload_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (access_credential_id) REFERENCES res_access_credentials(id) ON DELETE SET NULL,
    FOREIGN KEY (access_device_id) REFERENCES res_access_devices(id) ON DELETE SET NULL,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_res_access_logs_credential ON res_access_logs(access_credential_id);
CREATE INDEX IF NOT EXISTS idx_res_access_logs_device ON res_access_logs(access_device_id);
CREATE INDEX IF NOT EXISTS idx_res_access_logs_reservation ON res_access_logs(reservation_id);

CREATE TABLE IF NOT EXISTS res_unit_access_guides (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    access_mode TEXT NOT NULL DEFAULT 'manual',
    provider_key TEXT NOT NULL DEFAULT 'manual',
    guide_title TEXT NULL,
    manual_code TEXT NULL,
    lockbox_location TEXT NULL,
    lockbox_code TEXT NULL,
    wifi_name TEXT NULL,
    wifi_password TEXT NULL,
    arrival_guide_url TEXT NULL,
    video_url TEXT NULL,
    photos_json TEXT NULL,
    access_instructions_html TEXT NULL,
    fallback_instructions_html TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(unit_id),
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_unit_access_guides_property ON res_unit_access_guides(property_id);

CREATE TABLE IF NOT EXISTS res_message_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NULL,
    event_key TEXT NOT NULL,
    channel TEXT NOT NULL DEFAULT 'email',
    template_name TEXT NOT NULL,
    subject_template TEXT NOT NULL,
    html_template TEXT NOT NULL,
    text_template TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_res_message_templates_property ON res_message_templates(property_id);
CREATE INDEX IF NOT EXISTS idx_res_message_templates_event ON res_message_templates(event_key);

CREATE TABLE IF NOT EXISTS res_message_deliveries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    template_id INTEGER NULL,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    access_credential_id INTEGER NULL,
    channel TEXT NOT NULL DEFAULT 'email',
    event_key TEXT NOT NULL,
    recipient_name TEXT NULL,
    recipient_contact TEXT NOT NULL,
    subject_rendered TEXT NOT NULL,
    body_rendered TEXT NOT NULL,
    access_code_hash TEXT NULL,
    access_code_last4 TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    provider_response TEXT NULL,
    sent_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE RESTRICT,
    FOREIGN KEY (template_id) REFERENCES res_message_templates(id) ON DELETE SET NULL,
    FOREIGN KEY (access_credential_id) REFERENCES res_access_credentials(id) ON DELETE SET NULL,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_reservation ON res_message_deliveries(reservation_id);
CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_template ON res_message_deliveries(template_id);
CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_status ON res_message_deliveries(status);
CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_credential ON res_message_deliveries(access_credential_id);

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

INSERT INTO res_unit_types (name, code, description, default_capacity_base, default_capacity_max, is_active)
SELECT 'Habitación', 'habitacion', 'Habitación o estancia estándar', 2, 2, 1
WHERE NOT EXISTS (SELECT 1 FROM res_unit_types WHERE code = 'habitacion');
INSERT INTO res_unit_types (name, code, description, default_capacity_base, default_capacity_max, is_active)
SELECT 'Suite', 'suite', 'Suite o junior suite', 2, 4, 1
WHERE NOT EXISTS (SELECT 1 FROM res_unit_types WHERE code = 'suite');
INSERT INTO res_unit_types (name, code, description, default_capacity_base, default_capacity_max, is_active)
SELECT 'Apartamento', 'apartamento', 'Apartamento turístico', 2, 6, 1
WHERE NOT EXISTS (SELECT 1 FROM res_unit_types WHERE code = 'apartamento');
INSERT INTO res_unit_types (name, code, description, default_capacity_base, default_capacity_max, is_active)
SELECT 'Estudio', 'estudio', 'Estudio o monoambiente', 2, 3, 1
WHERE NOT EXISTS (SELECT 1 FROM res_unit_types WHERE code = 'estudio');

CREATE TABLE IF NOT EXISTS res_access_bundles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL UNIQUE,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    provider_key TEXT NOT NULL DEFAULT 'ttlock',
    credential_label TEXT NOT NULL,
    code_hash TEXT NULL,
    code_last4 TEXT NULL,
    valid_from TEXT NOT NULL,
    valid_until TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    last_error TEXT NULL,
    activated_at TEXT NULL,
    revoked_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_access_bundles_status ON res_access_bundles(status);
CREATE INDEX IF NOT EXISTS idx_res_access_bundles_unit ON res_access_bundles(unit_id);

CREATE TABLE IF NOT EXISTS res_access_bundle_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    bundle_id INTEGER NOT NULL,
    access_device_id INTEGER NOT NULL,
    access_credential_id INTEGER NULL,
    device_role TEXT NOT NULL DEFAULT 'unit',
    status TEXT NOT NULL DEFAULT 'pending',
    external_credential_id TEXT NULL,
    error_message TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(bundle_id, access_device_id),
    FOREIGN KEY (bundle_id) REFERENCES res_access_bundles(id) ON DELETE CASCADE,
    FOREIGN KEY (access_device_id) REFERENCES res_access_devices(id) ON DELETE RESTRICT,
    FOREIGN KEY (access_credential_id) REFERENCES res_access_credentials(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_res_access_bundle_items_status ON res_access_bundle_items(status);
CREATE INDEX IF NOT EXISTS idx_res_access_bundle_items_credential ON res_access_bundle_items(access_credential_id);
