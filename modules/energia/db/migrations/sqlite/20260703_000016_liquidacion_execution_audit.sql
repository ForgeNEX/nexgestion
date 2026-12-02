CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_ejecuciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  action_code TEXT NOT NULL DEFAULT 'close_liquidacion',
  result_status TEXT NOT NULL DEFAULT 'ok',
  actor_user_id INTEGER DEFAULT NULL,
  logic_version TEXT NOT NULL DEFAULT 'energia-liquidaciones-v2-preflight-20260703',
  preflight_ok INTEGER NOT NULL DEFAULT 1,
  preflight_snapshot_json TEXT DEFAULT NULL,
  summary_snapshot_json TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_exec_liquidacion ON mod_energia_liquidacion_ejecuciones(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_exec_action_fecha ON mod_energia_liquidacion_ejecuciones(action_code, created_at);
