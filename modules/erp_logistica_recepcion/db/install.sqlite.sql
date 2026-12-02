CREATE TABLE IF NOT EXISTS erp_purchase_receipts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    receipt_number TEXT NOT NULL UNIQUE,
    purchase_order_id INTEGER NOT NULL,
    supplier_id INTEGER NOT NULL,
    warehouse_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'posted',
    lines_count INTEGER NOT NULL DEFAULT 0,
    total_units NUMERIC NOT NULL DEFAULT 0,
    notes TEXT NULL,
    received_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE RESTRICT,
    FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_order
    ON erp_purchase_receipts (purchase_order_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_supplier
    ON erp_purchase_receipts (supplier_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_warehouse
    ON erp_purchase_receipts (warehouse_id);

CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    receipt_id INTEGER NOT NULL,
    purchase_order_line_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    quantity_received NUMERIC NOT NULL DEFAULT 0,
    unit_cost NUMERIC NOT NULL DEFAULT 0,
    line_total NUMERIC NOT NULL DEFAULT 0,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (receipt_id) REFERENCES erp_purchase_receipts(id) ON DELETE CASCADE,
    FOREIGN KEY (purchase_order_line_id) REFERENCES erp_purchase_order_lines(id) ON DELETE RESTRICT,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipt_lines_receipt
    ON erp_purchase_receipt_lines (receipt_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipt_lines_order_line
    ON erp_purchase_receipt_lines (purchase_order_line_id);
