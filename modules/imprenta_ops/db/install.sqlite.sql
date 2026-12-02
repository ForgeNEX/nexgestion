CREATE TABLE IF NOT EXISTS mod_print_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    proposal_id INTEGER NULL,
    title TEXT NOT NULL,
    job_type TEXT NOT NULL DEFAULT 'general',
    status TEXT NOT NULL DEFAULT 'draft',
    quantity INTEGER NOT NULL DEFAULT 0,
    technical_notes TEXT NULL,
    cost_snapshot_json TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_print_jobs_status ON mod_print_jobs(status);
CREATE INDEX IF NOT EXISTS idx_mod_print_jobs_client ON mod_print_jobs(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_print_jobs_prospect ON mod_print_jobs(prospect_id);
CREATE INDEX IF NOT EXISTS idx_mod_print_jobs_proposal ON mod_print_jobs(proposal_id);

CREATE TABLE IF NOT EXISTS mod_print_job_components (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    job_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    component_type TEXT NOT NULL DEFAULT 'print_piece',
    width_mm REAL NULL,
    height_mm REAL NULL,
    pages INTEGER NOT NULL DEFAULT 1,
    colors_spec TEXT NULL,
    material_id INTEGER NULL,
    machine_id INTEGER NULL,
    quantity INTEGER NOT NULL DEFAULT 0,
    setup_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (job_id) REFERENCES mod_print_jobs(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_print_job_components_job ON mod_print_job_components(job_id);

CREATE TABLE IF NOT EXISTS mod_print_work_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    job_id INTEGER NOT NULL,
    order_number TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    planned_start_at TEXT NULL,
    planned_end_at TEXT NULL,
    actual_start_at TEXT NULL,
    actual_end_at TEXT NULL,
    production_notes TEXT NULL,
    actuals_json TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (job_id) REFERENCES mod_print_jobs(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_print_work_orders_number ON mod_print_work_orders(order_number);
CREATE INDEX IF NOT EXISTS idx_mod_print_work_orders_job ON mod_print_work_orders(job_id);
CREATE INDEX IF NOT EXISTS idx_mod_print_work_orders_status ON mod_print_work_orders(status);

CREATE TABLE IF NOT EXISTS mod_print_machines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    machine_type TEXT NOT NULL DEFAULT 'digital_sheet',
    status TEXT NOT NULL DEFAULT 'active',
    max_width_mm REAL NULL,
    max_height_mm REAL NULL,
    cost_hour REAL NOT NULL DEFAULT 0,
    setup_cost REAL NOT NULL DEFAULT 0,
    speed_units_hour REAL NOT NULL DEFAULT 0,
    maintenance_counter_threshold INTEGER NOT NULL DEFAULT 0,
    total_counter INTEGER NOT NULL DEFAULT 0,
    meta_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_print_machines_status ON mod_print_machines(status);

CREATE TABLE IF NOT EXISTS mod_print_materials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    material_type TEXT NOT NULL DEFAULT 'paper',
    sku TEXT NULL,
    unit_code TEXT NOT NULL DEFAULT 'sheet',
    stock_qty REAL NOT NULL DEFAULT 0,
    min_stock_qty REAL NOT NULL DEFAULT 0,
    cost_unit REAL NOT NULL DEFAULT 0,
    width_mm REAL NULL,
    height_mm REAL NULL,
    gsm REAL NULL,
    meta_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_print_materials_type ON mod_print_materials(material_type);
CREATE INDEX IF NOT EXISTS idx_mod_print_materials_stock ON mod_print_materials(stock_qty, min_stock_qty);

CREATE TABLE IF NOT EXISTS mod_print_operations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    phase TEXT NOT NULL DEFAULT 'postpress',
    pricing_mode TEXT NOT NULL DEFAULT 'manual',
    unit_code TEXT NOT NULL DEFAULT 'unit',
    cost_unit REAL NOT NULL DEFAULT 0,
    setup_cost REAL NOT NULL DEFAULT 0,
    min_cost REAL NOT NULL DEFAULT 0,
    meta_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_print_inks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    color_hex TEXT NULL,
    stock_qty REAL NOT NULL DEFAULT 0,
    min_stock_qty REAL NOT NULL DEFAULT 0,
    cost_unit REAL NOT NULL DEFAULT 0,
    unit_code TEXT NOT NULL DEFAULT 'ml',
    meta_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_print_inks_stock ON mod_print_inks(stock_qty, min_stock_qty);

CREATE TABLE IF NOT EXISTS mod_print_machine_inks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    machine_id INTEGER NOT NULL,
    ink_id INTEGER NOT NULL,
    consumption_rate REAL NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (machine_id) REFERENCES mod_print_machines(id) ON DELETE CASCADE,
    FOREIGN KEY (ink_id) REFERENCES mod_print_inks(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_print_machine_inks_machine ON mod_print_machine_inks(machine_id);
CREATE INDEX IF NOT EXISTS idx_mod_print_machine_inks_ink ON mod_print_machine_inks(ink_id);

CREATE TABLE IF NOT EXISTS mod_print_consumables (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    consumable_type TEXT NOT NULL DEFAULT 'head',
    cost REAL NOT NULL DEFAULT 0,
    meta_json TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_print_machine_consumables (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    machine_id INTEGER NOT NULL,
    consumable_id INTEGER NOT NULL,
    expected_lifespan INTEGER NOT NULL DEFAULT 0,
    current_usage INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (machine_id) REFERENCES mod_print_machines(id) ON DELETE CASCADE,
    FOREIGN KEY (consumable_id) REFERENCES mod_print_consumables(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_print_machine_consumables_machine ON mod_print_machine_consumables(machine_id);
CREATE INDEX IF NOT EXISTS idx_mod_print_machine_consumables_consumable ON mod_print_machine_consumables(consumable_id);
