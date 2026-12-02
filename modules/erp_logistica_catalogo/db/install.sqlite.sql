CREATE TABLE IF NOT EXISTS module_erp_logistica_catalogo_meta (id INTEGER PRIMARY KEY, note TEXT NULL, created_at TEXT NULL);

CREATE TABLE IF NOT EXISTS erp_product_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_product_brands (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_product_types (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_product_attributes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    input_type TEXT NOT NULL DEFAULT 'text',
    scope TEXT NOT NULL DEFAULT 'product',
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_product_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS erp_units_of_measure (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    symbol TEXT NOT NULL,
    quantity_precision INTEGER NOT NULL DEFAULT 2,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_erp_units_active ON erp_units_of_measure (is_active);

CREATE TABLE IF NOT EXISTS erp_products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sku TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    product_type TEXT NOT NULL DEFAULT 'simple',
    is_stock_managed INTEGER NOT NULL DEFAULT 1,
    base_unit_id INTEGER NOT NULL DEFAULT 1,
    category_id INTEGER NULL,
    brand_id INTEGER NULL,
    price_cost NUMERIC NOT NULL DEFAULT 0,
    price_sale NUMERIC NOT NULL DEFAULT 0,
    tax_rate NUMERIC NOT NULL DEFAULT 21,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES erp_product_categories(id) ON DELETE SET NULL,
    FOREIGN KEY (brand_id) REFERENCES erp_product_brands(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_erp_products_base_unit ON erp_products (base_unit_id);

CREATE TABLE IF NOT EXISTS erp_product_prices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    price_name TEXT NOT NULL,
    amount NUMERIC NOT NULL DEFAULT 0,
    currency_code TEXT NOT NULL DEFAULT 'EUR',
    min_quantity INTEGER NOT NULL DEFAULT 1,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_product_packs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL UNIQUE,
    notes TEXT NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS erp_product_pack_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pack_id INTEGER NOT NULL,
    component_product_id INTEGER NOT NULL,
    quantity NUMERIC NOT NULL DEFAULT 1,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pack_id) REFERENCES erp_product_packs(id) ON DELETE CASCADE,
    FOREIGN KEY (component_product_id) REFERENCES erp_products(id) ON DELETE CASCADE
);

INSERT OR IGNORE INTO erp_product_types (id, name, slug) VALUES
(1, 'Producto simple', 'simple'),
(2, 'Servicio', 'service'),
(3, 'Pack', 'pack');

INSERT OR IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision, is_active) VALUES
(1, 'unit', 'Unidad', 'ud', 2, 1),
(2, 'piece', 'Pieza', 'pz', 0, 1),
(3, 'kg', 'Kilogramo', 'kg', 3, 1),
(4, 'l', 'Litro', 'l', 3, 1),
(5, 'm', 'Metro', 'm', 3, 1),
(6, 'h', 'Hora', 'h', 2, 1);
