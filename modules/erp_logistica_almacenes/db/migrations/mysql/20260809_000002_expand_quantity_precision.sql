ALTER TABLE erp_stock_balances
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000;

ALTER TABLE erp_stock_movements
    MODIFY COLUMN quantity_delta DECIMAL(18,4) NOT NULL;

ALTER TABLE erp_stock_transfers
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000;

ALTER TABLE erp_stock_relocations
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000;

ALTER TABLE erp_location_stock_balances
    MODIFY COLUMN quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000;
