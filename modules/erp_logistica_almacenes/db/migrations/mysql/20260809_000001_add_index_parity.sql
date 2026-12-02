CREATE INDEX idx_erp_location_stock_lookup
    ON erp_location_stock_balances (warehouse_id, product_id);
