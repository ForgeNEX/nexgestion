CREATE TABLE IF NOT EXISTS mod_re_properties (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    ref_code TEXT NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    slug TEXT NULL,
    property_type TEXT NOT NULL DEFAULT 'apartment',
    transaction_type TEXT NOT NULL DEFAULT 'sale',
    status TEXT NOT NULL DEFAULT 'available',
    visibility_state TEXT NOT NULL DEFAULT 'public',
    price REAL NOT NULL DEFAULT 0.00,
    surface_area INTEGER NULL,
    bedrooms INTEGER NULL DEFAULT 0,
    bathrooms INTEGER NULL DEFAULT 0,
    address TEXT NULL,
    city TEXT NULL,
    postal_code TEXT NULL,
    country TEXT NULL,
    province TEXT NULL,
    neighborhood TEXT NULL,
    zone_label TEXT NULL,
    building_block TEXT NULL,
    staircase_label TEXT NULL,
    height_label TEXT NULL,
    door_label TEXT NULL,
    latitude REAL NULL,
    longitude REAL NULL,
    agent_user_id INTEGER NULL,
    year_built INTEGER NULL,
    floor_label TEXT NULL,
    usable_area INTEGER NULL,
    built_area INTEGER NULL,
    toilets INTEGER NULL DEFAULT 0,
    balconies INTEGER NULL DEFAULT 0,
    terrace_count INTEGER NULL DEFAULT 0,
    community_fee REAL NULL,
    community_fee_public INTEGER NOT NULL DEFAULT 0,
    ibi_fee REAL NULL,
    ibi_fee_public INTEGER NOT NULL DEFAULT 0,
    price_on_request INTEGER NOT NULL DEFAULT 0,
    habitability_certificate TEXT NULL,
    key_delivery_date TEXT NULL,
    housing_use TEXT NULL,
    orientation TEXT NULL,
    storage_detail TEXT NULL,
    garage_detail TEXT NULL,
    land_detail TEXT NULL,
    internal_notes TEXT NULL,
    owner_internal_notes TEXT NULL,
    has_key_holder INTEGER NOT NULL DEFAULT 0,
    key_holder_detail TEXT NULL,
    honorarios_percent REAL NULL,
    commission_fixed REAL NULL,
    commission_payer TEXT NULL,
    mandate_type TEXT NOT NULL DEFAULT 'none',
    mandate_status TEXT NOT NULL DEFAULT 'pending',
    mandate_reference TEXT NULL,
    mandate_start_date TEXT NULL,
    mandate_end_date TEXT NULL,
    mandate_signed_at TEXT NULL,
    owner_asking_price REAL NULL,
    recommended_price REAL NULL,
    valuation_price REAL NULL,
    owner_minimum_price REAL NULL,
    owner_requirements TEXT NULL,
    mandate_notes TEXT NULL,
    show_exact_location INTEGER NOT NULL DEFAULT 0,
    use_title_on_web INTEGER NOT NULL DEFAULT 1,
    captor_user_id INTEGER NULL,
    office_label TEXT NULL,
    energy_rating TEXT NULL,
    energy_consumption_scale TEXT NULL,
    energy_consumption_value REAL NULL,
    energy_consumption_na INTEGER NOT NULL DEFAULT 0,
    energy_emissions_scale TEXT NULL,
    energy_emissions_value REAL NULL,
    energy_emissions_na INTEGER NOT NULL DEFAULT 0,
    features_json TEXT NULL,
    description_json TEXT NULL,
    has_elevator INTEGER NOT NULL DEFAULT 0,
    has_terrace INTEGER NOT NULL DEFAULT 0,
    has_parking INTEGER NOT NULL DEFAULT 0,
    has_storage_room INTEGER NOT NULL DEFAULT 0,
    is_exclusive INTEGER NOT NULL DEFAULT 0,
    is_featured INTEGER NOT NULL DEFAULT 0,
    captured_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_prop_client ON mod_re_properties(client_id);
CREATE INDEX IF NOT EXISTS idx_re_prop_status ON mod_re_properties(status);
CREATE INDEX IF NOT EXISTS idx_re_prop_type ON mod_re_properties(property_type);
CREATE INDEX IF NOT EXISTS idx_re_prop_visibility ON mod_re_properties(visibility_state);
CREATE INDEX IF NOT EXISTS idx_re_prop_slug ON mod_re_properties(slug);
CREATE INDEX IF NOT EXISTS idx_re_prop_agent ON mod_re_properties(agent_user_id);
CREATE INDEX IF NOT EXISTS idx_re_prop_captor ON mod_re_properties(captor_user_id);
CREATE INDEX IF NOT EXISTS idx_re_prop_mandate ON mod_re_properties(mandate_status, mandate_end_date);

CREATE TABLE IF NOT EXISTS mod_re_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    image_path TEXT NOT NULL,
    media_kind TEXT NOT NULL DEFAULT 'photo',
    is_public INTEGER NOT NULL DEFAULT 1,
    label TEXT NULL,
    is_main INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_re_img_prop ON mod_re_images(property_id);
CREATE INDEX IF NOT EXISTS idx_re_img_kind ON mod_re_images(property_id, media_kind);

CREATE TABLE IF NOT EXISTS mod_re_property_activity (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    metadata_json TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_activity_property_date ON mod_re_property_activity(property_id, created_at, id);
CREATE INDEX IF NOT EXISTS idx_re_activity_type ON mod_re_property_activity(event_type);

CREATE TABLE IF NOT EXISTS mod_re_property_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    document_type TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'legal',
    label TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    is_required INTEGER NOT NULL DEFAULT 1,
    due_date TEXT NULL,
    issued_at TEXT NULL,
    expires_at TEXT NULL,
    received_at TEXT NULL,
    validated_at TEXT NULL,
    media_id INTEGER NULL,
    notes TEXT NULL,
    validation_notes TEXT NULL,
    validated_by_user_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (property_id, document_type),
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (media_id) REFERENCES mod_re_images(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (validated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_documents_property_status ON mod_re_property_documents(property_id, status);
CREATE INDEX IF NOT EXISTS idx_re_documents_due_date ON mod_re_property_documents(due_date);
CREATE INDEX IF NOT EXISTS idx_re_documents_expiry ON mod_re_property_documents(expires_at, status);

CREATE TABLE IF NOT EXISTS mod_re_property_visits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    calendar_event_id INTEGER NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    agent_user_id INTEGER NULL,
    visitor_name TEXT NULL,
    visitor_email TEXT NULL,
    visitor_phone TEXT NULL,
    status TEXT NOT NULL DEFAULT 'scheduled',
    result TEXT NULL,
    feedback TEXT NULL,
    rating INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (calendar_event_id) REFERENCES core_calendar_events(id) ON DELETE SET NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_visits_property_start ON mod_re_property_visits(property_id, calendar_event_id);
CREATE INDEX IF NOT EXISTS idx_re_visits_status ON mod_re_property_visits(status);

CREATE TABLE IF NOT EXISTS mod_re_demand_profiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NULL,
    client_id INTEGER NULL,
    name TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    transaction_type TEXT NULL,
    property_type TEXT NULL,
    min_price REAL NULL,
    max_price REAL NULL,
    min_bedrooms INTEGER NULL,
    max_bedrooms INTEGER NULL,
    min_bathrooms INTEGER NULL,
    max_bathrooms INTEGER NULL,
    min_surface_area INTEGER NULL,
    max_surface_area INTEGER NULL,
    country TEXT NULL,
    province TEXT NULL,
    city TEXT NULL,
    zone_label TEXT NULL,
    features_json TEXT NULL,
    notes TEXT NULL,
    alert_enabled INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_demand_status ON mod_re_demand_profiles(status, updated_at);
CREATE INDEX IF NOT EXISTS idx_re_demand_prospect ON mod_re_demand_profiles(prospect_id);
CREATE INDEX IF NOT EXISTS idx_re_demand_client ON mod_re_demand_profiles(client_id);

CREATE TABLE IF NOT EXISTS mod_re_property_matches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    demand_profile_id INTEGER NOT NULL,
    score INTEGER NOT NULL DEFAULT 0,
    matched_json TEXT NULL,
    status TEXT NOT NULL DEFAULT 'new',
    last_notified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (property_id, demand_profile_id),
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (demand_profile_id) REFERENCES mod_re_demand_profiles(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_re_matches_property_score ON mod_re_property_matches(property_id, score);
CREATE INDEX IF NOT EXISTS idx_re_matches_demand_status ON mod_re_property_matches(demand_profile_id, status);

CREATE TABLE IF NOT EXISTS mod_re_property_offers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    core_proposal_id INTEGER NULL,
    offer_reference TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    offered_price REAL NOT NULL DEFAULT 0,
    deposit_amount REAL NULL,
    counter_offer_price REAL NULL,
    valid_until TEXT NULL,
    financing_status TEXT NULL,
    conditions TEXT NULL,
    submitted_at DATETIME NULL,
    responded_at DATETIME NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (core_proposal_id) REFERENCES core_proposals(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_offers_property_status ON mod_re_property_offers(property_id, status, updated_at);
CREATE INDEX IF NOT EXISTS idx_re_offers_client ON mod_re_property_offers(client_id);
CREATE INDEX IF NOT EXISTS idx_re_offers_prospect ON mod_re_property_offers(prospect_id);

CREATE TABLE IF NOT EXISTS mod_re_property_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    property_id INTEGER NOT NULL,
    offer_id INTEGER NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    reservation_price REAL NOT NULL DEFAULT 0,
    deposit_amount REAL NULL,
    expires_at TEXT NULL,
    paid_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    completed_at DATETIME NULL,
    contract_reference TEXT NULL,
    closing_notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
    FOREIGN KEY (offer_id) REFERENCES mod_re_property_offers(id) ON DELETE SET NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_re_reservations_property_status ON mod_re_property_reservations(property_id, status, updated_at);
CREATE INDEX IF NOT EXISTS idx_re_reservations_expiry ON mod_re_property_reservations(expires_at, status);
