CREATE TABLE IF NOT EXISTS mod_store_builder_sections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    section_key VARCHAR(120) NOT NULL,
    content_json LONGTEXT NOT NULL,
    created_by_user_id INT UNSIGNED NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_store_builder_section_key (section_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_store_builder_product_categories (
    product_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (product_id, category_id),
    KEY idx_sb_pc_category (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
