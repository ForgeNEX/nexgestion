ALTER TABLE erp_sales_order_lines
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    MODIFY COLUMN reserved_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    MODIFY COLUMN shipped_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    MODIFY COLUMN returned_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    ADD COLUMN IF NOT EXISTS unit_code VARCHAR(32) NOT NULL DEFAULT 'unit' AFTER sku,
    ADD COLUMN IF NOT EXISTS unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad' AFTER unit_code,
    ADD COLUMN IF NOT EXISTS unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud' AFTER unit_name,
    ADD COLUMN IF NOT EXISTS quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER unit_symbol;

ALTER TABLE erp_sales_order_reservations
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000;

ALTER TABLE erp_sales_return_lines
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    ADD COLUMN IF NOT EXISTS unit_code VARCHAR(32) NOT NULL DEFAULT 'unit' AFTER sku,
    ADD COLUMN IF NOT EXISTS unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad' AFTER unit_code,
    ADD COLUMN IF NOT EXISTS unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud' AFTER unit_name,
    ADD COLUMN IF NOT EXISTS quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER unit_symbol;

UPDATE erp_sales_order_lines AS line_item
INNER JOIN erp_products AS product ON product.id = line_item.product_id
LEFT JOIN erp_units_of_measure AS unit_of_measure ON unit_of_measure.id = product.base_unit_id
SET
    line_item.unit_code = COALESCE(unit_of_measure.code, 'unit'),
    line_item.unit_name = COALESCE(unit_of_measure.name, 'Unidad'),
    line_item.unit_symbol = COALESCE(unit_of_measure.symbol, 'ud'),
    line_item.quantity_precision = COALESCE(unit_of_measure.quantity_precision, 2);

UPDATE erp_sales_return_lines AS return_line
INNER JOIN erp_sales_order_lines AS sales_line ON sales_line.id = return_line.order_line_id
SET
    return_line.unit_code = sales_line.unit_code,
    return_line.unit_name = sales_line.unit_name,
    return_line.unit_symbol = sales_line.unit_symbol,
    return_line.quantity_precision = sales_line.quantity_precision;
