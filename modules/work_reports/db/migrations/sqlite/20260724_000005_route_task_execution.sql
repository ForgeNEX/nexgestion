ALTER TABLE work_route_plans ADD COLUMN status TEXT NOT NULL DEFAULT 'draft';
ALTER TABLE work_route_plans ADD COLUMN execution_outcome TEXT NULL;
CREATE INDEX IF NOT EXISTS idx_wrp_date_status ON work_route_plans (plan_date, status);

CREATE TABLE IF NOT EXISTS work_route_plan_members (
  plan_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (plan_id, user_id),
  FOREIGN KEY (plan_id) REFERENCES work_route_plans(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_wrpm_user_plan ON work_route_plan_members (user_id, plan_id);

CREATE TABLE IF NOT EXISTS work_route_form_assignments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  plan_id INTEGER NOT NULL,
  point_id INTEGER NULL,
  template_id INTEGER NOT NULL,
  scope TEXT NOT NULL DEFAULT 'task' CHECK (scope IN ('task','point')),
  required INTEGER NOT NULL DEFAULT 1,
  template_name_snapshot TEXT NOT NULL,
  structure_json_snapshot TEXT NOT NULL,
  created_by INTEGER NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (plan_id) REFERENCES work_route_plans(id) ON DELETE CASCADE,
  FOREIGN KEY (point_id) REFERENCES work_route_plan_points(id) ON DELETE CASCADE,
  FOREIGN KEY (template_id) REFERENCES work_report_templates(id) ON DELETE RESTRICT,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_wrfa_plan_scope ON work_route_form_assignments (plan_id, scope);
CREATE INDEX IF NOT EXISTS idx_wrfa_point ON work_route_form_assignments (point_id);

CREATE TABLE IF NOT EXISTS work_route_form_deliveries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  form_assignment_id INTEGER NOT NULL UNIQUE,
  submitted_by INTEGER NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','submitted','returned','approved')),
  outcome TEXT NULL CHECK (outcome IN ('completed','follow_up','blocked','rescheduled','cancelled')),
  outcome_note TEXT NULL,
  data_json TEXT NULL,
  returned_note TEXT NULL,
  reviewed_by INTEGER NULL,
  reviewed_at DATETIME NULL,
  submitted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (form_assignment_id) REFERENCES work_route_form_assignments(id) ON DELETE CASCADE,
  FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_wrfd_status_updated ON work_route_form_deliveries (status, updated_at);
CREATE INDEX IF NOT EXISTS idx_wrfd_submitted_by ON work_route_form_deliveries (submitted_by);
