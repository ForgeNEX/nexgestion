CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_ejecuciones (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  liquidacion_id INT NOT NULL,
  action_code VARCHAR(60) NOT NULL DEFAULT 'close_liquidacion',
  result_status ENUM('ok','blocked','error') NOT NULL DEFAULT 'ok',
  actor_user_id INT NULL,
  logic_version VARCHAR(80) NOT NULL DEFAULT 'energia-liquidaciones-v2-preflight-20260703',
  preflight_ok TINYINT(1) NOT NULL DEFAULT 1,
  preflight_snapshot_json JSON NULL,
  summary_snapshot_json JSON NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_liq_exec_liquidacion (liquidacion_id),
  INDEX idx_mod_energia_liq_exec_action_fecha (action_code, created_at),
  CONSTRAINT fk_mod_energia_liq_exec_liquidacion FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
