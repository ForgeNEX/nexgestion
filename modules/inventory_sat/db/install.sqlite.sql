CREATE TABLE IF NOT EXISTS mod_sat_inventory (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sku TEXT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT NULL,
    stock_quantity INTEGER NOT NULL DEFAULT 0,
    min_stock_alert INTEGER NOT NULL DEFAULT 5,
    cost_price REAL NOT NULL DEFAULT 0.00,
    sale_price REAL NOT NULL DEFAULT 0.00,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_sat_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    device_type TEXT NOT NULL,
    device_brand TEXT NULL,
    device_model TEXT NULL,
    device_sn TEXT NULL,
    reported_issue TEXT NOT NULL,
    technical_notes TEXT NULL,
    status TEXT NOT NULL DEFAULT 'received',
    labor_cost REAL NOT NULL DEFAULT 0.00,
    estimated_delivery TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_sat_order_client ON mod_sat_orders(client_id);
CREATE INDEX IF NOT EXISTS idx_sat_order_status ON mod_sat_orders(status);

CREATE TABLE IF NOT EXISTS mod_sat_order_parts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    inventory_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    unit_price REAL NOT NULL DEFAULT 0.00,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES mod_sat_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (inventory_id) REFERENCES mod_sat_inventory(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_sat_op_order ON mod_sat_order_parts(order_id);
CREATE INDEX IF NOT EXISTS idx_sat_op_inv ON mod_sat_order_parts(inventory_id);
