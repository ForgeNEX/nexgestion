-- NEX Obras · gob_seguimientos — instalación SQLite (idempotente).
-- Tablas PROPIAS del módulo (monolito go_* → gob_*; índices renombrados
-- también: en SQLite los nombres de índice son globales y chocarían con
-- el monolito CORECONS si conviven en la misma BD).

CREATE TABLE IF NOT EXISTS gob_leads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    empresa TEXT,
    telefono TEXT,
    email TEXT,
    canal TEXT NOT NULL DEFAULT 'manual',     -- web|idealista|fotocasa|facebook|linkedin|instagram|google_ads|meta_ads|referido|manual
    tipo_proyecto TEXT NOT NULL DEFAULT 'reforma_integral', -- reforma_integral|bano|cocina|obra_nueva|local|rehabilitacion|fachada|otro
    zona TEXT,
    presupuesto_estimado REAL,
    clasificacion TEXT NOT NULL DEFAULT 'frio',  -- caliente|templado|frio  (IA)
    score INTEGER NOT NULL DEFAULT 0,            -- 0-100 (IA)
    prob_cierre REAL NOT NULL DEFAULT 0,         -- 0-100 % (IA)
    estado TEXT NOT NULL DEFAULT 'nuevo',        -- nuevo|contactado|cualificado|descartado
    motivo_descarte TEXT,
    agente_id INTEGER,                           -- users.id
    client_id INTEGER,                           -- clients.id si ya es cliente
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_go_leads_estado ON gob_leads(estado, clasificacion);

CREATE TABLE IF NOT EXISTS gob_oportunidades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lead_id INTEGER,
    client_id INTEGER,
    nombre TEXT NOT NULL,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    importe_estimado REAL NOT NULL DEFAULT 0,
    etapa TEXT NOT NULL DEFAULT 'contacto',    -- contacto|visita|presupuesto|negociacion|firma
    etapa_desde TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado TEXT NOT NULL DEFAULT 'abierta',    -- abierta|ganada|perdida
    motivo_perdida TEXT,                       -- clave de gobs_motivos_perdida() (catálogo configurable)
    motivo_perdida_detalle TEXT,               -- matiz libre opcional del comercial
    prob_cierre REAL NOT NULL DEFAULT 0,
    agente_id INTEGER,
    presupuesto_id INTEGER,                    -- gob_presupuestos
    tipo_pipeline TEXT NOT NULL DEFAULT 'obra', -- obra|reserva|presupuesto (pipeline distinto por tipo de negocio)
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_go_opp_etapa ON gob_oportunidades(estado, etapa);
CREATE INDEX IF NOT EXISTS idx_go_opp_pipeline ON gob_oportunidades(tipo_pipeline);

-- Historial de movimientos de etapa (funnel de conversión con datos reales).
CREATE TABLE IF NOT EXISTS gob_etapa_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    oportunidad_id INTEGER NOT NULL,
    etapa_anterior TEXT,
    etapa_nueva TEXT NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_etapa_hist_opp ON gob_etapa_historial(oportunidad_id);

-- Tareas / recordatorios ligados a una oportunidad del pipeline.
CREATE TABLE IF NOT EXISTS gob_opp_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    oportunidad_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    fecha_limite TEXT,
    completada INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_opp_tareas_opp ON gob_opp_tareas(oportunidad_id);

CREATE TABLE IF NOT EXISTS gob_etapas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'slate',
    icon TEXT NOT NULL DEFAULT 'circle',
    orden INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1
);

-- Datos maestros: etapas de serie del pipeline (el <select>/kanban las necesita;
-- BUILD_SPEC §6: INSERT OR IGNORE en los DOS install, no solo en el seed).
INSERT OR IGNORE INTO gob_etapas (clave, label, color, icon, orden) VALUES
    ('contacto',    'Contacto',          'slate',   'phone',      1),
    ('visita',      'Visita / Medición', 'blue',    'map-pin',    2),
    ('presupuesto', 'Presupuesto',       'indigo',  'calculator', 3),
    ('negociacion', 'Negociación',       'amber',   'handshake',  4),
    ('firma',       'Firma',             'emerald', 'pen-line',   5);
