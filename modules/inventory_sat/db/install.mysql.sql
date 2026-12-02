CREATE TABLE IF NOT EXISTS mod_sat_inventory (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(100) NULL COMMENT 'Código de barras / Referencia',
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    stock_quantity INT NOT NULL DEFAULT 0,
    min_stock_alert INT NOT NULL DEFAULT 5,
    cost_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    sale_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sat_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_sat_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    device_type VARCHAR(100) NOT NULL COMMENT 'Coche, Moto, Portátil, Móvil...',
    device_brand VARCHAR(100) NULL,
    device_model VARCHAR(100) NULL,
    device_sn VARCHAR(100) NULL COMMENT 'Matrícula o Número de Serie',
    reported_issue TEXT NOT NULL COMMENT 'Problema reportado por el cliente',
    technical_notes TEXT NULL COMMENT 'Notas internas del técnico',
    status ENUM('received', 'budgeting', 'waiting_parts', 'repairing', 'finished', 'delivered', 'cancelled') NOT NULL DEFAULT 'received',
    labor_cost DECIMAL(10, 2) NOT NULL DEFAULT 0.00 COMMENT 'Coste mano de obra',
    estimated_delivery DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_sat_order_client (client_id),
    KEY idx_sat_order_status (status),
    CONSTRAINT fk_sat_order_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_sat_order_parts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    inventory_id INT UNSIGNED NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00 COMMENT 'Precio al momento de asignarlo',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sat_op_order (order_id),
    KEY idx_sat_op_inv (inventory_id),
    CONSTRAINT fk_sat_op_order FOREIGN KEY (order_id) REFERENCES mod_sat_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_sat_op_inv FOREIGN KEY (inventory_id) REFERENCES mod_sat_inventory(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
