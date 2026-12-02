PRAGMA foreign_keys=OFF;

CREATE TABLE work_route_plans_next (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  plan_date DATE NOT NULL,
  title VARCHAR(160) NOT NULL,
  notes TEXT NULL,
  status TEXT NOT NULL DEFAULT 'draft',
  execution_outcome TEXT NULL,
  created_by INTEGER NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
);

INSERT INTO work_route_plans_next (id, plan_date, title, notes, status, execution_outcome, created_by, created_at, updated_at)
SELECT id, plan_date, title, notes, status, execution_outcome, created_by, created_at, updated_at
FROM work_route_plans;

DROP TABLE work_route_plans;
ALTER TABLE work_route_plans_next RENAME TO work_route_plans;
CREATE INDEX IF NOT EXISTS idx_wrp_date_status ON work_route_plans (plan_date, status);

PRAGMA foreign_keys=ON;
