CREATE TABLE IF NOT EXISTS erp_units_of_measure (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    symbol VARCHAR(16) NOT NULL,
    quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_erp_units_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision, is_active) VALUES
(1, 'unit', 'Unidad', 'ud', 2, 1),
(2, 'piece', 'Pieza', 'pz', 0, 1),
(3, 'kg', 'Kilogramo', 'kg', 3, 1),
(4, 'l', 'Litro', 'l', 3, 1),
(5, 'm', 'Metro', 'm', 3, 1),
(6, 'h', 'Hora', 'h', 2, 1);

ALTER TABLE erp_products
    ADD COLUMN IF NOT EXISTS base_unit_id INT NOT NULL DEFAULT 1 AFTER is_stock_managed;

UPDATE erp_products
SET base_unit_id = 1
WHERE base_unit_id IS NULL OR base_unit_id <= 0;

ALTER TABLE erp_products
    ADD INDEX idx_erp_products_base_unit (base_unit_id);
