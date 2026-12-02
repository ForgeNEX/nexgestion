ALTER TABLE mod_energia_liquidacion_items
  ADD COLUMN recovery_status ENUM('pendiente','aplicada','condonada') NULL DEFAULT NULL AFTER motivo_ajuste,
  ADD COLUMN recovery_notes TEXT NULL AFTER recovery_status,
  ADD COLUMN recovery_resolved_at DATETIME NULL AFTER recovery_notes;
