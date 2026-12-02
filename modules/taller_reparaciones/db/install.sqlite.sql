CREATE TABLE IF NOT EXISTS mod_tr_vehicles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    plate TEXT NOT NULL,
    vin TEXT,
    brand TEXT,
    model TEXT,
    model_year INTEGER,
    color TEXT,
    mileage INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (plate),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_tr_work_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    vehicle_id INTEGER NOT NULL,
    public_code TEXT NOT NULL,
    security_lastname TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'recibido',
    order_type TEXT NOT NULL DEFAULT 'reparacion',
    priority TEXT NOT NULL DEFAULT 'media',
    breakdown_reason TEXT,
    general_notes TEXT,
    assigned_user_id INTEGER,
    promised_delivery_at DATETIME,
    intake_fuel_level TEXT,
    intake_key_count INTEGER,
    intake_warning_lights TEXT,
    intake_visible_damage TEXT,
    intake_accessories TEXT,
    intake_checklist_json TEXT,
    intake_signature_data TEXT,
    payment_status TEXT NOT NULL DEFAULT 'pending',
    payment_method TEXT,
    payment_due_at DATETIME,
    paid_at DATETIME,
    paid_amount DECIMAL(10,2),
    payment_notes TEXT,
    opened_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME,
    created_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (public_code),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES mod_tr_vehicles(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_tr_work_order_findings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    component_key TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'medium',
    status TEXT NOT NULL DEFAULT 'open',
    title TEXT NOT NULL,
    description TEXT,
    created_by_user_id INTEGER,
    resolved_by_user_id INTEGER,
    resolved_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_component
    ON mod_tr_work_order_findings(work_order_id, component_key);
CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_status
    ON mod_tr_work_order_findings(work_order_id, status);
CREATE TABLE IF NOT EXISTS mod_tr_work_order_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    event_type TEXT NOT NULL DEFAULT 'note',
    title TEXT NOT NULL,
    description TEXT,
    is_public INTEGER NOT NULL DEFAULT 0,
    event_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_tr_work_orders_priority ON mod_tr_work_orders(priority);

CREATE TABLE IF NOT EXISTS mod_tr_parts_used (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    part_name TEXT NOT NULL,
    erp_product_id INTEGER NULL,
    erp_product_sku TEXT NULL,
    erp_supplier_id INTEGER NULL,
    erp_purchase_order_id INTEGER NULL,
    erp_purchase_order_line_id INTEGER NULL,
    quantity REAL NOT NULL DEFAULT 1.00,
    unit_cost REAL NOT NULL DEFAULT 0.00,
    unit_price REAL NOT NULL DEFAULT 0.00,
    supplier_id INTEGER,
    supplier_name TEXT,
    supplier_reference TEXT,
    supply_status TEXT NOT NULL DEFAULT 'stock',
    expected_at DATETIME,
    ordered_at DATETIME,
    received_at DATETIME,
    installed_at DATETIME,
    supply_notes TEXT,
    is_public INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_tr_suppliers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT,
    phone TEXT,
    contact_name TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_tr_suppliers_active ON mod_tr_suppliers(is_active);
CREATE INDEX IF NOT EXISTS idx_mod_tr_suppliers_name ON mod_tr_suppliers(name);

CREATE TABLE IF NOT EXISTS mod_tr_supplier_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_id INTEGER NULL,
    supplier_name TEXT NOT NULL,
    public_code TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_cost REAL NOT NULL DEFAULT 0.00,
    created_by_user_id INTEGER NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    received_at DATETIME NULL,
    UNIQUE (public_code)
);

CREATE TABLE IF NOT EXISTS mod_tr_supplier_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_order_id INTEGER NOT NULL,
    work_order_id INTEGER NOT NULL,
    part_id INTEGER NOT NULL,
    part_name TEXT NOT NULL,
    quantity REAL NOT NULL DEFAULT 1.00,
    unit_cost REAL NOT NULL DEFAULT 0.00,
    supplier_reference TEXT NULL,
    expected_at DATETIME NULL,
    supply_status TEXT NOT NULL DEFAULT 'to_order',
    line_total REAL NOT NULL DEFAULT 0.00,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_order_id) REFERENCES mod_tr_supplier_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_orders_supplier ON mod_tr_supplier_orders(supplier_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_order_items_order ON mod_tr_supplier_order_items(supplier_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_order_items_part ON mod_tr_supplier_order_items(part_id);

CREATE TABLE IF NOT EXISTS mod_tr_labor_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    concept TEXT NOT NULL,
    minutes INTEGER NOT NULL DEFAULT 0,
    hourly_rate REAL NOT NULL DEFAULT 0.00,
    is_public INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_tr_estimates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL UNIQUE,
    crm_budget_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    notes TEXT,
    total_parts REAL NOT NULL DEFAULT 0.00,
    total_labor REAL NOT NULL DEFAULT 0.00,
    total_tax REAL NOT NULL DEFAULT 0.00,
    total_amount REAL NOT NULL DEFAULT 0.00,
    approved_at DATETIME,
    approved_by_client_id INTEGER,
    approval_note TEXT,
    approval_ip TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    media_id INTEGER NOT NULL,
    uploaded_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (work_order_id, media_id),
    FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_tr_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    settings_json TEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_tr_vehicles_client ON mod_tr_vehicles(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_work_orders_client ON mod_tr_work_orders(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_work_orders_vehicle ON mod_tr_work_orders(vehicle_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_work_orders_status ON mod_tr_work_orders(status);
CREATE INDEX IF NOT EXISTS idx_mod_tr_events_order ON mod_tr_work_order_events(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_events_public ON mod_tr_work_order_events(is_public);
CREATE INDEX IF NOT EXISTS idx_mod_tr_parts_order ON mod_tr_parts_used(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_labor_order ON mod_tr_labor_entries(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_order_media_order ON mod_tr_work_order_media(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_tr_order_media_media ON mod_tr_work_order_media(media_id);
