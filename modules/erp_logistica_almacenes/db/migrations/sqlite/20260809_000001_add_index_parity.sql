CREATE INDEX IF NOT EXISTS idx_erp_location_stock_lookup
    ON erp_location_stock_balances (warehouse_id, product_id);
