CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_issue_resolutions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  issue_code TEXT NOT NULL,
  issue_scope TEXT NOT NULL DEFAULT 'warning',
  issue_label TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'pendiente',
  notes TEXT DEFAULT NULL,
  resolved_by INTEGER DEFAULT NULL,
  resolved_at TEXT DEFAULT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_energia_liq_issue_resolution ON mod_energia_liquidacion_issue_resolutions(liquidacion_id, issue_code);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_issue_resolution_scope ON mod_energia_liquidacion_issue_resolutions(issue_scope);
