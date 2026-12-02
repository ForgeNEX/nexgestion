-- Módulo: Proveedores v2.0.0 — SQLite
-- Idempotente: usa CREATE TABLE IF NOT EXISTS
-- TODO el esquema vive aquí y en migrate.sqlite.sql: las vistas y acciones
-- nunca crean ni reparan estructuras en tiempo de ejecución.

CREATE TABLE IF NOT EXISTS prov_proveedores (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre              TEXT NOT NULL,
    nif_cif             TEXT DEFAULT NULL,
    telefono            TEXT DEFAULT NULL,
    email               TEXT DEFAULT NULL,
    persona_contacto    TEXT DEFAULT NULL,
    pais                TEXT DEFAULT NULL,
    ciudad              TEXT DEFAULT NULL,
    provincia           TEXT DEFAULT NULL,
    direccion           TEXT DEFAULT NULL,
    web                 TEXT DEFAULT NULL,
    forma_pago          TEXT DEFAULT NULL,
    plazo_entrega_dias  INTEGER DEFAULT NULL,
    sector              TEXT DEFAULT NULL,
    estado              TEXT NOT NULL DEFAULT 'activo',
    calificacion        INTEGER NOT NULL DEFAULT 3,
    fecha_alta          TEXT NOT NULL,
    notas_internas      TEXT DEFAULT NULL,
    created_by          INTEGER DEFAULT NULL,
    updated_at          TEXT NOT NULL DEFAULT (datetime('now')),
    created_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_prov_nombre ON prov_proveedores(nombre);
CREATE INDEX IF NOT EXISTS idx_prov_estado ON prov_proveedores(estado);

CREATE TABLE IF NOT EXISTS prov_contactos (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    nombre       TEXT NOT NULL,
    cargo        TEXT DEFAULT NULL,
    telefono     TEXT DEFAULT NULL,
    email        TEXT DEFAULT NULL,
    notas        TEXT DEFAULT NULL,
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_productos (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo        TEXT DEFAULT NULL,
    nombre        TEXT NOT NULL,
    descripcion   TEXT DEFAULT NULL,
    categoria     TEXT DEFAULT NULL,
    unidad_medida TEXT DEFAULT NULL,
    activo        INTEGER NOT NULL DEFAULT 1,
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_proveedor_producto (
    id                         INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id               INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    producto_id                INTEGER NOT NULL REFERENCES prov_productos(id)   ON DELETE CASCADE,
    precio_compra              REAL    DEFAULT NULL,
    moneda                     TEXT    NOT NULL DEFAULT 'EUR',
    stock_minimo               REAL    DEFAULT NULL,
    plazo_entrega_dias         INTEGER DEFAULT NULL,
    disponibilidad             TEXT    NOT NULL DEFAULT 'disponible',
    ultima_actualizacion_precio TEXT   DEFAULT NULL,
    notas_especiales           TEXT    DEFAULT NULL,
    favorito                   INTEGER NOT NULL DEFAULT 0,
    created_at                 TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at                 TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE(proveedor_id, producto_id)
);

CREATE TABLE IF NOT EXISTS prov_descuentos_volumen (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_producto_id INTEGER NOT NULL REFERENCES prov_proveedor_producto(id) ON DELETE CASCADE,
    cantidad_minima       REAL NOT NULL,
    descuento_porcentaje  REAL NOT NULL
);

CREATE TABLE IF NOT EXISTS prov_historial_precios (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_producto_id INTEGER NOT NULL REFERENCES prov_proveedor_producto(id) ON DELETE CASCADE,
    precio                REAL NOT NULL,
    precio_anterior       REAL DEFAULT NULL,
    moneda                TEXT NOT NULL DEFAULT 'EUR',
    fecha_registro        TEXT NOT NULL,
    fecha_cambio          TEXT DEFAULT NULL,
    usuario_id            INTEGER DEFAULT NULL,
    usuario_nombre        TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS prov_documentos (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id   INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    tipo           TEXT NOT NULL DEFAULT 'otro',
    nombre_archivo TEXT NOT NULL,
    ruta_archivo   TEXT NOT NULL,
    tamano_bytes   INTEGER DEFAULT NULL,
    fecha_subida   TEXT NOT NULL DEFAULT (datetime('now')),
    subido_por     INTEGER DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS prov_notas (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    nota         TEXT NOT NULL,
    usuario_id   INTEGER DEFAULT NULL,
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_evaluaciones (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    calificacion INTEGER NOT NULL DEFAULT 3,
    comentario   TEXT DEFAULT NULL,
    tipo         TEXT NOT NULL DEFAULT 'rutina',
    usuario_id   INTEGER DEFAULT NULL,
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_incidencias (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id    INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    titulo          TEXT NOT NULL,
    descripcion     TEXT DEFAULT NULL,
    estado          TEXT NOT NULL DEFAULT 'abierta',
    fecha_apertura  TEXT NOT NULL,
    fecha_cierre    TEXT DEFAULT NULL,
    usuario_id      INTEGER DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS prov_pedidos (
    id                     INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id           INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    numero_pedido          TEXT NOT NULL,
    estado                 TEXT NOT NULL DEFAULT 'borrador',
    fecha_pedido           TEXT NOT NULL,
    fecha_entrega_prevista TEXT DEFAULT NULL,
    fecha_recepcion        TEXT DEFAULT NULL,
    total                  REAL NOT NULL DEFAULT 0,
    moneda                 TEXT NOT NULL DEFAULT 'EUR',
    notas                  TEXT DEFAULT NULL,
    direccion_entrega      TEXT DEFAULT NULL,
    referencia_interna     TEXT DEFAULT NULL,
    notas_proveedor        TEXT DEFAULT NULL,
    factura_ref            TEXT DEFAULT NULL,
    factura_id             INTEGER DEFAULT NULL,
    factura_estado         TEXT NOT NULL DEFAULT 'sin_factura',
    origen                 TEXT DEFAULT NULL,
    created_by             INTEGER DEFAULT NULL,
    updated_at             TEXT NOT NULL DEFAULT (datetime('now')),
    created_at             TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_pedido_lineas (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id            INTEGER NOT NULL REFERENCES prov_pedidos(id) ON DELETE CASCADE,
    producto_id          INTEGER DEFAULT NULL,
    descripcion_libre    TEXT DEFAULT NULL,
    cantidad             REAL NOT NULL DEFAULT 1,
    precio_unitario      REAL NOT NULL DEFAULT 0,
    descuento_porcentaje REAL NOT NULL DEFAULT 0,
    subtotal             REAL NOT NULL DEFAULT 0,
    cantidad_recibida    REAL NOT NULL DEFAULT 0,
    notas                TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS prov_custom_fields (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    entidad         TEXT NOT NULL DEFAULT 'proveedor',
    nombre          TEXT NOT NULL,
    label           TEXT NOT NULL,
    tipo            TEXT NOT NULL DEFAULT 'text',
    opciones_json   TEXT DEFAULT NULL,
    visible         INTEGER NOT NULL DEFAULT 1,
    obligatorio     INTEGER NOT NULL DEFAULT 0,
    orden           INTEGER NOT NULL DEFAULT 0,
    validacion_json TEXT DEFAULT NULL,
    created_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_custom_field_values (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id   INTEGER NOT NULL REFERENCES prov_custom_fields(id) ON DELETE CASCADE,
    entidad_id INTEGER NOT NULL,
    valor      TEXT DEFAULT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE(field_id, entidad_id)
);

CREATE TABLE IF NOT EXISTS prov_section_config (
    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id                 INTEGER NOT NULL UNIQUE,
    secciones_visibles_json TEXT DEFAULT NULL,
    orden_secciones_json    TEXT DEFAULT NULL,
    updated_at              TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_column_config (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id       INTEGER NOT NULL,
    vista_id      TEXT NOT NULL,
    columnas_json TEXT DEFAULT NULL,
    updated_at    TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE(user_id, vista_id)
);

CREATE TABLE IF NOT EXISTS prov_saved_filters (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id      INTEGER NOT NULL,
    vista        TEXT NOT NULL DEFAULT 'panel',
    nombre       TEXT NOT NULL,
    filtros_json TEXT NOT NULL,
    es_global    INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS prov_view_preferences (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id         INTEGER NOT NULL UNIQUE,
    vista_preferida TEXT NOT NULL DEFAULT 'tabla',
    updated_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

-- ── Estados dinámicos de proveedor ───────────────────────────────────────────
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

-- Etiquetas transversales: también asignables a productos y pedidos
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

-- Tipos de documento configurables
CREATE TABLE IF NOT EXISTS prov_tipos_documento (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    slug   TEXT NOT NULL UNIQUE,
    orden  INTEGER NOT NULL DEFAULT 0
);

INSERT OR IGNORE INTO prov_tipos_documento (nombre, slug, orden) VALUES
    ('Factura','factura',10),('Contrato','contrato',20),('Certificado','certificado',30),
    ('Catálogo','catalogo',40),('Otro','otro',50);

-- ── Configuración global del módulo (clave / valor) ──────────────────────────
CREATE TABLE IF NOT EXISTS prov_module_settings (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    clave      TEXT NOT NULL UNIQUE,
    valor      TEXT DEFAULT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO prov_module_settings (clave, valor) VALUES
    ('tabs_visible', '["productos","analisis","pedidos"]');

-- ── Secciones de la ficha de proveedor ───────────────────────────────────────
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

-- ── Visibilidad y obligatoriedad de campos por sección ───────────────────────
CREATE TABLE IF NOT EXISTS prov_section_settings (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion   TEXT    NOT NULL,
    campo     TEXT    NOT NULL,
    visible   INTEGER NOT NULL DEFAULT 1,
    requerido INTEGER NOT NULL DEFAULT 0,
    UNIQUE (seccion, campo)
);

-- ── Campos personalizados por sección de la ficha ────────────────────────────
CREATE TABLE IF NOT EXISTS prov_section_cf (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion      TEXT    NOT NULL,
    campo_nombre TEXT    NOT NULL,
    campo_label  TEXT    NOT NULL,
    campo_tipo   TEXT    NOT NULL DEFAULT 'text',
    requerido    INTEGER NOT NULL DEFAULT 0,
    visible      INTEGER NOT NULL DEFAULT 1,
    opciones     TEXT    DEFAULT NULL,
    orden        INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_prov_scf_sec ON prov_section_cf (seccion);

-- ── Valores de campos personalizados por sección y proveedor ─────────────────
CREATE TABLE IF NOT EXISTS prov_section_cfv (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL REFERENCES prov_proveedores(id) ON DELETE CASCADE,
    cf_id        INTEGER NOT NULL REFERENCES prov_section_cf(id)  ON DELETE CASCADE,
    valor        TEXT    DEFAULT NULL,
    updated_at   TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (proveedor_id, cf_id)
);

CREATE INDEX IF NOT EXISTS idx_prov_scfv_prov ON prov_section_cfv (proveedor_id);

-- ── Valores de campos personalizados para sub-entidades ──────────────────────
CREATE TABLE IF NOT EXISTS prov_scf_item_vals (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion   TEXT    NOT NULL,
    entity_id INTEGER NOT NULL,
    cf_id     INTEGER NOT NULL REFERENCES prov_section_cf(id) ON DELETE CASCADE,
    valor     TEXT    DEFAULT NULL,
    UNIQUE (seccion, cf_id, entity_id)
);

CREATE INDEX IF NOT EXISTS idx_prov_scfiv ON prov_scf_item_vals (seccion, entity_id);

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
