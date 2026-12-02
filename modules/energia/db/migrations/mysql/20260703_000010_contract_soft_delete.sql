ALTER TABLE mod_energia_contratos
  ADD COLUMN deleted_at DATETIME NULL AFTER fecha_pago_comercializadora,
  ADD INDEX idx_mod_energia_contratos_deleted_at (deleted_at);
