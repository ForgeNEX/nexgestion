-- Informatica TI: campos de inventario tipo GLPI sobre el activo generico.
-- Ordenadores, dispositivos de red, telefonos, monitores, impresoras y
-- bastidores ya comparten mod_it_assets via asset_type: aqui se le anaden
-- los campos que faltaban para operar un inventario real: identificacion
-- de compra/garantia, red y responsable/proveedor.

ALTER TABLE mod_it_assets ADD COLUMN manufacturer TEXT;
ALTER TABLE mod_it_assets ADD COLUMN model TEXT;
ALTER TABLE mod_it_assets ADD COLUMN asset_tag TEXT;
ALTER TABLE mod_it_assets ADD COLUMN ip_address TEXT;
ALTER TABLE mod_it_assets ADD COLUMN mac_address TEXT;
ALTER TABLE mod_it_assets ADD COLUMN purchase_date TEXT;
ALTER TABLE mod_it_assets ADD COLUMN purchase_cost REAL;
ALTER TABLE mod_it_assets ADD COLUMN warranty_expires_at TEXT;
ALTER TABLE mod_it_assets ADD COLUMN assigned_user_id INTEGER;
ALTER TABLE mod_it_assets ADD COLUMN supplier_id INTEGER;

CREATE INDEX IF NOT EXISTS idx_it_assets_assigned_user ON mod_it_assets(assigned_user_id);
CREATE INDEX IF NOT EXISTS idx_it_assets_supplier ON mod_it_assets(supplier_id);
CREATE INDEX IF NOT EXISTS idx_it_assets_warranty ON mod_it_assets(warranty_expires_at);
CREATE INDEX IF NOT EXISTS idx_it_assets_tag ON mod_it_assets(asset_tag);
