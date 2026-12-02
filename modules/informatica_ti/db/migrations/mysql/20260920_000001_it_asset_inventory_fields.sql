-- Informatica TI: campos de inventario tipo GLPI sobre el activo generico.
-- Ordenadores, dispositivos de red, telefonos, monitores, impresoras y
-- bastidores ya comparten mod_it_assets via asset_type; aqui se le anaden
-- los campos que faltaban para operar un inventario real: identificacion
-- de compra/garantia, red y responsable/proveedor.

ALTER TABLE mod_it_assets
    ADD COLUMN manufacturer VARCHAR(120) NULL AFTER brand_model,
    ADD COLUMN model VARCHAR(120) NULL AFTER manufacturer,
    ADD COLUMN asset_tag VARCHAR(80) NULL AFTER model,
    ADD COLUMN ip_address VARCHAR(80) NULL AFTER serial_number,
    ADD COLUMN mac_address VARCHAR(80) NULL AFTER ip_address,
    ADD COLUMN purchase_date DATE NULL AFTER location_text,
    ADD COLUMN purchase_cost DECIMAL(10,2) NULL AFTER purchase_date,
    ADD COLUMN warranty_expires_at DATE NULL AFTER purchase_cost,
    ADD COLUMN assigned_user_id INT UNSIGNED NULL AFTER warranty_expires_at,
    ADD COLUMN supplier_id INT UNSIGNED NULL AFTER assigned_user_id,
    ADD KEY idx_it_assets_assigned_user (assigned_user_id),
    ADD KEY idx_it_assets_supplier (supplier_id),
    ADD KEY idx_it_assets_warranty (warranty_expires_at),
    ADD KEY idx_it_assets_tag (asset_tag);
