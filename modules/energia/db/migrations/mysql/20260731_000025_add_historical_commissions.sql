-- Preserva el detalle fuente de contratos_comisiones de Iberlux sin convertirlo en una liquidación recalculada.
CREATE TABLE IF NOT EXISTS mod_energia_comisiones_historicas (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  contrato_id BIGINT NOT NULL,
  legacy_comision_id BIGINT NULL,
  legacy_periodo_id BIGINT NULL,
  beneficiario_tipo VARCHAR(32) NOT NULL,
  beneficiario_legacy_id BIGINT NULL,
  beneficiario_label VARCHAR(180) NULL,
  importe_comision DECIMAL(12,2) NOT NULL DEFAULT 0,
  es_pagado TINYINT(1) NOT NULL DEFAULT 0,
  regla_legacy_id BIGINT NULL,
  calculo_detalle_json JSON NULL,
  legacy_created_at DATETIME NULL,
  imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_com_hist_legacy (legacy_comision_id),
  INDEX idx_mod_energia_com_hist_contrato (contrato_id),
  INDEX idx_mod_energia_com_hist_periodo (legacy_periodo_id),
  INDEX idx_mod_energia_com_hist_pagada (es_pagado),
  CONSTRAINT fk_mod_energia_com_hist_contrato FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
