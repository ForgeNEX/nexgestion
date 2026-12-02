-- NEX Obras · gob_postventa — esquema sqlite (1 tabla propia; incidencias en gob_obras).

-- ── Postventa y garantías ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_garantias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    obra_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'acabados',     -- acabados|instalaciones|estructural (LOE 10 años)
    fecha_inicio TEXT NOT NULL,
    duracion_meses INTEGER NOT NULL DEFAULT 12,
    fecha_fin TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'activa',     -- activa|vencida
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_gar_obra ON gob_garantias(obra_id);
