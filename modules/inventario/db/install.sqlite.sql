-- Módulo: Inventario v1.0.0 — SQLite
-- Idempotente: usa CREATE TABLE IF NOT EXISTS + INSERT OR IGNORE
-- Nota: columnas de prov_pedidos se añaden desde PHP en las vistas (ALTER TABLE no soportado aquí)

-- ── Ubicaciones de almacén ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_ubicaciones (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre      TEXT    NOT NULL,
    descripcion TEXT    DEFAULT NULL,
    activo      INTEGER NOT NULL DEFAULT 1
);

INSERT OR IGNORE INTO inv_ubicaciones (id, nombre, descripcion, activo) VALUES (1, 'Almacén principal', NULL, 1);

-- ── Stock actual por producto ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_stock (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    producto_id           INTEGER NOT NULL UNIQUE REFERENCES prov_productos(id) ON DELETE CASCADE,
    stock_actual          REAL    NOT NULL DEFAULT 0,
    stock_minimo          REAL    NOT NULL DEFAULT 0,
    stock_maximo          REAL    DEFAULT NULL,
    ubicacion_id          INTEGER DEFAULT NULL REFERENCES inv_ubicaciones(id) ON DELETE SET NULL,
    proveedor_habitual_id INTEGER DEFAULT NULL REFERENCES prov_proveedores(id) ON DELETE SET NULL,
    updated_at            TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_inv_stock_ubic ON inv_stock (ubicacion_id);
CREATE INDEX IF NOT EXISTS idx_inv_stock_prov ON inv_stock (proveedor_habitual_id);

-- ── Movimientos de inventario (INMUTABLE: solo INSERT) ────────────────────────
CREATE TABLE IF NOT EXISTS inv_movimientos (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    producto_id      INTEGER NOT NULL REFERENCES prov_productos(id) ON DELETE CASCADE,
    tipo             TEXT    NOT NULL CHECK(tipo IN ('entrada','salida','ajuste')),
    cantidad         REAL    NOT NULL,
    stock_resultante REAL    NOT NULL,
    motivo           TEXT    DEFAULT NULL,
    pedido_id        INTEGER DEFAULT NULL,
    proveedor_id     INTEGER DEFAULT NULL,
    sesion_escaneo   TEXT    DEFAULT NULL,
    notas            TEXT    DEFAULT NULL,
    user_id          INTEGER DEFAULT NULL,
    created_at       TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_inv_mov_prod   ON inv_movimientos (producto_id);
CREATE INDEX IF NOT EXISTS idx_inv_mov_tipo   ON inv_movimientos (tipo);
CREATE INDEX IF NOT EXISTS idx_inv_mov_pedido ON inv_movimientos (pedido_id);
CREATE INDEX IF NOT EXISTS idx_inv_mov_sesion ON inv_movimientos (sesion_escaneo);
CREATE INDEX IF NOT EXISTS idx_inv_mov_fecha  ON inv_movimientos (created_at);

-- ── Alertas de stock ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_alertas (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    producto_id          INTEGER NOT NULL REFERENCES prov_productos(id) ON DELETE CASCADE,
    tipo                 TEXT    NOT NULL CHECK(tipo IN ('bajo_minimo','agotado')),
    stock_en_alerta      REAL    NOT NULL,
    notificacion_enviada INTEGER NOT NULL DEFAULT 0,
    pedido_borrador_id   INTEGER DEFAULT NULL,
    resuelta             INTEGER NOT NULL DEFAULT 0,
    created_at           TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_inv_alerta_prod ON inv_alertas (producto_id);
CREATE INDEX IF NOT EXISTS idx_inv_alerta_tipo ON inv_alertas (tipo);
CREATE INDEX IF NOT EXISTS idx_inv_alerta_res  ON inv_alertas (resuelta);

-- ── Sugerencias de compra generadas por IA ───────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_ai_sugerencias (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id            INTEGER NOT NULL,
    parametros_json    TEXT    DEFAULT NULL,
    resultado_json     TEXT    DEFAULT NULL,
    pedido_generado_id INTEGER DEFAULT NULL,
    estado             TEXT    NOT NULL DEFAULT 'pendiente' CHECK(estado IN ('pendiente','ejecutada','descartada')),
    generada_at        TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_inv_ai_user   ON inv_ai_sugerencias (user_id);
CREATE INDEX IF NOT EXISTS idx_inv_ai_estado ON inv_ai_sugerencias (estado);

-- ── Configuración global del módulo ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_module_settings (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    clave      TEXT NOT NULL UNIQUE,
    valor      TEXT DEFAULT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO inv_module_settings (clave, valor) VALUES
    ('vista_por_defecto',     'tabla'),
    ('registros_por_pagina',  '25'),
    ('email_alertas',         NULL),
    ('notificacion_interna',  '1'),
    ('email_activo',          '0'),
    ('crear_borrador_pedido', '0');
