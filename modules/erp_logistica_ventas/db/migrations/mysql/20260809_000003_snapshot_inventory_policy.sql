ALTER TABLE erp_sales_order_lines
    ADD COLUMN IF NOT EXISTS is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER sku;

UPDATE erp_sales_order_lines AS sales_line
INNER JOIN erp_products AS product ON product.id = sales_line.product_id
SET sales_line.is_stock_managed = product.is_stock_managed;
