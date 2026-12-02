ALTER TABLE erp_purchase_order_lines
    ADD COLUMN is_stock_managed INTEGER NOT NULL DEFAULT 1;

UPDATE erp_purchase_order_lines
SET is_stock_managed = COALESCE(
    (SELECT product.is_stock_managed FROM erp_products AS product WHERE product.id = erp_purchase_order_lines.product_id),
    1
);
