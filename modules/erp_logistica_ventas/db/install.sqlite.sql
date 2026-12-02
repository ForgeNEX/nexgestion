CREATE TABLE IF NOT EXISTS module_erp_logistica_ventas_meta (id INTEGER PRIMARY KEY, note TEXT NULL, created_at TEXT NULL);

CREATE TABLE IF NOT EXISTS erp_sales_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,
    client_id INTEGER NOT NULL,
    warehouse_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    currency_code TEXT NOT NULL DEFAULT 'EUR',
    subtotal NUMERIC NOT NULL DEFAULT 0,
    total_tax NUMERIC NOT NULL DEFAULT 0,
    total_amount NUMERIC NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_sales_order_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    is_stock_managed INTEGER NOT NULL DEFAULT 1,
    quantity NUMERIC NOT NULL DEFAULT 1,
    unit_price NUMERIC NOT NULL DEFAULT 0,
    tax_percent NUMERIC NOT NULL DEFAULT 21,
    line_total NUMERIC NOT NULL DEFAULT 0,
    reserved_quantity NUMERIC NOT NULL DEFAULT 0,
    shipped_quantity NUMERIC NOT NULL DEFAULT 0,
    returned_quantity NUMERIC NOT NULL DEFAULT 0,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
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

CREATE TABLE IF NOT EXISTS erp_sales_returns (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    return_number TEXT NOT NULL UNIQUE,
    order_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    warehouse_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'requested',
    reason_code TEXT NOT NULL DEFAULT 'general',
    total_amount NUMERIC NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_sales_return_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    return_id INTEGER NOT NULL,
    order_line_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    sku TEXT NOT NULL,
    unit_code TEXT NOT NULL DEFAULT 'unit',
    unit_name TEXT NOT NULL DEFAULT 'Unidad',
    unit_symbol TEXT NOT NULL DEFAULT 'ud',
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    quantity NUMERIC NOT NULL DEFAULT 1,
    unit_price NUMERIC NOT NULL DEFAULT 0,
    line_total NUMERIC NOT NULL DEFAULT 0,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (return_id) REFERENCES erp_sales_returns(id) ON DELETE CASCADE,
    FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS erp_customer_loyalty_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL UNIQUE,
    points_balance INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_customer_loyalty_movements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_id INTEGER NOT NULL,
    client_id INTEGER NOT NULL,
    order_id INTEGER NULL,
    return_id INTEGER NULL,
    movement_type TEXT NOT NULL DEFAULT 'adjustment',
    points_delta INTEGER NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES erp_customer_loyalty_accounts(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_erp_sales_orders_client ON erp_sales_orders(client_id);
CREATE INDEX IF NOT EXISTS idx_erp_sales_orders_status ON erp_sales_orders(status);
CREATE INDEX IF NOT EXISTS idx_erp_sales_reservations_order ON erp_sales_order_reservations(order_id);
CREATE INDEX IF NOT EXISTS idx_erp_sales_reservations_line ON erp_sales_order_reservations(order_line_id);
CREATE INDEX IF NOT EXISTS idx_erp_sales_reservations_lookup ON erp_sales_order_reservations(warehouse_id, product_id, status);
CREATE INDEX IF NOT EXISTS idx_erp_sales_returns_order ON erp_sales_returns(order_id);
CREATE INDEX IF NOT EXISTS idx_erp_sales_returns_client ON erp_sales_returns(client_id);
CREATE INDEX IF NOT EXISTS idx_erp_sales_returns_status ON erp_sales_returns(status);
CREATE INDEX IF NOT EXISTS idx_erp_loyalty_accounts_client ON erp_customer_loyalty_accounts(client_id);
CREATE INDEX IF NOT EXISTS idx_erp_loyalty_movements_client ON erp_customer_loyalty_movements(client_id);
