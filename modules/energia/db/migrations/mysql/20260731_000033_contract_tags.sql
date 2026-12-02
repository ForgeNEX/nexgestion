CREATE TABLE IF NOT EXISTS mod_energia_etiquetas (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  color VARCHAR(20) NOT NULL DEFAULT '#6366f1',
  activa TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_etiquetas_nombre (nombre),
  INDEX idx_mod_energia_etiquetas_activa (activa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_energia_contrato_etiquetas (
  contrato_id BIGINT NOT NULL,
  etiqueta_id BIGINT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (contrato_id, etiqueta_id),
  INDEX idx_mod_energia_contrato_etiquetas_etiqueta (etiqueta_id),
  CONSTRAINT fk_mod_energia_contrato_etiquetas_contrato FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_energia_contrato_etiquetas_etiqueta FOREIGN KEY (etiqueta_id) REFERENCES mod_energia_etiquetas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
