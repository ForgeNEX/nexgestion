CREATE TABLE IF NOT EXISTS mod_energia_incidencias (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  contrato_id BIGINT NOT NULL,
  motivo VARCHAR(500) NOT NULL,
  prioridad ENUM('baja','media','alta','critica') NOT NULL DEFAULT 'media',
  estado ENUM('abierta','resuelta','cancelada') NOT NULL DEFAULT 'abierta',
  notas TEXT NULL,
  opened_by_user_id INT NULL,
  resolved_by_user_id INT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_incidencias_contrato (contrato_id),
  INDEX idx_mod_energia_incidencias_estado (estado),
  CONSTRAINT fk_mod_energia_incidencias_contrato FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
