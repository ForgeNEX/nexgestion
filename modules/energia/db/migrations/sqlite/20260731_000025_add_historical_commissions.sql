-- Preserva el detalle fuente de contratos_comisiones de Iberlux sin convertirlo en una liquidación recalculada.
CREATE TABLE IF NOT EXISTS mod_energia_comisiones_historicas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  legacy_comision_id INTEGER DEFAULT NULL UNIQUE,
  legacy_periodo_id INTEGER DEFAULT NULL,
  beneficiario_tipo TEXT NOT NULL,
  beneficiario_legacy_id INTEGER DEFAULT NULL,
  beneficiario_label TEXT DEFAULT NULL,
  importe_comision NUMERIC NOT NULL DEFAULT 0,
  es_pagado INTEGER NOT NULL DEFAULT 0,
  regla_legacy_id INTEGER DEFAULT NULL,
  calculo_detalle_json TEXT DEFAULT NULL,
  legacy_created_at TEXT DEFAULT NULL,
  imported_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_contrato ON mod_energia_comisiones_historicas(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_periodo ON mod_energia_comisiones_historicas(legacy_periodo_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_pagada ON mod_energia_comisiones_historicas(es_pagado);
