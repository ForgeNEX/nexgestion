CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_revisiones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  notes TEXT NOT NULL,
  preflight_snapshot_json TEXT DEFAULT NULL,
  actor_user_id INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_reviews_liquidacion ON mod_energia_liquidacion_revisiones(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_reviews_fecha ON mod_energia_liquidacion_revisiones(created_at);
