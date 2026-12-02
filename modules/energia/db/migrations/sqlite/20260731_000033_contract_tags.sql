CREATE TABLE IF NOT EXISTS mod_energia_etiquetas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL UNIQUE,
  color TEXT NOT NULL DEFAULT '#6366f1',
  activa INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_etiquetas_activa ON mod_energia_etiquetas(activa);

CREATE TABLE IF NOT EXISTS mod_energia_contrato_etiquetas (
  contrato_id INTEGER NOT NULL,
  etiqueta_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (contrato_id, etiqueta_id),
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  FOREIGN KEY (etiqueta_id) REFERENCES mod_energia_etiquetas(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contrato_etiquetas_etiqueta ON mod_energia_contrato_etiquetas(etiqueta_id);
