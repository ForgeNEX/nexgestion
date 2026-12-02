ALTER TABLE mod_energia_contratos
  ADD COLUMN bloqueado TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_pago_comercializadora,
  ADD COLUMN bloqueado_motivo VARCHAR(255) NULL AFTER bloqueado,
  ADD INDEX idx_mod_energia_contratos_bloqueado (bloqueado);

CREATE TABLE IF NOT EXISTS mod_energia_desbloqueos (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  contrato_id BIGINT NOT NULL,
  contrato_duplicado_id BIGINT NULL,
  criterio VARCHAR(120) NOT NULL,
  valor_detectado VARCHAR(80) NULL,
  estado ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  notas_solicitud TEXT NULL,
  notas_revision TEXT NULL,
  created_by INT NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_desbloqueos_contrato (contrato_id),
  INDEX idx_mod_energia_desbloqueos_estado (estado),
  CONSTRAINT fk_mod_energia_desbloqueos_contrato FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_energia_desbloqueos_duplicado FOREIGN KEY (contrato_duplicado_id) REFERENCES mod_energia_contratos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
