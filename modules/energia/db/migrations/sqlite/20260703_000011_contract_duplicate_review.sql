ALTER TABLE mod_energia_contratos ADD COLUMN bloqueado INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_contratos ADD COLUMN bloqueado_motivo TEXT DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_bloqueado ON mod_energia_contratos(bloqueado);

CREATE TABLE IF NOT EXISTS mod_energia_desbloqueos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  contrato_duplicado_id INTEGER DEFAULT NULL,
  criterio TEXT NOT NULL,
  valor_detectado TEXT DEFAULT NULL,
  estado TEXT NOT NULL DEFAULT 'pendiente',
  notas_solicitud TEXT DEFAULT NULL,
  notas_revision TEXT DEFAULT NULL,
  created_by INTEGER DEFAULT NULL,
  reviewed_by INTEGER DEFAULT NULL,
  reviewed_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  FOREIGN KEY (contrato_duplicado_id) REFERENCES mod_energia_contratos(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_desbloqueos_contrato ON mod_energia_desbloqueos(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_desbloqueos_estado ON mod_energia_desbloqueos(estado);
