ALTER TABLE erp_sales_order_lines ADD COLUMN unit_code TEXT NOT NULL DEFAULT 'unit';
ALTER TABLE erp_sales_order_lines ADD COLUMN unit_name TEXT NOT NULL DEFAULT 'Unidad';
ALTER TABLE erp_sales_order_lines ADD COLUMN unit_symbol TEXT NOT NULL DEFAULT 'ud';
ALTER TABLE erp_sales_order_lines ADD COLUMN quantity_precision INTEGER NOT NULL DEFAULT 2;

ALTER TABLE erp_sales_return_lines ADD COLUMN unit_code TEXT NOT NULL DEFAULT 'unit';
ALTER TABLE erp_sales_return_lines ADD COLUMN unit_name TEXT NOT NULL DEFAULT 'Unidad';
ALTER TABLE erp_sales_return_lines ADD COLUMN unit_symbol TEXT NOT NULL DEFAULT 'ud';
ALTER TABLE erp_sales_return_lines ADD COLUMN quantity_precision INTEGER NOT NULL DEFAULT 2;

UPDATE erp_sales_order_lines
SET
    unit_code = COALESCE((
        SELECT unit_of_measure.code
        FROM erp_products AS product
        INNER JOIN erp_units_of_measure AS unit_of_measure ON unit_of_measure.id = product.base_unit_id
        WHERE product.id = erp_sales_order_lines.product_id
    ), 'unit'),
    unit_name = COALESCE((
        SELECT unit_of_measure.name
        FROM erp_products AS product
        INNER JOIN erp_units_of_measure AS unit_of_measure ON unit_of_measure.id = product.base_unit_id
        WHERE product.id = erp_sales_order_lines.product_id
    ), 'Unidad'),
    unit_symbol = COALESCE((
        SELECT unit_of_measure.symbol
        FROM erp_products AS product
        INNER JOIN erp_units_of_measure AS unit_of_measure ON unit_of_measure.id = product.base_unit_id
        WHERE product.id = erp_sales_order_lines.product_id
    ), 'ud'),
    quantity_precision = COALESCE((
        SELECT unit_of_measure.quantity_precision
        FROM erp_products AS product
        INNER JOIN erp_units_of_measure AS unit_of_measure ON unit_of_measure.id = product.base_unit_id
        WHERE product.id = erp_sales_order_lines.product_id
    ), 2);

UPDATE erp_sales_return_lines
SET
    unit_code = COALESCE((SELECT unit_code FROM erp_sales_order_lines WHERE id = erp_sales_return_lines.order_line_id), 'unit'),
    unit_name = COALESCE((SELECT unit_name FROM erp_sales_order_lines WHERE id = erp_sales_return_lines.order_line_id), 'Unidad'),
    unit_symbol = COALESCE((SELECT unit_symbol FROM erp_sales_order_lines WHERE id = erp_sales_return_lines.order_line_id), 'ud'),
    quantity_precision = COALESCE((SELECT quantity_precision FROM erp_sales_order_lines WHERE id = erp_sales_return_lines.order_line_id), 2);
