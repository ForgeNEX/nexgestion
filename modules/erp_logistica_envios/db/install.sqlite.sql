CREATE TABLE IF NOT EXISTS module_erp_logistica_envios_meta (id INTEGER PRIMARY KEY, note TEXT NULL, created_at TEXT NULL);

CREATE TABLE IF NOT EXISTS erp_shipments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    shipment_number TEXT NOT NULL UNIQUE,
    order_id INTEGER NOT NULL,
    warehouse_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'prepared',
    carrier TEXT NULL,
    tracking_code TEXT NULL,
    notes TEXT NULL,
    shipped_at TEXT NULL,
    delivered_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS erp_shipment_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    shipment_id INTEGER NOT NULL,
    order_line_id INTEGER NOT NULL,
    source_location_id INTEGER NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    quantity NUMERIC NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE CASCADE,
    FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE CASCADE,
    FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS erp_warranty_cases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    case_number TEXT NOT NULL UNIQUE,
    order_id INTEGER NOT NULL,
    shipment_id INTEGER NULL,
    client_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'open',
    issue_type TEXT NOT NULL DEFAULT 'general',
    notes TEXT NULL,
    resolution_notes TEXT NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS erp_sales_delivery_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    delivery_note_number TEXT NOT NULL UNIQUE,
    shipment_id INTEGER NOT NULL UNIQUE,
    order_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    warehouse_id INTEGER NOT NULL,
    notes TEXT NULL,
    issued_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE RESTRICT,
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE RESTRICT,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS erp_sales_delivery_note_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    delivery_note_id INTEGER NOT NULL,
    shipment_line_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    quantity NUMERIC NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE,
    FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_shipments_status ON erp_shipments(status);
CREATE INDEX IF NOT EXISTS idx_erp_shipments_order ON erp_shipments(order_id);
CREATE INDEX IF NOT EXISTS idx_erp_shipment_lines_source_location ON erp_shipment_lines(source_location_id);
CREATE INDEX IF NOT EXISTS idx_erp_warranty_status ON erp_warranty_cases(status);
CREATE INDEX IF NOT EXISTS idx_erp_delivery_note_client ON erp_sales_delivery_notes(client_id);
