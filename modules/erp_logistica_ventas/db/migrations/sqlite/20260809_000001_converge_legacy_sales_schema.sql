ALTER TABLE erp_sales_orders ADD COLUMN warehouse_id INTEGER NULL;

ALTER TABLE erp_sales_order_lines ADD COLUMN tax_percent NUMERIC NOT NULL DEFAULT 21;
ALTER TABLE erp_sales_order_lines ADD COLUMN reserved_quantity NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE erp_sales_order_lines ADD COLUMN shipped_quantity NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE erp_sales_order_lines ADD COLUMN returned_quantity NUMERIC NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS erp_sales_order_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    order_line_id INTEGER NOT NULL,
    warehouse_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'active',
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_sales_commercial_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    document_type TEXT NOT NULL,
    document_id INTEGER NOT NULL,
    source_snapshot_hash TEXT NOT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(order_id, document_type),
    UNIQUE(document_type, document_id),
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
);
