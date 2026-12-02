CREATE TABLE IF NOT EXISTS recurrent_service_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warning_days INTEGER NOT NULL DEFAULT 30,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS recurrent_service_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    renewal_days INTEGER NOT NULL DEFAULT 365,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS recurrent_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,
    service_name TEXT NOT NULL,
    purchased_at TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    renewal_days INTEGER NOT NULL DEFAULT 365,
    price_amount REAL NULL,
    status TEXT NOT NULL DEFAULT 'activo',
    notes TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES recurrent_service_categories(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS recurrent_service_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    payload_json TEXT NULL,
    changed_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES recurrent_services(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_recurrent_services_client ON recurrent_services(client_id);
CREATE INDEX IF NOT EXISTS idx_recurrent_services_expires ON recurrent_services(expires_at);
CREATE INDEX IF NOT EXISTS idx_recurrent_services_status ON recurrent_services(status);
CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_service ON recurrent_service_history(service_id);
CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_event ON recurrent_service_history(event_type);
CREATE INDEX IF NOT EXISTS idx_recurrent_service_history_created ON recurrent_service_history(created_at);

INSERT INTO recurrent_service_settings (warning_days)
SELECT 30
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_settings);

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Dominio', 365, 1, 10
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'dominio');

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Hosting', 365, 1, 20
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'hosting');

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Web', 365, 1, 30
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'web');
