-- NEX Obras · gob_ia — esquema sqlite (4 tablas propias).

-- ── IA y analítica ───────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_riesgos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'retraso',      -- retraso|sobrecoste|calidad
    nivel TEXT NOT NULL DEFAULT 'medio',       -- bajo|medio|alto
    probabilidad REAL NOT NULL DEFAULT 0,      -- 0-100
    descripcion TEXT NOT NULL,
    recomendacion TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|gestionado
    gestionado_by INTEGER,
    gestionado_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_riesgos_obra ON gob_riesgos(obra_id, estado);

CREATE TABLE IF NOT EXISTS gob_paneles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL DEFAULT 1,
    nombre TEXT NOT NULL,
    widgets_json TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gob_mercado (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    region TEXT NOT NULL,
    zona TEXT NOT NULL,
    precio_m2 REAL NOT NULL DEFAULT 0,
    tendencia_pct REAL NOT NULL DEFAULT 0,
    demanda TEXT NOT NULL DEFAULT 'media',     -- alta|media|baja
    fecha TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS gob_sentimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL DEFAULT 'encuesta', -- encuesta|email|interaccion
    entity_id INTEGER,
    client_id INTEGER,
    texto TEXT NOT NULL,
    sentimiento TEXT NOT NULL DEFAULT 'neutral',  -- positivo|negativo|neutral
    tema TEXT,                                     -- plazos|calidad|precio|trato|limpieza|otro
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
