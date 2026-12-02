-- Migración: Inventario v1.0 → v1.2 — MySQL/MariaDB
-- Consolida el esquema canónico cuando se viene del antiguo submódulo de
-- inventario embebido en Proveedores.

ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_ref    VARCHAR(100) DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_id     INT UNSIGNED DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_estado VARCHAR(30) NOT NULL DEFAULT 'sin_factura';
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS origen         VARCHAR(20) DEFAULT NULL;

ALTER TABLE inv_movimientos    ADD COLUMN IF NOT EXISTS stock_resultante DECIMAL(12,2) NOT NULL DEFAULT 0;
ALTER TABLE inv_movimientos    ADD COLUMN IF NOT EXISTS user_id          INT UNSIGNED DEFAULT NULL;
ALTER TABLE inv_movimientos    ADD COLUMN IF NOT EXISTS proveedor_id     INT UNSIGNED DEFAULT NULL;
ALTER TABLE inv_movimientos    ADD COLUMN IF NOT EXISTS sesion_escaneo   VARCHAR(100) DEFAULT NULL;
ALTER TABLE inv_ubicaciones    ADD COLUMN IF NOT EXISTS activo           TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE inv_alertas        ADD COLUMN IF NOT EXISTS stock_en_alerta  DECIMAL(12,2) NOT NULL DEFAULT 0;
ALTER TABLE inv_alertas        ADD COLUMN IF NOT EXISTS notificacion_enviada TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE inv_alertas        ADD COLUMN IF NOT EXISTS pedido_borrador_id INT UNSIGNED DEFAULT NULL;
ALTER TABLE inv_alertas        ADD COLUMN IF NOT EXISTS resuelta          TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE inv_ai_sugerencias ADD COLUMN IF NOT EXISTS user_id           INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE inv_ai_sugerencias ADD COLUMN IF NOT EXISTS parametros_json   TEXT DEFAULT NULL;
ALTER TABLE inv_ai_sugerencias ADD COLUMN IF NOT EXISTS generada_at       DATETIME DEFAULT NULL;
