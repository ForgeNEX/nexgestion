-- NEX Obras · gob_compras — esquema sqlite (7 tablas propias).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

-- ── Compras y proveedores ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_proveedores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    razon_social TEXT,
    nif TEXT,
    telefono TEXT,
    email TEXT,
    condiciones_pago TEXT,
    puntualidad INTEGER NOT NULL DEFAULT 3,    -- 1-5
    calidad INTEGER NOT NULL DEFAULT 3,        -- 1-5
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|inactivo
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_proveedor_evaluaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proveedor_id INTEGER NOT NULL,
    puntualidad INTEGER NOT NULL DEFAULT 3,    -- 1-5
    calidad INTEGER NOT NULL DEFAULT 3,        -- 1-5
    precio INTEGER NOT NULL DEFAULT 3,         -- 1-5 (relación calidad-precio percibida)
    comentario TEXT,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id INTEGER
);

CREATE INDEX IF NOT EXISTS idx_gpe_prov ON gob_proveedor_evaluaciones(proveedor_id);

CREATE TABLE IF NOT EXISTS gob_materiales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'general', -- estructura|albanileria|fontaneria|electricidad|carpinteria|pintura|aislamiento|revestimientos|general
    unidad TEXT NOT NULL DEFAULT 'ud',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_tarifas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    material_id INTEGER NOT NULL,
    proveedor_id INTEGER NOT NULL,
    precio REAL NOT NULL DEFAULT 0,
    unidad TEXT NOT NULL DEFAULT 'ud',
    preferido INTEGER NOT NULL DEFAULT 0,      -- proveedor preferido para este material
    fecha_actualizacion TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (material_id, proveedor_id)
);

CREATE INDEX IF NOT EXISTS idx_gob_tarifas_mat ON gob_tarifas(material_id);

CREATE TABLE IF NOT EXISTS gob_tarifa_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tarifa_id INTEGER NOT NULL,
    precio_anterior REAL,
    precio_nuevo REAL NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_pedidos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- OC-2026-0001
    proveedor_id INTEGER NOT NULL,
    obra_id INTEGER,
    presupuesto_id INTEGER,                    -- si nació del presupuesto aceptado
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|presupuesto
    estado TEXT NOT NULL DEFAULT 'borrador',   -- borrador|enviado|recibido|facturado
    importe REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL,
    recibido_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_ped_estado ON gob_pedidos(estado);

CREATE INDEX IF NOT EXISTS idx_gob_ped_obra ON gob_pedidos(obra_id);

CREATE TABLE IF NOT EXISTS gob_pedido_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id INTEGER NOT NULL,
    material_id INTEGER,
    descripcion TEXT NOT NULL,
    cantidad REAL NOT NULL DEFAULT 1,
    precio REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    recibido INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_gob_pedlin_ped ON gob_pedido_lineas(pedido_id);

-- Categorías de material del catálogo/tarifas (gob_catalogo.categoria,
-- gob_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS gob_categorias_material (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO gob_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');
