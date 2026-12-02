PRAGMA defer_foreign_keys = ON;

ALTER TABLE erp_shipment_lines ADD COLUMN source_location_id INTEGER NULL;

ALTER TABLE erp_sales_delivery_note_lines RENAME TO erp_sales_delivery_note_lines_legacy;
ALTER TABLE erp_sales_delivery_notes RENAME TO erp_sales_delivery_notes_legacy;
ALTER TABLE erp_warranty_cases RENAME TO erp_warranty_cases_legacy;
ALTER TABLE erp_shipment_lines RENAME TO erp_shipment_lines_legacy;
ALTER TABLE erp_shipments RENAME TO erp_shipments_legacy;

CREATE TABLE erp_shipments (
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

CREATE TABLE erp_shipment_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    shipment_id INTEGER NOT NULL,
    order_line_id INTEGER NOT NULL,
    source_location_id INTEGER NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE CASCADE,
    FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE CASCADE,
    FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
);

CREATE TABLE erp_warranty_cases (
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

CREATE TABLE erp_sales_delivery_notes (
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

CREATE TABLE erp_sales_delivery_note_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    delivery_note_id INTEGER NOT NULL,
    shipment_line_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE,
    FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT
);

INSERT INTO erp_shipments (id, shipment_number, order_id, warehouse_id, status, carrier, tracking_code, notes, shipped_at, delivered_at, created_by_user_id, created_at, updated_at)
SELECT id, shipment_number, order_id, warehouse_id, status, carrier, tracking_code, notes, shipped_at, delivered_at, created_by_user_id, created_at, updated_at
FROM erp_shipments_legacy;

INSERT INTO erp_shipment_lines (id, shipment_id, order_line_id, source_location_id, product_id, product_name, sku, quantity, created_at)
SELECT id, shipment_id, order_line_id, source_location_id, product_id, product_name, sku, quantity, created_at
FROM erp_shipment_lines_legacy;

INSERT INTO erp_warranty_cases (id, case_number, order_id, shipment_id, client_id, status, issue_type, notes, resolution_notes, created_at, updated_at)
SELECT id, case_number, order_id, shipment_id, client_id, status, issue_type, notes, resolution_notes, created_at, updated_at
FROM erp_warranty_cases_legacy;

INSERT INTO erp_sales_delivery_notes (id, delivery_note_number, shipment_id, order_id, client_id, warehouse_id, notes, issued_at, created_by_user_id, created_at)
SELECT id, delivery_note_number, shipment_id, order_id, client_id, warehouse_id, notes, issued_at, created_by_user_id, created_at
FROM erp_sales_delivery_notes_legacy;

INSERT INTO erp_sales_delivery_note_lines (id, delivery_note_id, shipment_line_id, product_id, product_name, sku, quantity, created_at)
SELECT id, delivery_note_id, shipment_line_id, product_id, product_name, sku, quantity, created_at
FROM erp_sales_delivery_note_lines_legacy;

DROP TABLE erp_sales_delivery_note_lines_legacy;
DROP TABLE erp_sales_delivery_notes_legacy;
DROP TABLE erp_warranty_cases_legacy;
DROP TABLE erp_shipment_lines_legacy;
DROP TABLE erp_shipments_legacy;

CREATE INDEX IF NOT EXISTS idx_erp_shipments_status ON erp_shipments(status);
CREATE INDEX IF NOT EXISTS idx_erp_shipments_order ON erp_shipments(order_id);
CREATE INDEX IF NOT EXISTS idx_erp_shipment_lines_source_location ON erp_shipment_lines(source_location_id);
CREATE INDEX IF NOT EXISTS idx_erp_warranty_status ON erp_warranty_cases(status);
CREATE INDEX IF NOT EXISTS idx_erp_delivery_note_client ON erp_sales_delivery_notes(client_id);
