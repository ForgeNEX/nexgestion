ALTER TABLE erp_sales_orders
    ADD COLUMN IF NOT EXISTS warehouse_id INT NULL AFTER client_id;

ALTER TABLE erp_sales_order_lines
    ADD COLUMN IF NOT EXISTS tax_percent DECIMAL(7,3) NOT NULL DEFAULT 21.000 AFTER unit_price;

ALTER TABLE erp_sales_order_lines
    ADD COLUMN IF NOT EXISTS reserved_quantity DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER line_total;

ALTER TABLE erp_sales_order_lines
    ADD COLUMN IF NOT EXISTS shipped_quantity DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER reserved_quantity;

ALTER TABLE erp_sales_order_lines
    ADD COLUMN IF NOT EXISTS returned_quantity DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER shipped_quantity;

CREATE TABLE IF NOT EXISTS erp_sales_order_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    order_line_id INT NOT NULL,
    warehouse_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status VARCHAR(40) NOT NULL DEFAULT 'active',
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_erp_sales_reservations_order (order_id),
    INDEX idx_erp_sales_reservations_line (order_line_id),
    INDEX idx_erp_sales_reservations_lookup (warehouse_id, product_id, status)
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
