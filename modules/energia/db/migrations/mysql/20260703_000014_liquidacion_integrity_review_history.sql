CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_revisiones (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  liquidacion_id INT NOT NULL,
  notes TEXT NOT NULL,
  preflight_snapshot_json JSON NULL,
  actor_user_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_liq_reviews_liquidacion (liquidacion_id),
  INDEX idx_mod_energia_liq_reviews_fecha (created_at),
  CONSTRAINT fk_mod_energia_liq_reviews_liquidacion FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
