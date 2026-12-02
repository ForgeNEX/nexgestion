CREATE TABLE IF NOT EXISTS mod_energia_liquidaciones (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  periodo VARCHAR(20) NOT NULL,
  estado ENUM('borrador','cerrada','aprobada','pagada') NOT NULL DEFAULT 'borrador',
  total_bruto DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_empresa DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_gerencias DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_comerciales DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_liquidaciones_periodo (periodo),
  INDEX idx_mod_energia_liquidaciones_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  liquidacion_id INT NOT NULL,
  contrato_id BIGINT NOT NULL,
  gerencia_id INT NULL,
  owner_user_id INT NULL,
  ingreso_bruto DECIMAL(12,2) NOT NULL DEFAULT 0,
  pct_empresa DECIMAL(5,2) NOT NULL DEFAULT 40.00,
  pct_gerencia DECIMAL(5,2) NOT NULL DEFAULT 20.00,
  pct_comercial DECIMAL(5,2) NOT NULL DEFAULT 40.00,
  importe_empresa DECIMAL(12,2) NOT NULL DEFAULT 0,
  importe_gerencia DECIMAL(12,2) NOT NULL DEFAULT 0,
  importe_comercial DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_liq_items_liquidacion (liquidacion_id),
  INDEX idx_mod_energia_liq_items_contrato (contrato_id),
  CONSTRAINT fk_mod_energia_liq_items_liq FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_energia_liq_items_contrato FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
