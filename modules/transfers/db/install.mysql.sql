CREATE TABLE IF NOT EXISTS mod_transfers_locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(190) NOT NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'municipality',
    price_1_4 DECIMAL(10,2) NOT NULL DEFAULT 0,
    price_5_8 DECIMAL(10,2) NOT NULL DEFAULT 0,
    price_9_11 DECIMAL(10,2) NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_transfers_locations_slug (slug),
    KEY idx_mod_transfers_locations_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_transfers_vehicles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    capacity TINYINT UNSIGNED NOT NULL,
    description TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_transfers_vehicles_capacity (capacity),
    KEY idx_mod_transfers_vehicles_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_transfers_reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_token CHAR(32) NOT NULL,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    customer_name VARCHAR(190) NOT NULL,
    customer_email VARCHAR(190) NULL,
    customer_phone VARCHAR(60) NULL,
    origin_location_id INT UNSIGNED NOT NULL,
    destination_location_id INT UNSIGNED NOT NULL,
    origin_text VARCHAR(190) NOT NULL,
    destination_text VARCHAR(190) NOT NULL,
    trip_type VARCHAR(20) NOT NULL DEFAULT 'one-way',
    return_origin_text VARCHAR(190) NULL,
    return_destination_text VARCHAR(190) NULL,
    travel_date DATE NOT NULL,
    travel_time TIME NOT NULL,
    return_date DATE NULL,
    return_time TIME NULL,
    passengers TINYINT UNSIGNED NOT NULL,
    vehicle_id INT UNSIGNED NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'confirmed',
    payment_order_id BIGINT UNSIGNED NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'on_arrival',
    payment_method VARCHAR(40) NULL,
    payment_provider VARCHAR(40) NULL,
    paid_at DATETIME NULL,
    source_channel VARCHAR(30) NOT NULL DEFAULT 'public',
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    return_start_at DATETIME NULL,
    return_end_at DATETIME NULL,
    origin_reference VARCHAR(255) NULL,
    destination_reference VARCHAR(255) NULL,
    return_origin_reference VARCHAR(255) NULL,
    return_destination_reference VARCHAR(255) NULL,
    notes TEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_transfers_public_token (public_token),
    KEY idx_mod_transfers_reservations_range (start_at, end_at),
    KEY idx_mod_transfers_reservations_vehicle (vehicle_id, start_at, end_at),
    KEY idx_mod_transfers_reservations_status (status),
    KEY idx_mod_transfers_reservations_payment (payment_order_id, payment_status),
    KEY idx_mod_transfers_reservations_client (client_id),
    KEY idx_mod_transfers_reservations_prospect (prospect_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_transfers_blocks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    reason VARCHAR(190) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_transfers_blocks_range (start_at, end_at),
    KEY idx_mod_transfers_blocks_vehicle (vehicle_id, start_at, end_at),
    KEY idx_mod_transfers_blocks_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11)
SELECT 'Aeropuerto de Palma de Mallorca (PMI)', 'aeropuerto-pmi', 'airport', 0, 0, 0
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_locations WHERE slug = 'aeropuerto-pmi');
INSERT INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11)
SELECT 'Palma', 'palma', 'municipality', 28, 36, 48
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_locations WHERE slug = 'palma');
INSERT INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11)
SELECT 'Alcúdia', 'alcudia', 'municipality', 78, 98, 125
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_locations WHERE slug = 'alcudia');
INSERT INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11)
SELECT 'Calvià', 'calvia', 'municipality', 48, 62, 80
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_locations WHERE slug = 'calvia');

INSERT INTO mod_transfers_vehicles (name, capacity, description)
SELECT 'Sedán ejecutivo', 4, 'Hasta 4 pasajeros y equipaje de mano.'
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_vehicles WHERE name = 'Sedán ejecutivo');
INSERT INTO mod_transfers_vehicles (name, capacity, description)
SELECT 'Van confort', 8, 'Van privada para grupos pequeños.'
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_vehicles WHERE name = 'Van confort');
INSERT INTO mod_transfers_vehicles (name, capacity, description)
SELECT 'Minibús', 11, 'Minibús para grupos de hasta 11 pasajeros.'
WHERE NOT EXISTS (SELECT 1 FROM mod_transfers_vehicles WHERE name = 'Minibús');

INSERT INTO public_route_aliases (module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at)
SELECT 'transfers', 'landing', 'Landing pública de reservas', 'public/landing.php', 'GET,POST', 'transfers', 1, 1, 1100, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
WHERE EXISTS (SELECT 1 FROM modules WHERE slug = 'transfers')
  AND NOT EXISTS (SELECT 1 FROM public_route_aliases WHERE module_slug = 'transfers' AND endpoint_id = 'landing')
  AND NOT EXISTS (SELECT 1 FROM public_route_aliases WHERE alias_path = 'transfers');
