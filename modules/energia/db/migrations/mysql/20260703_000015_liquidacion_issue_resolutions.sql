CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_issue_resolutions (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  liquidacion_id INT NOT NULL,
  issue_code VARCHAR(120) NOT NULL,
  issue_scope ENUM('blocking','warning') NOT NULL DEFAULT 'warning',
  issue_label VARCHAR(255) NOT NULL,
  status ENUM('pendiente','resuelta','asumida') NOT NULL DEFAULT 'pendiente',
  notes TEXT NULL,
  resolved_by INT NULL,
  resolved_at DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_liq_issue_resolution (liquidacion_id, issue_code),
  INDEX idx_mod_energia_liq_issue_resolution_scope (issue_scope),
  CONSTRAINT fk_mod_energia_liq_issue_resolution_liquidacion FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
