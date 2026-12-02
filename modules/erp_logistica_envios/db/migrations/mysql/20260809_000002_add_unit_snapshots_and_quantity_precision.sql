ALTER TABLE erp_shipment_lines
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    ADD COLUMN IF NOT EXISTS unit_code VARCHAR(32) NOT NULL DEFAULT 'unit' AFTER sku,
    ADD COLUMN IF NOT EXISTS unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad' AFTER unit_code,
    ADD COLUMN IF NOT EXISTS unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud' AFTER unit_name,
    ADD COLUMN IF NOT EXISTS quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER unit_symbol;

ALTER TABLE erp_sales_delivery_note_lines
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    ADD COLUMN IF NOT EXISTS unit_code VARCHAR(32) NOT NULL DEFAULT 'unit' AFTER sku,
    ADD COLUMN IF NOT EXISTS unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad' AFTER unit_code,
    ADD COLUMN IF NOT EXISTS unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud' AFTER unit_name,
    ADD COLUMN IF NOT EXISTS quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER unit_symbol;

UPDATE erp_shipment_lines AS shipment_line
INNER JOIN erp_sales_order_lines AS sales_line ON sales_line.id = shipment_line.order_line_id
SET
    shipment_line.unit_code = COALESCE(sales_line.unit_code, 'unit'),
    shipment_line.unit_name = COALESCE(sales_line.unit_name, 'Unidad'),
    shipment_line.unit_symbol = COALESCE(sales_line.unit_symbol, 'ud'),
    shipment_line.quantity_precision = COALESCE(sales_line.quantity_precision, 2);

UPDATE erp_sales_delivery_note_lines AS delivery_line
INNER JOIN erp_shipment_lines AS shipment_line ON shipment_line.id = delivery_line.shipment_line_id
SET
    delivery_line.unit_code = COALESCE(shipment_line.unit_code, 'unit'),
    delivery_line.unit_name = COALESCE(shipment_line.unit_name, 'Unidad'),
    delivery_line.unit_symbol = COALESCE(shipment_line.unit_symbol, 'ud'),
    delivery_line.quantity_precision = COALESCE(shipment_line.quantity_precision, 2);
