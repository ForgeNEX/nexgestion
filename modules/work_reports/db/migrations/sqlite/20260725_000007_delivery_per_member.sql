-- SQLite no permite eliminar una UNIQUE inline: se reconstruye la tabla.
PRAGMA foreign_keys = OFF;
CREATE TABLE work_route_form_deliveries_next (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  form_assignment_id INTEGER NOT NULL,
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
  UNIQUE (form_assignment_id, submitted_by),
  FOREIGN KEY (form_assignment_id) REFERENCES work_route_form_assignments(id) ON DELETE CASCADE,
  FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);
INSERT INTO work_route_form_deliveries_next (id, form_assignment_id, submitted_by, status, outcome, outcome_note, data_json, returned_note, reviewed_by, reviewed_at, submitted_at, created_at, updated_at)
SELECT d.id, d.form_assignment_id, d.submitted_by, d.status, d.outcome, d.outcome_note, d.data_json, d.returned_note, d.reviewed_by, d.reviewed_at, d.submitted_at, d.created_at, d.updated_at
FROM work_route_form_deliveries d;
DROP TABLE work_route_form_deliveries;
ALTER TABLE work_route_form_deliveries_next RENAME TO work_route_form_deliveries;
CREATE INDEX IF NOT EXISTS idx_wrfd_status_updated ON work_route_form_deliveries (status, updated_at);
CREATE INDEX IF NOT EXISTS idx_wrfd_submitted_by ON work_route_form_deliveries (submitted_by);
PRAGMA foreign_keys = ON;
