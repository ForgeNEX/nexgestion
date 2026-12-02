ALTER TABLE erp_purchase_receipts
    MODIFY COLUMN total_units DECIMAL(18,4) NOT NULL DEFAULT 0.0000;

ALTER TABLE erp_purchase_receipt_lines
    MODIFY COLUMN quantity_received DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    ADD COLUMN IF NOT EXISTS unit_code VARCHAR(32) NOT NULL DEFAULT 'unit' AFTER sku,
    ADD COLUMN IF NOT EXISTS unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad' AFTER unit_code,
    ADD COLUMN IF NOT EXISTS unit_symbol VARCHAR(32) NOT NULL DEFAULT 'ud' AFTER unit_name,
    ADD COLUMN IF NOT EXISTS quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER unit_symbol;

UPDATE erp_purchase_receipt_lines AS receipt_line
INNER JOIN erp_purchase_order_lines AS purchase_line ON purchase_line.id = receipt_line.purchase_order_line_id
SET
    receipt_line.unit_code = COALESCE(purchase_line.unit_code, 'unit'),
    receipt_line.unit_name = COALESCE(purchase_line.unit_name, 'Unidad'),
    receipt_line.unit_symbol = COALESCE(purchase_line.unit_symbol, 'ud'),
    receipt_line.quantity_precision = COALESCE(purchase_line.quantity_precision, 2);
