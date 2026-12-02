CREATE TABLE IF NOT EXISTS erp_suppliers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    contact_name TEXT NULL,
    tax_id TEXT NULL,
    email TEXT NULL,
    phone TEXT NULL,
    city TEXT NULL,
    lead_time_days INTEGER NOT NULL DEFAULT 0,
    notes TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_erp_suppliers_name
    ON erp_suppliers (name);
CREATE INDEX IF NOT EXISTS idx_erp_suppliers_active
    ON erp_suppliers (is_active);

CREATE TABLE IF NOT EXISTS erp_purchase_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,
    supplier_id INTEGER NOT NULL,
    warehouse_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    currency_code TEXT NOT NULL DEFAULT 'EUR',
    subtotal NUMERIC NOT NULL DEFAULT 0,
    total_tax NUMERIC NOT NULL DEFAULT 0,
    total_amount NUMERIC NOT NULL DEFAULT 0,
    expected_at TEXT NULL,
    ordered_at TEXT NULL,
    received_at TEXT NULL,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_supplier
    ON erp_purchase_orders (supplier_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_warehouse
    ON erp_purchase_orders (warehouse_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_status
    ON erp_purchase_orders (status);

CREATE TABLE IF NOT EXISTS erp_purchase_order_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    purchase_order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    is_stock_managed INTEGER NOT NULL DEFAULT 1,
    quantity_ordered NUMERIC NOT NULL DEFAULT 1,
    quantity_received NUMERIC NOT NULL DEFAULT 0,
    unit_cost NUMERIC NOT NULL DEFAULT 0,
    line_total NUMERIC NOT NULL DEFAULT 0,
    line_status TEXT NOT NULL DEFAULT 'pending',
    expected_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_order
    ON erp_purchase_order_lines (purchase_order_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_product
    ON erp_purchase_order_lines (product_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_status
    ON erp_purchase_order_lines (line_status);

CREATE TABLE IF NOT EXISTS erp_supplier_invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_id INTEGER NOT NULL,
    purchase_order_id INTEGER NULL,
    invoice_number TEXT NOT NULL,
    invoice_date TEXT NOT NULL,
    amount NUMERIC NOT NULL,
    currency_code TEXT NOT NULL DEFAULT 'EUR',
    category TEXT NOT NULL DEFAULT 'Compras',
    media_id INTEGER NOT NULL,
    core_expense_id INTEGER NOT NULL UNIQUE,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(supplier_id, invoice_number),
    FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE SET NULL,
    FOREIGN KEY (core_expense_id) REFERENCES core_expenses(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_erp_supplier_invoices_date
    ON erp_supplier_invoices (invoice_date);
