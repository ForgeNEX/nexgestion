-- Equivalente SQLite del esquema MySQL. Las dos variantes se mantienen a la
-- vez: el core elige por driver y un modulo con solo una de ellas queda sin
-- instalar en el otro motor sin ningun error visible.

CREATE TABLE IF NOT EXISTS plt_servicios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    nombre TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'general',
    precio_cents INTEGER NOT NULL DEFAULT 0,
    duracion_min INTEGER NOT NULL DEFAULT 30,
    activo INTEGER NOT NULL DEFAULT 1,
    notas TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS plt_servicios_codigo ON plt_servicios (codigo);
CREATE INDEX IF NOT EXISTS plt_servicios_activo ON plt_servicios (activo, nombre);

CREATE TABLE IF NOT EXISTS plt_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
