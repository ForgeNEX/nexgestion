CREATE TABLE IF NOT EXISTS module_erp_logistica_almacenes_meta (id INTEGER PRIMARY KEY, note TEXT NULL, created_at TEXT NULL);

CREATE TABLE IF NOT EXISTS erp_warehouses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    city TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_stock_balances (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warehouse_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 0,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(warehouse_id, product_id),
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_stock_movements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warehouse_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    movement_type TEXT NOT NULL DEFAULT 'adjustment',
    quantity_delta NUMERIC NOT NULL,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_stock_transfers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    transfer_code TEXT NOT NULL UNIQUE,
    source_warehouse_id INTEGER NOT NULL,
    target_warehouse_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (source_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (target_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_warehouse_locations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warehouse_id INTEGER NOT NULL,
    code TEXT NOT NULL,
    name TEXT NOT NULL,
    zone_label TEXT NULL,
    notes TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(warehouse_id, code),
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_stock_relocations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warehouse_id INTEGER NOT NULL,
    source_location_id INTEGER NOT NULL,
    target_location_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    FOREIGN KEY (target_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_location_stock_balances (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warehouse_id INTEGER NOT NULL,
    location_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 0,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(location_id, product_id),
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_erp_location_stock_lookup
    ON erp_location_stock_balances (warehouse_id, product_id);
