-- La instalación histórica declaraba UNIQUE(order_id), cuyo nombre automático
-- es order_id. Crear primero el índice hace que el DROP sea idempotente tanto
-- en instalaciones nuevas como históricas: el runner ignora el nombre duplicado.
ALTER TABLE erp_shipments
    ADD INDEX idx_erp_shipments_order (order_id);

ALTER TABLE erp_shipments
    ADD INDEX order_id (order_id);

ALTER TABLE erp_shipments
    DROP INDEX order_id;

ALTER TABLE erp_shipment_lines
    ADD COLUMN source_location_id INT NULL AFTER order_line_id;

ALTER TABLE erp_shipment_lines
    ADD INDEX idx_erp_shipment_lines_source_location (source_location_id);

ALTER TABLE erp_shipment_lines
    ADD CONSTRAINT fk_erp_shipment_lines_source_location
    FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL;

ALTER TABLE erp_shipments
    ADD INDEX idx_erp_shipments_status (status);

ALTER TABLE erp_warranty_cases
    ADD INDEX idx_erp_warranty_status (status);

ALTER TABLE erp_sales_delivery_notes
    ADD INDEX idx_erp_delivery_note_client (client_id);

ALTER TABLE erp_sales_delivery_notes
    ADD CONSTRAINT fk_erp_delivery_note_shipment
    FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE RESTRICT;

ALTER TABLE erp_sales_delivery_notes
    ADD CONSTRAINT fk_erp_delivery_note_order
    FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE RESTRICT;

ALTER TABLE erp_sales_delivery_notes
    ADD CONSTRAINT fk_erp_delivery_note_warehouse
    FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT;

ALTER TABLE erp_sales_delivery_note_lines
    ADD CONSTRAINT fk_erp_delivery_note_line_header
    FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE;

ALTER TABLE erp_sales_delivery_note_lines
    ADD CONSTRAINT fk_erp_delivery_note_line_shipment
    FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT;
