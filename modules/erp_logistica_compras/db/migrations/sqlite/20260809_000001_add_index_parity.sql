CREATE INDEX IF NOT EXISTS idx_erp_suppliers_name
    ON erp_suppliers (name);
CREATE INDEX IF NOT EXISTS idx_erp_suppliers_active
    ON erp_suppliers (is_active);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_supplier
    ON erp_purchase_orders (supplier_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_warehouse
    ON erp_purchase_orders (warehouse_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_orders_status
    ON erp_purchase_orders (status);

CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_order
    ON erp_purchase_order_lines (purchase_order_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_product
    ON erp_purchase_order_lines (product_id);
CREATE INDEX IF NOT EXISTS idx_erp_purchase_order_lines_status
    ON erp_purchase_order_lines (line_status);

CREATE INDEX IF NOT EXISTS idx_erp_supplier_invoices_date
    ON erp_supplier_invoices (invoice_date);
