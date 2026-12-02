-- Migración: Inventario v1.0 → v1.2 — SQLite
-- Consolida el esquema canónico cuando se viene del antiguo submódulo de
-- inventario embebido en Proveedores. El instalador ejecuta cada sentencia
-- por separado e ignora únicamente "duplicate column name" en los ALTER.

-- Columnas de factura sobre prov_pedidos (propiedad de Proveedores·Pedidos;
-- se mantienen aquí para instalaciones donde inventario se instala primero)
ALTER TABLE prov_pedidos ADD COLUMN factura_ref    TEXT    DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN factura_id     INTEGER DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN factura_estado TEXT    NOT NULL DEFAULT 'sin_factura';
ALTER TABLE prov_pedidos ADD COLUMN origen         TEXT    DEFAULT NULL;

-- Esquema canónico (migración desde el submódulo legacy de proveedores)
ALTER TABLE inv_movimientos     ADD COLUMN stock_resultante REAL NOT NULL DEFAULT 0;
ALTER TABLE inv_movimientos     ADD COLUMN user_id          INTEGER DEFAULT NULL;
ALTER TABLE inv_movimientos     ADD COLUMN proveedor_id     INTEGER DEFAULT NULL;
ALTER TABLE inv_movimientos     ADD COLUMN sesion_escaneo   TEXT DEFAULT NULL;
ALTER TABLE inv_ubicaciones     ADD COLUMN activo           INTEGER NOT NULL DEFAULT 1;
ALTER TABLE inv_alertas         ADD COLUMN stock_en_alerta  REAL NOT NULL DEFAULT 0;
ALTER TABLE inv_alertas         ADD COLUMN notificacion_enviada INTEGER NOT NULL DEFAULT 0;
ALTER TABLE inv_alertas         ADD COLUMN pedido_borrador_id INTEGER DEFAULT NULL;
ALTER TABLE inv_alertas         ADD COLUMN resuelta          INTEGER NOT NULL DEFAULT 0;
ALTER TABLE inv_ai_sugerencias  ADD COLUMN user_id           INTEGER NOT NULL DEFAULT 0;
ALTER TABLE inv_ai_sugerencias  ADD COLUMN parametros_json   TEXT DEFAULT NULL;
ALTER TABLE inv_ai_sugerencias  ADD COLUMN generada_at       TEXT DEFAULT NULL;

-- Copia de datos legacy → canónico (no falla si las columnas viejas no existen:
-- el instalador omite la sentencia cuando da error "no such column")
UPDATE inv_movimientos    SET stock_resultante = stock_resultado   WHERE (stock_resultante IS NULL OR stock_resultante = 0) AND stock_resultado IS NOT NULL;
UPDATE inv_movimientos    SET user_id          = usuario_id        WHERE user_id IS NULL AND usuario_id IS NOT NULL;
UPDATE inv_ubicaciones    SET activo           = activa            WHERE activa IS NOT NULL;
UPDATE inv_alertas        SET stock_en_alerta  = stock_al_disparar WHERE (stock_en_alerta IS NULL OR stock_en_alerta = 0) AND stock_al_disparar IS NOT NULL;
UPDATE inv_ai_sugerencias SET user_id          = created_by        WHERE (user_id IS NULL OR user_id = 0) AND created_by IS NOT NULL;
