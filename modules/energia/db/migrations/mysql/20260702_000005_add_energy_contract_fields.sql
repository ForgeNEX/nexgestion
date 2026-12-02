ALTER TABLE mod_energia_comercializadoras
  MODIFY COLUMN servicio ENUM('electricidad','gas','caes','movil','fibra','mixto') NOT NULL DEFAULT 'electricidad';

ALTER TABLE mod_energia_contratos
  ADD COLUMN referencia_externa VARCHAR(100) NULL AFTER contrato_ref,
  ADD COLUMN referencia_comercializadora VARCHAR(100) NULL AFTER referencia_externa,
  ADD COLUMN comercializadora_gas_id INT NULL AFTER comercializadora_id,
  ADD COLUMN cups_gas VARCHAR(50) NULL AFTER cups,
  ADD COLUMN potencia_gas VARCHAR(30) NULL AFTER potencia,
  ADD COLUMN tarifa_gas VARCHAR(100) NULL AFTER tarifa,
  ADD COLUMN fecha_activacion DATE NULL AFTER fecha_alta,
  ADD COLUMN fecha_cancelacion DATE NULL AFTER fecha_baja,
  ADD COLUMN comision_pagada_comercializadora TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_cancelacion,
  ADD COLUMN fecha_pago_comercializadora DATE NULL AFTER comision_pagada_comercializadora,
  MODIFY COLUMN servicio ENUM('electricidad','gas','caes','movil','fibra','mixto') NOT NULL DEFAULT 'electricidad',
  ADD KEY idx_mod_energia_contratos_ref_externa (referencia_externa),
  ADD KEY idx_mod_energia_contratos_ref_comercializadora (referencia_comercializadora),
  ADD KEY idx_mod_energia_contratos_comercializadora_gas (comercializadora_gas_id),
  ADD CONSTRAINT fk_mod_energia_contratos_comercializadora_gas FOREIGN KEY (comercializadora_gas_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE SET NULL;
