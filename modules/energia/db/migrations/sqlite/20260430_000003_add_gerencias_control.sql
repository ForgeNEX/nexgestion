ALTER TABLE mod_energia_gerencias ADD COLUMN tipo_pago TEXT NOT NULL DEFAULT 'fijo';
ALTER TABLE mod_energia_gerencias ADD COLUMN contratos_min INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_gerencias ADD COLUMN distribucion_json TEXT DEFAULT NULL;

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_miembros (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  gerencia_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  rol TEXT NOT NULL DEFAULT 'miembro',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(gerencia_id, user_id),
  FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_miembro_gerencia ON mod_energia_gerencia_miembros(gerencia_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_miembro_user ON mod_energia_gerencia_miembros(user_id);

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_comercializadoras (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  gerencia_id INTEGER NOT NULL,
  comercializadora_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(gerencia_id, comercializadora_id),
  FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_comercial_gerencia ON mod_energia_gerencia_comercializadoras(gerencia_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_comercial_comercial ON mod_energia_gerencia_comercializadoras(comercializadora_id);

