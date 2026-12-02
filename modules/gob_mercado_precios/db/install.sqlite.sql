-- NEX Obras · gob_mercado_precios — esquema sqlite (4 tablas propias).
-- Estudios de precios de mercado: cada búsqueda guardada, los resultados web
-- capturados y los precios estructurados que se extraen de ellos.

CREATE TABLE IF NOT EXISTS gob_mp_estudios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo TEXT NOT NULL,
    concepto TEXT NOT NULL,
    unidad TEXT NOT NULL DEFAULT 'm2',
    municipio TEXT,
    provincia TEXT,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    consulta TEXT NOT NULL DEFAULT '',
    proveedor TEXT NOT NULL DEFAULT 'duckduckgo',
    estado TEXT NOT NULL DEFAULT 'borrador',
    n_resultados INTEGER NOT NULL DEFAULT 0,
    n_precios INTEGER NOT NULL DEFAULT 0,
    precio_min REAL NOT NULL DEFAULT 0,
    precio_medio REAL NOT NULL DEFAULT 0,
    precio_max REAL NOT NULL DEFAULT 0,
    notas TEXT,
    created_by INTEGER NOT NULL DEFAULT 1,
    buscado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_mp_est_estado ON gob_mp_estudios (estado);
CREATE INDEX IF NOT EXISTS idx_gob_mp_est_concepto ON gob_mp_estudios (concepto);

CREATE TABLE IF NOT EXISTS gob_mp_resultados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estudio_id INTEGER NOT NULL,
    posicion INTEGER NOT NULL DEFAULT 0,
    titulo TEXT NOT NULL DEFAULT '',
    url TEXT NOT NULL,
    dominio TEXT NOT NULL DEFAULT '',
    snippet TEXT,
    estado TEXT NOT NULL DEFAULT 'nuevo',
    http_code INTEGER NOT NULL DEFAULT 0,
    texto_len INTEGER NOT NULL DEFAULT 0,
    texto_extraido TEXT,
    n_precios INTEGER NOT NULL DEFAULT 0,
    msg TEXT,
    capturado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_mp_res_est ON gob_mp_resultados (estudio_id);
CREATE INDEX IF NOT EXISTS idx_gob_mp_res_estado ON gob_mp_resultados (estado);

CREATE TABLE IF NOT EXISTS gob_mp_precios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    estudio_id INTEGER,
    resultado_id INTEGER,
    concepto TEXT NOT NULL,
    descripcion TEXT,
    unidad TEXT NOT NULL DEFAULT 'ud',
    precio_min REAL NOT NULL DEFAULT 0,
    precio_medio REAL NOT NULL DEFAULT 0,
    precio_max REAL NOT NULL DEFAULT 0,
    incluye_iva INTEGER NOT NULL DEFAULT 0,
    incluye_mo INTEGER NOT NULL DEFAULT 1,
    municipio TEXT,
    provincia TEXT,
    tipo_obra TEXT NOT NULL DEFAULT 'reforma_integral',
    fecha_vigencia TEXT,
    fuente_nombre TEXT NOT NULL DEFAULT '',
    fuente_url TEXT,
    fiabilidad TEXT NOT NULL DEFAULT 'media',
    metodo TEXT NOT NULL DEFAULT 'manual',
    verificado INTEGER NOT NULL DEFAULT 0,
    notas TEXT,
    banco_id INTEGER NOT NULL DEFAULT 0,
    promovido_at TEXT,
    created_by INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gob_mp_pre_est ON gob_mp_precios (estudio_id);
CREATE INDEX IF NOT EXISTS idx_gob_mp_pre_concepto ON gob_mp_precios (concepto);
CREATE INDEX IF NOT EXISTS idx_gob_mp_pre_muni ON gob_mp_precios (municipio);

CREATE TABLE IF NOT EXISTS gob_mp_fuentes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    dominio TEXT NOT NULL UNIQUE,
    nombre TEXT NOT NULL DEFAULT '',
    tipo TEXT NOT NULL DEFAULT 'web',
    fiabilidad TEXT NOT NULL DEFAULT 'media',
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Datos maestros: fuentes de referencia del sector en España. Van en el install
-- (no solo en el seed) porque la vista de fuentes y el peso de fiabilidad de la
-- extracción los necesitan para ser usables en una instalación limpia.
INSERT OR IGNORE INTO gob_mp_fuentes (dominio, nombre, tipo, fiabilidad, notas) VALUES
    ('generadordeprecios.info', 'Generador de Precios CYPE', 'banco_precios', 'alta', 'Banco de precios de referencia con desglose por partida y provincia.'),
    ('itec.es', 'ITeC · Banco BEDEC', 'banco_precios', 'alta', 'Banco estructurado de precios de la construcción.'),
    ('preoc.es', 'PREOC', 'banco_precios', 'alta', 'Precios de edificación y obra civil.'),
    ('juntadeandalucia.es', 'Junta de Andalucía · Banco de precios', 'administracion', 'alta', 'Base de costes de la construcción de Andalucía.'),
    ('cronoshare.com', 'Cronoshare', 'portal_reformas', 'media', 'Precios declarados por profesionales y usuarios.'),
    ('habitissimo.es', 'Habitissimo', 'portal_reformas', 'media', 'Presupuestos reales publicados por particulares.'),
    ('reformaster.es', 'Reformaster', 'portal_reformas', 'baja', 'Orientativo, sin desglose de partida.');
