-- NEX Obras · gob_presupuestos — esquema sqlite (7 tablas propias).

-- ── Presupuestos IA ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_presupuestos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- PRE-2026-0001
    client_id INTEGER NOT NULL,
    oportunidad_id INTEGER,
    obra_id INTEGER,                           -- si ya se convirtió
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    origen TEXT NOT NULL DEFAULT 'manual',     -- manual|memoria|historial|plantilla
    plantilla_id INTEGER,
    superficie_m2 REAL,                        -- superficie construida/afectada, para € /m² orientativo
    pem REAL NOT NULL DEFAULT 0,               -- presupuesto ejecución material (calc)
    gg_pct REAL NOT NULL DEFAULT 13,
    bi_pct REAL NOT NULL DEFAULT 6,
    indirectos_pct REAL NOT NULL DEFAULT 0,
    margen_pct REAL NOT NULL DEFAULT 0,
    pec REAL NOT NULL DEFAULT 0,               -- presupuesto ejecución por contrata (calc)
    valido_hasta TEXT,
    estado TEXT NOT NULL DEFAULT 'borrador',   -- borrador|enviado|aceptado|rechazado|caducado
    version INTEGER NOT NULL DEFAULT 1,
    parent_id INTEGER,                         -- versión anterior
    resumen_ia TEXT,                           -- resumen en lenguaje natural
    notas TEXT,
    created_by INTEGER NOT NULL DEFAULT 1,
    aprobado_por INTEGER,                      -- flujo de aprobación interna (pendiente_aprobacion → enviado)
    aprobado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_pre_estado ON gob_presupuestos(estado);

CREATE INDEX IF NOT EXISTS idx_gob_pre_cli ON gob_presupuestos(client_id);

CREATE TABLE IF NOT EXISTS gob_presupuesto_capitulos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    presupuesto_id INTEGER NOT NULL,
    codigo TEXT NOT NULL DEFAULT '',
    nombre TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 100
);

CREATE INDEX IF NOT EXISTS idx_gob_cap_pre ON gob_presupuesto_capitulos(presupuesto_id);

CREATE TABLE IF NOT EXISTS gob_presupuesto_partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    presupuesto_id INTEGER NOT NULL,
    capitulo_id INTEGER NOT NULL,
    codigo TEXT NOT NULL DEFAULT '',
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',         -- m2|m3|ml|ud|h|kg|pa
    cantidad REAL NOT NULL DEFAULT 1,
    precio_material REAL NOT NULL DEFAULT 0,
    precio_mano_obra REAL NOT NULL DEFAULT 0,
    precio_indirecto REAL NOT NULL DEFAULT 0,
    precio_unitario REAL NOT NULL DEFAULT 0,   -- calc: mat+mo+ind
    importe REAL NOT NULL DEFAULT 0,           -- calc: cantidad × unitario
    material_id INTEGER,                       -- gob_materiales
    proveedor_id INTEGER,                      -- gob_proveedores (elegido)
    categoria_mo TEXT,                         -- gob_categorias.nombre para el coste/hora
    horas_mo REAL NOT NULL DEFAULT 0,          -- horas de mano de obra por unidad (rendimiento)
    rendimiento TEXT,                          -- texto de referencia (ej. 0,45 h/m²)
    fuente_precio TEXT NOT NULL DEFAULT 'manual', -- proveedor|rrhh|catalogo|historial|banco|manual
    orden INTEGER NOT NULL DEFAULT 100
);

CREATE INDEX IF NOT EXISTS idx_gob_par_pre ON gob_presupuesto_partidas(presupuesto_id);

CREATE INDEX IF NOT EXISTS idx_gob_par_cap ON gob_presupuesto_partidas(capitulo_id);

-- Banco de precios (propio + bancos externos importados)
CREATE TABLE IF NOT EXISTS gob_precios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio_base REAL NOT NULL DEFAULT 0,
    fuente TEXT NOT NULL DEFAULT 'propio',     -- propio|bc3|fiebdc|preoc
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_precios_cod ON gob_precios(codigo);

-- ── Configuración ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio REAL NOT NULL DEFAULT 0,
    categoria TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_plantillas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    gg_pct REAL NOT NULL DEFAULT 13,
    bi_pct REAL NOT NULL DEFAULT 6,
    indirectos_pct REAL NOT NULL DEFAULT 0,
    favorita INTEGER NOT NULL DEFAULT 0,        -- 1 = frecuente: ordena arriba en el listado
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_plantilla_partidas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    plantilla_id INTEGER NOT NULL,
    capitulo TEXT NOT NULL DEFAULT 'General',
    codigo TEXT NOT NULL DEFAULT '',
    descripcion TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    cantidad_ref REAL NOT NULL DEFAULT 1,
    categoria_mo TEXT,
    horas_mo REAL NOT NULL DEFAULT 0,
    material_id INTEGER,
    orden INTEGER NOT NULL DEFAULT 100
);

CREATE INDEX IF NOT EXISTS idx_gob_pltpar_plt ON gob_plantilla_partidas(plantilla_id);

-- Histórico de evolución de precios del banco (gobp_historico_ensure_schema en
-- lib.php la crea también en caliente para instalaciones previas a esta versión).
CREATE TABLE IF NOT EXISTS gob_banco_precios_historico (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_id INTEGER NOT NULL,
    precio_anterior REAL NOT NULL DEFAULT 0,
    precio_nuevo REAL NOT NULL DEFAULT 0,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    origen TEXT NOT NULL DEFAULT 'edicion'
);

CREATE INDEX IF NOT EXISTS idx_gbph_item ON gob_banco_precios_historico(item_id);
