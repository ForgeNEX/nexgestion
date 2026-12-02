-- Módulo: Inventario — Uninstall MySQL
-- Elimina SOLO tablas inv_* y los 3 campos añadidos a prov_pedidos

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS inv_ai_sugerencias;
DROP TABLE IF EXISTS inv_alertas;
DROP TABLE IF EXISTS inv_movimientos;
DROP TABLE IF EXISTS inv_stock;
DROP TABLE IF EXISTS inv_ubicaciones;
DROP TABLE IF EXISTS inv_module_settings;
SET FOREIGN_KEY_CHECKS = 1;

ALTER TABLE prov_pedidos DROP COLUMN IF EXISTS factura_ref;
ALTER TABLE prov_pedidos DROP COLUMN IF EXISTS factura_id;
ALTER TABLE prov_pedidos DROP COLUMN IF EXISTS factura_estado;
