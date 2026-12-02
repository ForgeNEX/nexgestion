-- Migración Proveedores v1.0.0 → v1.1.0 — SQLite
-- Añade sistema de configuración avanzada

CREATE TABLE IF NOT EXISTS prov_estados (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre       TEXT    NOT NULL,
    slug         TEXT    NOT NULL UNIQUE,
    color_class  TEXT    NOT NULL DEFAULT 'text-secondary bg-neutral',
    show_as_card INTEGER NOT NULL DEFAULT 1,
    orden        INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO prov_estados (nombre, slug, color_class, show_as_card, orden) VALUES
    ('Activo',        'activo',        'text-emerald-700 bg-emerald-500/10', 1, 1),
    ('Inactivo',      'inactivo',      'text-secondary bg-neutral',          1, 2),
    ('En Evaluación', 'en_evaluacion', 'text-amber-700 bg-amber-500/10',     1, 3),
    ('Suspendido',    'suspendido',    'text-red-700 bg-red-500/10',         0, 4);

CREATE TABLE IF NOT EXISTS prov_module_settings (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    clave      TEXT NOT NULL UNIQUE,
    valor      TEXT DEFAULT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO prov_module_settings (clave, valor) VALUES
    ('tabs_visible', '["productos","analisis","pedidos"]');

CREATE TABLE IF NOT EXISTS prov_profile_sections (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    slug       TEXT    NOT NULL UNIQUE,
    nombre     TEXT    NOT NULL,
    icono      TEXT    DEFAULT NULL,
    orden      INTEGER NOT NULL DEFAULT 0,
    visible    INTEGER NOT NULL DEFAULT 1,
    is_system  INTEGER NOT NULL DEFAULT 1,
    created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO prov_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES
    ('datos',      'Datos',       '📋', 1, 1, 1),
    ('contactos',  'Contactos',   '👥', 2, 1, 1),
    ('productos',  'Productos',   '📦', 3, 1, 1),
    ('pedidos',    'Pedidos',     '🛒', 4, 1, 1),
    ('documentos', 'Documentos',  '📄', 5, 1, 1),
    ('evaluacion', 'Evaluación',  '⭐', 6, 1, 1),
    ('notas',      'Notas',       '📝', 7, 1, 1);

CREATE TABLE IF NOT EXISTS prov_section_settings (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion   TEXT    NOT NULL,
    campo     TEXT    NOT NULL,
    visible   INTEGER NOT NULL DEFAULT 1,
    requerido INTEGER NOT NULL DEFAULT 0,
    UNIQUE (seccion, campo)
);

CREATE TABLE IF NOT EXISTS prov_section_cf (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion      TEXT    NOT NULL,
    campo_nombre TEXT    NOT NULL,
    campo_label  TEXT    NOT NULL,
    campo_tipo   TEXT    NOT NULL DEFAULT 'text',
    requerido    INTEGER NOT NULL DEFAULT 0,
    opciones     TEXT    DEFAULT NULL,
    orden        INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_prov_scf_sec ON prov_section_cf (seccion);

CREATE TABLE IF NOT EXISTS prov_section_cfv (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    cf_id        INTEGER NOT NULL REFERENCES prov_section_cf(id)  ON DELETE CASCADE,
    valor        TEXT    DEFAULT NULL,
    updated_at   TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (proveedor_id, cf_id)
);

CREATE INDEX IF NOT EXISTS idx_prov_scfv_prov ON prov_section_cfv (proveedor_id);

-- Valores de campos personalizados para sub-entidades
CREATE TABLE IF NOT EXISTS prov_scf_item_vals (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion   TEXT    NOT NULL,
    entity_id INTEGER NOT NULL,
    cf_id     INTEGER NOT NULL REFERENCES prov_section_cf(id) ON DELETE CASCADE,
    valor     TEXT    DEFAULT NULL,
    UNIQUE (seccion, cf_id, entity_id)
);

CREATE INDEX IF NOT EXISTS idx_prov_scfiv ON prov_scf_item_vals (seccion, entity_id);

-- ── Campo sector en tabla de proveedores ──────────────────────────────────────
-- Ejecutar solo si la columna no existe (SQLite < 3.37 no soporta ADD COLUMN IF NOT EXISTS):
-- ALTER TABLE prov_proveedores ADD COLUMN sector TEXT DEFAULT NULL;

-- ── Historial de precios: columnas extendidas ────────────────────────────────
-- Ejecutar solo si las columnas no existen:
-- ALTER TABLE prov_historial_precios ADD COLUMN precio_anterior REAL DEFAULT NULL;
-- ALTER TABLE prov_historial_precios ADD COLUMN usuario_nombre TEXT DEFAULT NULL;
-- ALTER TABLE prov_historial_precios ADD COLUMN fecha_cambio TEXT DEFAULT NULL;

-- ── Historial de estados de pedidos ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_pedido_historial_estados (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id       INTEGER NOT NULL REFERENCES prov_pedidos(id) ON DELETE CASCADE,
    estado_anterior TEXT    DEFAULT NULL,
    estado_nuevo    TEXT    NOT NULL,
    notas           TEXT    DEFAULT NULL,
    usuario_id      INTEGER DEFAULT NULL,
    created_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_prov_phe_pedido ON prov_pedido_historial_estados (pedido_id);

-- ── Pedidos: campos adicionales ──────────────────────────────────────────────
-- Ejecutar solo si las columnas no existen:
-- ALTER TABLE prov_pedidos ADD COLUMN direccion_entrega  TEXT DEFAULT NULL;
-- ALTER TABLE prov_pedidos ADD COLUMN referencia_interna TEXT DEFAULT NULL;
-- ALTER TABLE prov_pedidos ADD COLUMN notas_proveedor    TEXT DEFAULT NULL;

-- ── Etiquetas de proveedor ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS prov_etiquetas (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre      TEXT    NOT NULL,
    color_class TEXT    NOT NULL DEFAULT 'text-secondary bg-neutral',
    orden       INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS prov_proveedor_etiquetas (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    etiqueta_id  INTEGER NOT NULL REFERENCES prov_etiquetas(id)   ON DELETE CASCADE,
    UNIQUE (proveedor_id, etiqueta_id)
);

-- ════════════════════════════════════════════════════════════════════════════
-- Migración Proveedores v1.2 → v2.0 — SQLite
-- (el instalador ejecuta cada sentencia por separado e ignora únicamente el
--  error "duplicate column name" en los ALTER; cualquier otro error se reporta)
-- ════════════════════════════════════════════════════════════════════════════

-- Pedidos: factura gestionada desde la página de Pedidos + origen del pedido
ALTER TABLE prov_pedidos ADD COLUMN factura_ref    TEXT    DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN factura_id     INTEGER DEFAULT NULL;
ALTER TABLE prov_pedidos ADD COLUMN factura_estado TEXT    NOT NULL DEFAULT 'sin_factura';
ALTER TABLE prov_pedidos ADD COLUMN origen         TEXT    DEFAULT NULL;

-- Filtros guardados con ámbito por vista
ALTER TABLE prov_saved_filters ADD COLUMN vista TEXT NOT NULL DEFAULT 'panel';

-- Campos varios que antes se auto-creaban desde las pantallas
ALTER TABLE prov_proveedores      ADD COLUMN provincia       TEXT DEFAULT NULL;
ALTER TABLE prov_proveedores      ADD COLUMN sector          TEXT DEFAULT NULL;
ALTER TABLE prov_section_cf       ADD COLUMN visible         INTEGER NOT NULL DEFAULT 1;
ALTER TABLE prov_historial_precios ADD COLUMN precio_anterior REAL DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN usuario_nombre  TEXT DEFAULT NULL;
ALTER TABLE prov_historial_precios ADD COLUMN fecha_cambio    TEXT DEFAULT NULL;

-- Etiquetas transversales (proveedores + productos + pedidos)
CREATE TABLE IF NOT EXISTS prov_producto_etiquetas (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    producto_id INTEGER NOT NULL REFERENCES prov_productos(id) ON DELETE CASCADE,
    etiqueta_id INTEGER NOT NULL REFERENCES prov_etiquetas(id) ON DELETE CASCADE,
    UNIQUE (producto_id, etiqueta_id)
);
CREATE TABLE IF NOT EXISTS prov_pedido_etiquetas (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id   INTEGER NOT NULL REFERENCES prov_pedidos(id)   ON DELETE CASCADE,
    etiqueta_id INTEGER NOT NULL REFERENCES prov_etiquetas(id) ON DELETE CASCADE,
    UNIQUE (pedido_id, etiqueta_id)
);

-- Tipos de documento
CREATE TABLE IF NOT EXISTS prov_tipos_documento (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    slug   TEXT NOT NULL UNIQUE,
    orden  INTEGER NOT NULL DEFAULT 0
);
INSERT OR IGNORE INTO prov_tipos_documento (nombre, slug, orden) VALUES
    ('Factura','factura',10),('Contrato','contrato',20),('Certificado','certificado',30),
    ('Catálogo','catalogo',40),('Otro','otro',50);
