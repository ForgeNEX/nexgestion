CREATE TABLE IF NOT EXISTS mod_energia_incidencias (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  motivo TEXT NOT NULL,
  prioridad TEXT NOT NULL DEFAULT 'media' CHECK(prioridad IN ('baja','media','alta','critica')),
  estado TEXT NOT NULL DEFAULT 'abierta' CHECK(estado IN ('abierta','resuelta','cancelada')),
  notas TEXT,
  opened_by_user_id INTEGER,
  resolved_by_user_id INTEGER,
  opened_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_incidencias_contrato ON mod_energia_incidencias(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_incidencias_estado ON mod_energia_incidencias(estado);
