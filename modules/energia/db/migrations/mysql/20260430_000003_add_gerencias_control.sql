ALTER TABLE mod_energia_gerencias
  ADD COLUMN tipo_pago ENUM('fijo','variable','mixto','por_objetivo') NOT NULL DEFAULT 'fijo',
  ADD COLUMN contratos_min INT NOT NULL DEFAULT 0,
  ADD COLUMN distribucion_json JSON NULL;

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_miembros (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  gerencia_id INT NOT NULL,
  user_id INT NOT NULL,
  rol ENUM('lider','miembro') NOT NULL DEFAULT 'miembro',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_ger_miembro (gerencia_id, user_id),
  INDEX idx_mod_energia_ger_miembro_gerencia (gerencia_id),
  INDEX idx_mod_energia_ger_miembro_user (user_id),
  CONSTRAINT fk_mod_energia_ger_miembro_gerencia FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_comercializadoras (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  gerencia_id INT NOT NULL,
  comercializadora_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mod_energia_ger_comercial (gerencia_id, comercializadora_id),
  INDEX idx_mod_energia_ger_comercial_gerencia (gerencia_id),
  INDEX idx_mod_energia_ger_comercial_comercial (comercializadora_id),
  CONSTRAINT fk_mod_energia_ger_comercial_gerencia FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_energia_ger_comercial_comercial FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
);
