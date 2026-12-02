CREATE TABLE IF NOT EXISTS mod_transfers_locations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    type TEXT NOT NULL DEFAULT 'municipality',
    price_1_4 NUMERIC NOT NULL DEFAULT 0,
    price_5_8 NUMERIC NOT NULL DEFAULT 0,
    price_9_11 NUMERIC NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_locations_status ON mod_transfers_locations(status);

CREATE TABLE IF NOT EXISTS mod_transfers_vehicles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    capacity INTEGER NOT NULL,
    description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_vehicles_capacity ON mod_transfers_vehicles(capacity);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_vehicles_status ON mod_transfers_vehicles(status);

CREATE TABLE IF NOT EXISTS mod_transfers_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    public_token TEXT NOT NULL UNIQUE,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    customer_name TEXT NOT NULL,
    customer_email TEXT NULL,
    customer_phone TEXT NULL,
    origin_location_id INTEGER NOT NULL,
    destination_location_id INTEGER NOT NULL,
    origin_text TEXT NOT NULL,
    destination_text TEXT NOT NULL,
    trip_type TEXT NOT NULL DEFAULT 'one-way',
    return_origin_text TEXT NULL,
    return_destination_text TEXT NULL,
    travel_date TEXT NOT NULL,
    travel_time TEXT NOT NULL,
    return_date TEXT NULL,
    return_time TEXT NULL,
    passengers INTEGER NOT NULL,
    vehicle_id INTEGER NOT NULL,
    total_price NUMERIC NOT NULL,
    status TEXT NOT NULL DEFAULT 'confirmed',
    payment_order_id INTEGER NULL,
    payment_status TEXT NOT NULL DEFAULT 'on_arrival',
    payment_method TEXT NULL,
    payment_provider TEXT NULL,
    paid_at TEXT NULL,
    source_channel TEXT NOT NULL DEFAULT 'public',
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    return_start_at TEXT NULL,
    return_end_at TEXT NULL,
    origin_reference TEXT NULL,
    destination_reference TEXT NULL,
    return_origin_reference TEXT NULL,
    return_destination_reference TEXT NULL,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_range ON mod_transfers_reservations(start_at, end_at);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_vehicle ON mod_transfers_reservations(vehicle_id, start_at, end_at);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_status ON mod_transfers_reservations(status);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_payment ON mod_transfers_reservations(payment_order_id, payment_status);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_client ON mod_transfers_reservations(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_reservations_prospect ON mod_transfers_reservations(prospect_id);

CREATE TABLE IF NOT EXISTS mod_transfers_blocks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    reason TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_blocks_range ON mod_transfers_blocks(start_at, end_at);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_blocks_vehicle ON mod_transfers_blocks(vehicle_id, start_at, end_at);
CREATE INDEX IF NOT EXISTS idx_mod_transfers_blocks_status ON mod_transfers_blocks(status);

INSERT OR IGNORE INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11) VALUES
('Aeropuerto de Palma de Mallorca (PMI)', 'aeropuerto-pmi', 'airport', 0, 0, 0),
('Palma', 'palma', 'municipality', 28, 36, 48),
('Alcúdia', 'alcudia', 'municipality', 78, 98, 125),
('Calvià', 'calvia', 'municipality', 48, 62, 80);
INSERT OR IGNORE INTO mod_transfers_vehicles (name, capacity, description) VALUES
('Sedán ejecutivo', 4, 'Hasta 4 pasajeros y equipaje de mano.'),
('Van confort', 8, 'Van privada para grupos pequeños.'),
('Minibús', 11, 'Minibús para grupos de hasta 11 pasajeros.');

INSERT INTO public_route_aliases (module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at)
SELECT 'transfers', 'landing', 'Landing pública de reservas', 'public/landing.php', 'GET,POST', 'transfers', 1, 1, 1100, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
WHERE EXISTS (SELECT 1 FROM modules WHERE slug = 'transfers')
  AND NOT EXISTS (SELECT 1 FROM public_route_aliases WHERE module_slug = 'transfers' AND endpoint_id = 'landing')
  AND NOT EXISTS (SELECT 1 FROM public_route_aliases WHERE alias_path = 'transfers');
