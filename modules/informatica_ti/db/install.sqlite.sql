-- Modulo Informatica TI
-- Fase 1: servicios por cliente + accesos rapidos.

CREATE TABLE IF NOT EXISTS mod_it_meta (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meta_key TEXT NOT NULL UNIQUE,
    meta_value TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO mod_it_meta (meta_key, meta_value)
VALUES ('module_version', '0.1.0');

CREATE TABLE IF NOT EXISTS mod_it_client_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    service_name TEXT NOT NULL,
    service_type TEXT NOT NULL,
    billing_mode TEXT NOT NULL DEFAULT 'recurrente',
    billing_cycle TEXT,
    recurrence_interval INTEGER NOT NULL DEFAULT 1,
    recurrence_unit TEXT NOT NULL DEFAULT 'month',
    started_at TEXT,
    last_billed_at TEXT,
    price_amount REAL,
    next_charge_at TEXT,
    status TEXT NOT NULL DEFAULT 'activo',
    notes TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_it_services_client ON mod_it_client_services(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_it_services_next_charge ON mod_it_client_services(next_charge_at);

CREATE TABLE IF NOT EXISTS mod_it_service_billing_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    billed_for_date TEXT NOT NULL,
    billed_amount REAL,
    currency TEXT NOT NULL DEFAULT 'EUR',
    status TEXT NOT NULL DEFAULT 'facturado',
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_billing_history_service ON mod_it_service_billing_history(service_id);
CREATE INDEX IF NOT EXISTS idx_it_billing_history_client ON mod_it_service_billing_history(client_id);
CREATE INDEX IF NOT EXISTS idx_it_billing_history_date ON mod_it_service_billing_history(billed_for_date);

CREATE TABLE IF NOT EXISTS mod_it_license_providers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider_name TEXT NOT NULL,
    website_url TEXT,
    payment_url TEXT,
    cost_notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_license_providers_active ON mod_it_license_providers(is_active);

CREATE TABLE IF NOT EXISTS mod_it_license_catalog (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    provider_id INTEGER NOT NULL,
    software_name TEXT NOT NULL,
    license_type TEXT NOT NULL DEFAULT 'suscripcion',
    billing_model TEXT NOT NULL DEFAULT 'vencimiento',
    term_months INTEGER,
    cost_price REAL,
    sale_price REAL,
    payment_url TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_license_catalog_provider ON mod_it_license_catalog(provider_id);
CREATE INDEX IF NOT EXISTS idx_it_license_catalog_active ON mod_it_license_catalog(is_active);

CREATE TABLE IF NOT EXISTS mod_it_client_licenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    catalog_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    purchase_date TEXT NOT NULL,
    starts_at TEXT,
    expires_at TEXT,
    status TEXT NOT NULL DEFAULT 'activa',
    cost_unit_price REAL,
    sale_unit_price REAL,
    total_sale_amount REAL,
    notes TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_it_client_licenses_client ON mod_it_client_licenses(client_id);
CREATE INDEX IF NOT EXISTS idx_it_client_licenses_catalog ON mod_it_client_licenses(catalog_id);
CREATE INDEX IF NOT EXISTS idx_it_client_licenses_exp ON mod_it_client_licenses(expires_at);

CREATE TABLE IF NOT EXISTS mod_it_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_type TEXT NOT NULL,
    asset_name TEXT NOT NULL,
    brand_model TEXT,
    serial_number TEXT,
    location_text TEXT,
    system_version TEXT,
    status TEXT NOT NULL DEFAULT 'activo',
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_it_assets_client ON mod_it_assets(client_id);
CREATE INDEX IF NOT EXISTS idx_it_assets_status ON mod_it_assets(status);

CREATE TABLE IF NOT EXISTS mod_it_maintenance_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER,
    plan_title TEXT NOT NULL,
    frequency_unit TEXT NOT NULL DEFAULT 'month',
    frequency_interval INTEGER NOT NULL DEFAULT 1,
    next_run_at TEXT,
    owner_user_id INTEGER,
    status TEXT NOT NULL DEFAULT 'activa',
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_it_plans_client ON mod_it_maintenance_plans(client_id);
CREATE INDEX IF NOT EXISTS idx_it_plans_next ON mod_it_maintenance_plans(next_run_at);

CREATE TABLE IF NOT EXISTS mod_it_maintenance_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER,
    plan_id INTEGER,
    executed_at TEXT NOT NULL,
    spent_minutes INTEGER NOT NULL DEFAULT 0,
    result_status TEXT NOT NULL DEFAULT 'completada',
    summary TEXT,
    technician_user_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_it_logs_client ON mod_it_maintenance_logs(client_id);
CREATE INDEX IF NOT EXISTS idx_it_logs_executed ON mod_it_maintenance_logs(executed_at);

CREATE TABLE IF NOT EXISTS mod_it_incidents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    asset_id INTEGER,
    title TEXT NOT NULL,
    priority TEXT NOT NULL DEFAULT 'media',
    status TEXT NOT NULL DEFAULT 'abierta',
    sla_target_at TEXT,
    root_cause TEXT,
    resolution_notes TEXT,
    opened_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_it_incidents_client ON mod_it_incidents(client_id);
CREATE INDEX IF NOT EXISTS idx_it_incidents_status ON mod_it_incidents(status);

CREATE TABLE IF NOT EXISTS mod_it_quick_access (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    access_label TEXT NOT NULL,
    access_type TEXT NOT NULL DEFAULT 'portal',
    target_url TEXT,
    host TEXT,
    port INTEGER,
    username TEXT,
    open_mode TEXT NOT NULL DEFAULT 'external',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    notes TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_it_access_client ON mod_it_quick_access(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_it_access_sort ON mod_it_quick_access(client_id, sort_order);

CREATE TABLE IF NOT EXISTS mod_it_credentials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    credential_label TEXT NOT NULL,
    credential_type TEXT NOT NULL DEFAULT 'otro',
    username TEXT,
    secret_value TEXT,
    access_url TEXT,
    notes TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_it_credentials_client ON mod_it_credentials(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_it_credentials_type ON mod_it_credentials(credential_type);
