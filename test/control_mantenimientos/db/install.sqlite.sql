CREATE TABLE IF NOT EXISTS cm_mantenimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    equipo TEXT NOT NULL,
    fecha TEXT NOT NULL,
    tecnico TEXT NOT NULL,
    coste_cents INTEGER NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'programado',
    notas TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS cm_mantenimientos_fecha ON cm_mantenimientos (fecha);
CREATE INDEX IF NOT EXISTS cm_mantenimientos_estado ON cm_mantenimientos (estado);
CREATE INDEX IF NOT EXISTS cm_mantenimientos_equipo ON cm_mantenimientos (equipo);
