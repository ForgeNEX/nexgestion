ALTER TABLE erp_purchase_order_lines
    ADD COLUMN IF NOT EXISTS is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER sku;

UPDATE erp_purchase_order_lines AS purchase_line
INNER JOIN erp_products AS product ON product.id = purchase_line.product_id
SET purchase_line.is_stock_managed = product.is_stock_managed;
