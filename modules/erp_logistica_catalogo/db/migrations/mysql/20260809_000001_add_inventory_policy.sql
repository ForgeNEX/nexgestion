ALTER TABLE erp_products
    ADD COLUMN IF NOT EXISTS is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER product_type;
