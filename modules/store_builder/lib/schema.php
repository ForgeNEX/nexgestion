<?php

if (!function_exists('store_builder_ensure_schema')) {
    function store_builder_ensure_schema(PDO $pdo): void
    {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS mod_store_builder_sections (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    section_key TEXT NOT NULL UNIQUE,
                    content_json TEXT NOT NULL,
                    created_by_user_id INTEGER NULL,
                    updated_by_user_id INTEGER NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $pdo->exec("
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
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_products_status ON mod_store_builder_products(status)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_products_featured ON mod_store_builder_products(is_featured)");
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_sb_products_slug ON mod_store_builder_products(slug)");
            $pdo->exec("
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
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_categories_parent ON mod_store_builder_categories(parent_id)");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS mod_store_builder_product_categories (
                    product_id INTEGER NOT NULL,
                    category_id INTEGER NOT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (product_id, category_id)
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_pc_category ON mod_store_builder_product_categories(category_id)");
            $pdo->exec("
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
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_orders_payment_order ON mod_store_builder_orders(payment_order_id)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_orders_client ON mod_store_builder_orders(client_id)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_orders_status ON mod_store_builder_orders(status)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_orders_staff_status ON mod_store_builder_orders(staff_status)");
            $pdo->exec("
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
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sb_order_items_order ON mod_store_builder_order_items(store_order_id)");
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN slug TEXT NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN is_featured INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN sort_order INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN long_description TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN seo_title TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN seo_description TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN description TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN image_url TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN is_featured INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN seo_title TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN seo_description TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN staff_status TEXT NOT NULL DEFAULT 'new'"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN internal_notes TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN client_id INTEGER NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN customer_phone TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN items_subtotal_cents INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_amount_cents INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_method_code TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_method_label TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_address_json TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN billing_address_json TEXT NULL"); } catch (Throwable $e) {}
            try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN customer_notes TEXT NULL"); } catch (Throwable $e) {}
            $pdo->exec("UPDATE mod_store_builder_products SET slug = LOWER(REPLACE(TRIM(name), ' ', '-')) WHERE COALESCE(slug, '') = ''");
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_sections (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                section_key VARCHAR(120) NOT NULL,
                content_json LONGTEXT NOT NULL,
                created_by_user_id INT UNSIGNED NULL,
                updated_by_user_id INT UNSIGNED NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_mod_store_builder_section_key (section_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_products (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(190) NOT NULL,
                slug VARCHAR(190) NOT NULL,
                sku VARCHAR(80) NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                image_url VARCHAR(700) NULL,
                short_description TEXT NULL,
                long_description LONGTEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                seo_title VARCHAR(190) NULL,
                seo_description VARCHAR(320) NULL,
                created_by_user_id INT UNSIGNED NULL,
                updated_by_user_id INT UNSIGNED NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sb_products_slug (slug),
                KEY idx_sb_products_status (status),
                KEY idx_sb_products_featured (is_featured)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_categories (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                parent_id BIGINT UNSIGNED NULL,
                slug VARCHAR(180) NOT NULL,
                name VARCHAR(190) NOT NULL,
                description TEXT NULL,
                image_url VARCHAR(700) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                seo_title VARCHAR(190) NULL,
                seo_description VARCHAR(320) NULL,
                created_by_user_id INT UNSIGNED NULL,
                updated_by_user_id INT UNSIGNED NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sb_categories_slug (slug),
                KEY idx_sb_categories_parent (parent_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_product_categories (
                product_id BIGINT UNSIGNED NOT NULL,
                category_id BIGINT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (product_id, category_id),
                KEY idx_sb_pc_category (category_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_orders (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_code VARCHAR(40) NOT NULL,
                payment_order_id BIGINT UNSIGNED NULL,
                client_id INT UNSIGNED NULL,
                customer_name VARCHAR(190) NOT NULL,
                customer_email VARCHAR(190) NOT NULL,
                customer_phone VARCHAR(80) NULL,
                currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
                items_subtotal_cents INT NOT NULL DEFAULT 0,
                shipping_amount_cents INT NOT NULL DEFAULT 0,
                amount_total_cents INT NOT NULL DEFAULT 0,
                status VARCHAR(30) NOT NULL DEFAULT 'pending',
                staff_status VARCHAR(30) NOT NULL DEFAULT 'new',
                provider_code VARCHAR(40) NULL,
                payment_method VARCHAR(40) NULL,
                shipping_method_code VARCHAR(60) NULL,
                shipping_method_label VARCHAR(120) NULL,
                shipping_address_json LONGTEXT NULL,
                billing_address_json LONGTEXT NULL,
                customer_notes LONGTEXT NULL,
                internal_notes LONGTEXT NULL,
                metadata_json LONGTEXT NULL,
                paid_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sb_orders_code (order_code),
                KEY idx_sb_orders_payment_order (payment_order_id),
                KEY idx_sb_orders_client (client_id),
                KEY idx_sb_orders_status (status),
                KEY idx_sb_orders_staff_status (staff_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_store_builder_order_items (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                store_order_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NULL,
                product_name VARCHAR(190) NOT NULL,
                product_slug VARCHAR(190) NULL,
                sku VARCHAR(80) NULL,
                quantity INT NOT NULL DEFAULT 1,
                unit_price_cents INT NOT NULL DEFAULT 0,
                line_total_cents INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                KEY idx_sb_order_items_order (store_order_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN slug VARCHAR(190) NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN sort_order INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN long_description LONGTEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN seo_title VARCHAR(190) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_products ADD COLUMN seo_description VARCHAR(320) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN description TEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN image_url VARCHAR(700) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN seo_title VARCHAR(190) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_categories ADD COLUMN seo_description VARCHAR(320) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN staff_status VARCHAR(30) NOT NULL DEFAULT 'new'"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN internal_notes LONGTEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN client_id INT UNSIGNED NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN customer_phone VARCHAR(80) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN items_subtotal_cents INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_amount_cents INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_method_code VARCHAR(60) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_method_label VARCHAR(120) NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN shipping_address_json LONGTEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN billing_address_json LONGTEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE mod_store_builder_orders ADD COLUMN customer_notes LONGTEXT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE UNIQUE INDEX uq_sb_products_slug ON mod_store_builder_products (slug)"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE INDEX idx_sb_orders_client ON mod_store_builder_orders (client_id)"); } catch (Throwable $e) {}
        try { $pdo->exec("UPDATE mod_store_builder_products SET slug = LOWER(REPLACE(TRIM(name), ' ', '-')) WHERE COALESCE(slug, '') = ''"); } catch (Throwable $e) {}
    }
}
