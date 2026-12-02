ALTER TABLE mod_energia_contratos ADD COLUMN referencia_externa TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN referencia_comercializadora TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN comercializadora_gas_id INTEGER DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN cups_gas TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN potencia_gas TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN tarifa_gas TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN fecha_activacion TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN fecha_cancelacion TEXT DEFAULT NULL;
ALTER TABLE mod_energia_contratos ADD COLUMN comision_pagada_comercializadora INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_contratos ADD COLUMN fecha_pago_comercializadora TEXT DEFAULT NULL;

CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_ref_externa ON mod_energia_contratos(referencia_externa);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_ref_comercializadora ON mod_energia_contratos(referencia_comercializadora);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_comercializadora_gas ON mod_energia_contratos(comercializadora_gas_id);
