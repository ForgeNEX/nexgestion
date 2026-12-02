CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_order
    ON erp_purchase_receipts (purchase_order_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_supplier
    ON erp_purchase_receipts (supplier_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipts_warehouse
    ON erp_purchase_receipts (warehouse_id);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipt_lines_receipt
    ON erp_purchase_receipt_lines (receipt_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_receipt_lines_order_line
    ON erp_purchase_receipt_lines (purchase_order_line_id);
