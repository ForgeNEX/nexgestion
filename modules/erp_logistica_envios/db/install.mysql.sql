CREATE TABLE IF NOT EXISTS module_erp_logistica_envios_meta (id INT AUTO_INCREMENT PRIMARY KEY, note VARCHAR(255) NULL, created_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_shipments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shipment_number VARCHAR(60) NOT NULL UNIQUE,
    order_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'prepared',
    carrier VARCHAR(120) NULL,
    tracking_code VARCHAR(120) NULL,
    notes VARCHAR(255) NULL,
    shipped_at DATETIME NULL,
    delivered_at DATETIME NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_erp_shipments_order (order_id),
    CONSTRAINT fk_erp_shipments_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_shipments_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
    INDEX idx_erp_shipments_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_shipment_lines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shipment_id INT NOT NULL,
    order_line_id INT NOT NULL,
    source_location_id INT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(190) NOT NULL,
    sku VARCHAR(120) NOT NULL,
    unit_code VARCHAR(32) NOT NULL DEFAULT 'unit',
    unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
    unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud',
    quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_shipment_lines_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_shipment_lines_order_line FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_shipment_lines_source_location FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL,
    CONSTRAINT fk_erp_shipment_lines_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT,
    INDEX idx_erp_shipment_lines_source_location (source_location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_warranty_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    case_number VARCHAR(60) NOT NULL UNIQUE,
    order_id INT NOT NULL,
    shipment_id INT NULL,
    client_id INT NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'open',
    issue_type VARCHAR(60) NOT NULL DEFAULT 'general',
    notes MEDIUMTEXT NULL,
    resolution_notes MEDIUMTEXT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_warranty_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_warranty_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE SET NULL,
    INDEX idx_erp_warranty_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_delivery_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_note_number VARCHAR(60) NOT NULL UNIQUE,
    shipment_id INT NOT NULL UNIQUE,
    order_id INT NOT NULL,
    client_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    notes MEDIUMTEXT NULL,
    issued_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_delivery_note_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_erp_delivery_note_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_erp_delivery_note_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
    INDEX idx_erp_delivery_note_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_sales_delivery_note_lines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_note_id INT NOT NULL,
    shipment_line_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(190) NOT NULL,
    sku VARCHAR(120) NOT NULL,
    unit_code VARCHAR(32) NOT NULL DEFAULT 'unit',
    unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
    unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud',
    quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_erp_delivery_note_line_header FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE,
    CONSTRAINT fk_erp_delivery_note_line_shipment FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
