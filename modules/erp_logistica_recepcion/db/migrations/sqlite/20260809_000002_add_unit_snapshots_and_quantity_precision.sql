ALTER TABLE erp_purchase_receipt_lines ADD COLUMN unit_code TEXT NOT NULL DEFAULT 'unit';
ALTER TABLE erp_purchase_receipt_lines ADD COLUMN unit_name TEXT NOT NULL DEFAULT 'Unidad';
ALTER TABLE erp_purchase_receipt_lines ADD COLUMN unit_symbol TEXT NOT NULL DEFAULT 'ud';
ALTER TABLE erp_purchase_receipt_lines ADD COLUMN quantity_precision INTEGER NOT NULL DEFAULT 2;

UPDATE erp_purchase_receipt_lines
SET
    unit_code = COALESCE((SELECT unit_code FROM erp_purchase_order_lines WHERE id = erp_purchase_receipt_lines.purchase_order_line_id), 'unit'),
    unit_name = COALESCE((SELECT unit_name FROM erp_purchase_order_lines WHERE id = erp_purchase_receipt_lines.purchase_order_line_id), 'Unidad'),
    unit_symbol = COALESCE((SELECT unit_symbol FROM erp_purchase_order_lines WHERE id = erp_purchase_receipt_lines.purchase_order_line_id), 'ud'),
    quantity_precision = COALESCE((SELECT quantity_precision FROM erp_purchase_order_lines WHERE id = erp_purchase_receipt_lines.purchase_order_line_id), 2);
