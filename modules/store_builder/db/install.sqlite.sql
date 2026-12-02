CREATE TABLE IF NOT EXISTS mod_store_builder_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    section_key TEXT NOT NULL UNIQUE,
    content_json TEXT NOT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_store_builder_products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    sku TEXT NULL,
    price REAL NOT NULL DEFAULT 0,
    image_url TEXT NULL,
    short_description TEXT NULL,
    long_description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    is_featured INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    seo_title TEXT NULL,
    seo_description TEXT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_sb_products_status ON mod_store_builder_products(status);
CREATE INDEX IF NOT EXISTS idx_sb_products_featured ON mod_store_builder_products(is_featured);
CREATE UNIQUE INDEX IF NOT EXISTS uq_sb_products_slug ON mod_store_builder_products(slug);

CREATE TABLE IF NOT EXISTS mod_store_builder_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id INTEGER NULL,
    slug TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT NULL,
    image_url TEXT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    is_featured INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    seo_title TEXT NULL,
    seo_description TEXT NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_sb_categories_parent ON mod_store_builder_categories(parent_id);

CREATE TABLE IF NOT EXISTS mod_store_builder_product_categories (
    product_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (product_id, category_id)
);
CREATE INDEX IF NOT EXISTS idx_sb_pc_category ON mod_store_builder_product_categories(category_id);

CREATE TABLE IF NOT EXISTS mod_store_builder_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_code TEXT NOT NULL UNIQUE,
    payment_order_id INTEGER NULL,
    client_id INTEGER NULL,
    customer_name TEXT NOT NULL,
    customer_email TEXT NOT NULL,
    customer_phone TEXT NULL,
    currency TEXT NOT NULL DEFAULT 'EUR',
    items_subtotal_cents INTEGER NOT NULL DEFAULT 0,
    shipping_amount_cents INTEGER NOT NULL DEFAULT 0,
    amount_total_cents INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'pending',
    staff_status TEXT NOT NULL DEFAULT 'new',
    provider_code TEXT NULL,
    payment_method TEXT NULL,
    shipping_method_code TEXT NULL,
    shipping_method_label TEXT NULL,
    shipping_address_json TEXT NULL,
    billing_address_json TEXT NULL,
    customer_notes TEXT NULL,
    internal_notes TEXT NULL,
    metadata_json TEXT NULL,
    paid_at TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_sb_orders_payment_order ON mod_store_builder_orders(payment_order_id);
CREATE INDEX IF NOT EXISTS idx_sb_orders_client ON mod_store_builder_orders(client_id);
CREATE INDEX IF NOT EXISTS idx_sb_orders_status ON mod_store_builder_orders(status);
CREATE INDEX IF NOT EXISTS idx_sb_orders_staff_status ON mod_store_builder_orders(staff_status);

CREATE TABLE IF NOT EXISTS mod_store_builder_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    store_order_id INTEGER NOT NULL,
    product_id INTEGER NULL,
    product_name TEXT NOT NULL,
    product_slug TEXT NULL,
    sku TEXT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    unit_price_cents INTEGER NOT NULL DEFAULT 0,
    line_total_cents INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_sb_order_items_order ON mod_store_builder_order_items(store_order_id);
