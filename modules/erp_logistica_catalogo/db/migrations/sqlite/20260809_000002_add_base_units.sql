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

INSERT OR IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision, is_active) VALUES
(1, 'unit', 'Unidad', 'ud', 2, 1),
(2, 'piece', 'Pieza', 'pz', 0, 1),
(3, 'kg', 'Kilogramo', 'kg', 3, 1),
(4, 'l', 'Litro', 'l', 3, 1),
(5, 'm', 'Metro', 'm', 3, 1),
(6, 'h', 'Hora', 'h', 2, 1);

ALTER TABLE erp_products
    ADD COLUMN base_unit_id INTEGER NOT NULL DEFAULT 1;

UPDATE erp_products
SET base_unit_id = 1
WHERE base_unit_id IS NULL OR base_unit_id <= 0;

CREATE INDEX IF NOT EXISTS idx_erp_products_base_unit ON erp_products (base_unit_id);
