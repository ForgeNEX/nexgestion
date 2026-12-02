-- NEX Obras (suite gob_*) · gob_base — esquema sqlite (5 tablas transversales).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

-- ═══════════════════════════════════════════════════════════════════════════
-- CORECONS · gestion_obras — esquema SQLite (idempotente)
-- Prefijo gob_. Fechas ISO (YYYY-MM-DD), dinero REAL con punto decimal.
-- Clientes = tabla core `clients`; usuarios = tabla core `users`.
-- ═══════════════════════════════════════════════════════════════════════════

-- ── Transversales ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    valor TEXT,
    grupo TEXT NOT NULL DEFAULT 'general',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_notificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    tipo TEXT NOT NULL DEFAULT 'info',        -- info|alerta|exito|riesgo
    titulo TEXT NOT NULL,
    mensaje TEXT,
    link TEXT,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_notif_user ON gob_notificaciones(user_id, is_read);

CREATE TABLE IF NOT EXISTS gob_auditoria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    modulo TEXT NOT NULL,                     -- presupuestos|crm|proyectos|financiero|rrhh|compras|postventa|ia|config
    entidad TEXT NOT NULL,                    -- tabla o concepto
    entidad_id INTEGER NOT NULL DEFAULT 0,
    accion TEXT NOT NULL,                     -- crear|editar|eliminar|estado|...
    campo TEXT,
    valor_old TEXT,
    valor_new TEXT,
    user_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_audit_ent ON gob_auditoria(entidad, entidad_id);

CREATE TABLE IF NOT EXISTS gob_numeracion (
    prefijo TEXT NOT NULL,                    -- PRE|OBR|CERT|FAC|OC|INC
    anio INTEGER NOT NULL,
    ultimo INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (prefijo, anio)
);

CREATE TABLE IF NOT EXISTS gob_categorias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,               -- oficial_1a|oficial_2a|peon|electricista|fontanero|encargado|...
    label TEXT NOT NULL,
    coste_hora_convenio REAL NOT NULL DEFAULT 0,
    coste_hora_real REAL,                      -- calculado desde fichajes/partes (job)
    rendimiento_ref REAL,                      -- h/ud de referencia
    justificacion_ajuste TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT OR IGNORE INTO gob_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);

-- Catálogos configurables por empresa (v1.1): overrides y claves nuevas de las
-- listas de la suite (estados, tipos, canales, etiquetas…). Las claves de serie
-- viven en el código de cada módulo; aquí solo se guarda lo personalizado.
CREATE TABLE IF NOT EXISTS gob_catalogos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL,                        -- '<modulo>.<lista>', ej. 'seguimientos.estados_lead'
    clave TEXT NOT NULL,                       -- clave interna del valor (la que guarda la BD)
    label TEXT NOT NULL DEFAULT '',            -- '' = conservar el label de serie
    color TEXT NOT NULL DEFAULT '',            -- token de color ('' = de serie)
    orden INTEGER,                             -- NULL = orden de serie
    activo INTEGER NOT NULL DEFAULT 1,         -- 0 = oculto en selects/filtros
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (tipo, clave)
);
CREATE INDEX IF NOT EXISTS idx_gob_catalogos_tipo ON gob_catalogos(tipo);
