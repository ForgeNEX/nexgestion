-- Conserva banderas y fechas históricas de Iberlux sin convertirlas en una liquidación del CRM.
ALTER TABLE mod_energia_contratos
  ADD COLUMN legacy_iberlux_id BIGINT NULL,
  ADD COLUMN legacy_fecha_creacion DATE NULL,
  ADD COLUMN legacy_valor_contrato_pagado TINYINT(1) NULL,
  ADD COLUMN legacy_comision_pagada TINYINT(1) NULL,
  ADD COLUMN legacy_comision_pagada_periodo_id BIGINT NULL,
  ADD COLUMN legacy_comision_pagada_at DATE NULL,
  ADD UNIQUE INDEX idx_mod_energia_contratos_legacy_iberlux_id (legacy_iberlux_id);
