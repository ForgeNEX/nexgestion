ALTER TABLE mod_energia_contratos
  ADD COLUMN renewed_from_contract_id BIGINT NULL AFTER fecha_pago_comercializadora,
  ADD INDEX idx_mod_energia_contratos_renewed_from (renewed_from_contract_id);
