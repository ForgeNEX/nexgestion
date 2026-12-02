CREATE TABLE IF NOT EXISTS module_erp_logistica_ventas_meta (id INT AUTO_INCREMENT PRIMARY KEY, note VARCHAR(255) NULL, created_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(60) NOT NULL UNIQUE,
    client_id INT NOT NULL,
    warehouse_id INT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    currency_code VARCHAR(10) NOT NULL DEFAULT 'EUR',
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes MEDIUMTEXT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_erp_sales_orders_client (client_id),
    INDEX idx_erp_sales_orders_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_order_lines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(190) NOT NULL,
    sku VARCHAR(120) NOT NULL,
    unit_code VARCHAR(32) NOT NULL DEFAULT 'unit',
    unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
    unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud',
    quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_stock_managed TINYINT(1) NOT NULL DEFAULT 1,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_percent DECIMAL(7,3) NOT NULL DEFAULT 21.000,
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reserved_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    shipped_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    returned_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_sales_line_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_sales_line_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_commercial_links (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    document_type VARCHAR(30) NOT NULL,
    document_id INT NOT NULL,
    source_snapshot_hash CHAR(64) NOT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_erp_sales_commercial_order_type (order_id, document_type),
    UNIQUE KEY uq_erp_sales_commercial_document (document_type, document_id),
    CONSTRAINT fk_erp_sales_commercial_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_order_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    order_line_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    status VARCHAR(40) NOT NULL DEFAULT 'active',
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_erp_sales_reservations_order (order_id),
    INDEX idx_erp_sales_reservations_line (order_line_id),
    INDEX idx_erp_sales_reservations_lookup (warehouse_id, product_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_returns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    return_number VARCHAR(60) NOT NULL UNIQUE,
    order_id INT NOT NULL,
    client_id INT NOT NULL,
    warehouse_id INT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'requested',
    reason_code VARCHAR(80) NOT NULL DEFAULT 'general',
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes MEDIUMTEXT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_erp_sales_returns_order (order_id),
    INDEX idx_erp_sales_returns_client (client_id),
    INDEX idx_erp_sales_returns_status (status),
    CONSTRAINT fk_erp_sales_return_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_return_lines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    return_id INT NOT NULL,
    order_line_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(190) NOT NULL,
    sku VARCHAR(120) NOT NULL,
    unit_code VARCHAR(32) NOT NULL DEFAULT 'unit',
    unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
    unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud',
    quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_sales_return_line_return FOREIGN KEY (return_id) REFERENCES erp_sales_returns(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_sales_return_line_order_line FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT,
    CONSTRAINT fk_erp_sales_return_line_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_customer_loyalty_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL UNIQUE,
    points_balance INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_erp_loyalty_accounts_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_customer_loyalty_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL,
    client_id INT NOT NULL,
    order_id INT NULL,
    return_id INT NULL,
    movement_type VARCHAR(40) NOT NULL DEFAULT 'adjustment',
    points_delta INT NOT NULL DEFAULT 0,
    notes VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_erp_loyalty_movements_client (client_id),
    CONSTRAINT fk_erp_loyalty_movement_account FOREIGN KEY (account_id) REFERENCES erp_customer_loyalty_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
