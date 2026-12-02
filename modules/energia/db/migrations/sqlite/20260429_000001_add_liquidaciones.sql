CREATE TABLE IF NOT EXISTS mod_energia_liquidaciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  periodo TEXT NOT NULL UNIQUE,
  estado TEXT NOT NULL DEFAULT 'borrador',
  total_bruto NUMERIC NOT NULL DEFAULT 0,
  total_empresa NUMERIC NOT NULL DEFAULT 0,
  total_gerencias NUMERIC NOT NULL DEFAULT 0,
  total_comerciales NUMERIC NOT NULL DEFAULT 0,
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liquidaciones_estado ON mod_energia_liquidaciones(estado);

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  contrato_id INTEGER NOT NULL,
  gerencia_id INTEGER DEFAULT NULL,
  owner_user_id INTEGER DEFAULT NULL,
  ingreso_bruto NUMERIC NOT NULL DEFAULT 0,
  pct_empresa NUMERIC NOT NULL DEFAULT 40.00,
  pct_gerencia NUMERIC NOT NULL DEFAULT 20.00,
  pct_comercial NUMERIC NOT NULL DEFAULT 40.00,
  importe_empresa NUMERIC NOT NULL DEFAULT 0,
  importe_gerencia NUMERIC NOT NULL DEFAULT 0,
  importe_comercial NUMERIC NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_liquidacion ON mod_energia_liquidacion_items(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_contrato ON mod_energia_liquidacion_items(contrato_id);
