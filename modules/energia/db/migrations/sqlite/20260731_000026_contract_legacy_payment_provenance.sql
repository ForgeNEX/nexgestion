-- Conserva banderas y fechas históricas de Iberlux sin convertirlas en una liquidación del CRM.
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_iberlux_id INTEGER;
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_fecha_creacion TEXT;
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_valor_contrato_pagado INTEGER;
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_comision_pagada INTEGER;
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_comision_pagada_periodo_id INTEGER;
ALTER TABLE mod_energia_contratos ADD COLUMN legacy_comision_pagada_at TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_mod_energia_contratos_legacy_iberlux_id
  ON mod_energia_contratos(legacy_iberlux_id)
  WHERE legacy_iberlux_id IS NOT NULL;
