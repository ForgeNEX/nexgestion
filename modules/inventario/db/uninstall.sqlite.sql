-- Módulo: Inventario — Uninstall SQLite
-- Nota: SQLite no soporta DROP COLUMN en versiones antiguas. Las columnas de prov_pedidos
-- quedan como campos ignorados o se eliminan recreando la tabla desde el framework.

PRAGMA foreign_keys = OFF;
DROP TABLE IF EXISTS inv_ai_sugerencias;
DROP TABLE IF EXISTS inv_alertas;
DROP TABLE IF EXISTS inv_movimientos;
DROP TABLE IF EXISTS inv_stock;
DROP TABLE IF EXISTS inv_ubicaciones;
DROP TABLE IF EXISTS inv_module_settings;
PRAGMA foreign_keys = ON;
