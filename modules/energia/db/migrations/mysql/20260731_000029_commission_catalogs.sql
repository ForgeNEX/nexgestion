CREATE TABLE IF NOT EXISTS mod_energia_comisiones_config (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  comercializadora_id INT NOT NULL,
  tarifa_id BIGINT NULL,
  importe_bruto_iberlux DECIMAL(12,2) NOT NULL DEFAULT 0,
  notas TEXT NULL,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  legacy_iberlux_id INT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE INDEX idx_mod_energia_com_config_carrier_tariff (comercializadora_id, tarifa_id),
  CONSTRAINT fk_mod_energia_com_config_carrier FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_energia_com_config_tarifa FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_objetivos (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  contratos_desde INT NOT NULL,
  contratos_hasta INT NULL,
  importe_garantizado DECIMAL(12,2) NOT NULL DEFAULT 0,
  comision_por_contrato DECIMAL(12,2) NOT NULL DEFAULT 0,
  bonus_mant DECIMAL(12,2) NULL,
  descripcion VARCHAR(160) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  legacy_iberlux_id INT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_com_objetivos_rango (contratos_desde, contratos_hasta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_reglas (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  comercializadora_id INT NULL,
  tarifa_id BIGINT NULL,
  beneficiario_tipo ENUM('usuario','gerencia') NOT NULL,
  beneficiario_user_id INT NULL,
  beneficiario_gerencia_id INT NULL,
  beneficiario_legacy_id INT NULL,
  tipo_calculo ENUM('porcentaje','fijo','objetivos') NOT NULL DEFAULT 'fijo',
  valor DECIMAL(12,2) NOT NULL DEFAULT 0,
  valor_mant DECIMAL(12,2) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  legacy_iberlux_id INT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_com_reglas_scope (comercializadora_id, tarifa_id, activo),
  CONSTRAINT fk_mod_energia_com_reglas_carrier FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE SET NULL,
  CONSTRAINT fk_mod_energia_com_reglas_tarifa FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL,
  CONSTRAINT fk_mod_energia_com_reglas_gerencia FOREIGN KEY (beneficiario_gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
