CREATE TABLE IF NOT EXISTS module_erp_logistica_almacenes_meta (id INT AUTO_INCREMENT PRIMARY KEY, note VARCHAR(255) NULL, created_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_warehouses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(190) NOT NULL,
    city VARCHAR(160) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_stock_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    warehouse_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_erp_stock_balance (warehouse_id, product_id),
    CONSTRAINT fk_erp_stock_balance_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_balance_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    warehouse_id INT NOT NULL,
    product_id INT NOT NULL,
    movement_type VARCHAR(40) NOT NULL DEFAULT 'adjustment',
    quantity_delta DECIMAL(18,4) NOT NULL,
    notes VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_stock_move_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_move_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_stock_transfers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transfer_code VARCHAR(120) NOT NULL UNIQUE,
    source_warehouse_id INT NOT NULL,
    target_warehouse_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    notes VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_stock_transfer_source FOREIGN KEY (source_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_transfer_target FOREIGN KEY (target_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_transfer_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_warehouse_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    warehouse_id INT NOT NULL,
    code VARCHAR(80) NOT NULL,
    name VARCHAR(160) NOT NULL,
    zone_label VARCHAR(120) NULL,
    notes VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_erp_warehouse_location_code (warehouse_id, code),
    CONSTRAINT fk_erp_warehouse_location_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_stock_relocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    warehouse_id INT NOT NULL,
    source_location_id INT NOT NULL,
    target_location_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    notes VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_stock_relocation_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_relocation_source FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_relocation_target FOREIGN KEY (target_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_stock_relocation_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_location_stock_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    warehouse_id INT NOT NULL,
    location_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_erp_location_stock_balance (location_id, product_id),
    INDEX idx_erp_location_stock_lookup (warehouse_id, product_id),
    CONSTRAINT fk_erp_location_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_location_stock_location FOREIGN KEY (location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_location_stock_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
