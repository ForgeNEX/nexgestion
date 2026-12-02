ALTER TABLE erp_shipment_lines ADD COLUMN unit_code TEXT NOT NULL DEFAULT 'unit';
ALTER TABLE erp_shipment_lines ADD COLUMN unit_name TEXT NOT NULL DEFAULT 'Unidad';
ALTER TABLE erp_shipment_lines ADD COLUMN unit_symbol TEXT NOT NULL DEFAULT 'ud';
ALTER TABLE erp_shipment_lines ADD COLUMN quantity_precision INTEGER NOT NULL DEFAULT 2;

ALTER TABLE erp_sales_delivery_note_lines ADD COLUMN unit_code TEXT NOT NULL DEFAULT 'unit';
ALTER TABLE erp_sales_delivery_note_lines ADD COLUMN unit_name TEXT NOT NULL DEFAULT 'Unidad';
ALTER TABLE erp_sales_delivery_note_lines ADD COLUMN unit_symbol TEXT NOT NULL DEFAULT 'ud';
ALTER TABLE erp_sales_delivery_note_lines ADD COLUMN quantity_precision INTEGER NOT NULL DEFAULT 2;

UPDATE erp_shipment_lines
SET
    unit_code = COALESCE((SELECT unit_code FROM erp_sales_order_lines WHERE id = erp_shipment_lines.order_line_id), 'unit'),
    unit_name = COALESCE((SELECT unit_name FROM erp_sales_order_lines WHERE id = erp_shipment_lines.order_line_id), 'Unidad'),
    unit_symbol = COALESCE((SELECT unit_symbol FROM erp_sales_order_lines WHERE id = erp_shipment_lines.order_line_id), 'ud'),
    quantity_precision = COALESCE((SELECT quantity_precision FROM erp_sales_order_lines WHERE id = erp_shipment_lines.order_line_id), 2);

UPDATE erp_sales_delivery_note_lines
SET
    unit_code = COALESCE((SELECT unit_code FROM erp_shipment_lines WHERE id = erp_sales_delivery_note_lines.shipment_line_id), 'unit'),
    unit_name = COALESCE((SELECT unit_name FROM erp_shipment_lines WHERE id = erp_sales_delivery_note_lines.shipment_line_id), 'Unidad'),
    unit_symbol = COALESCE((SELECT unit_symbol FROM erp_shipment_lines WHERE id = erp_sales_delivery_note_lines.shipment_line_id), 'ud'),
    quantity_precision = COALESCE((SELECT quantity_precision FROM erp_shipment_lines WHERE id = erp_sales_delivery_note_lines.shipment_line_id), 2);
