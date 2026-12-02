ALTER TABLE work_reports ADD COLUMN review_note TEXT NULL;
ALTER TABLE work_reports ADD COLUMN reviewed_by INTEGER NULL;
ALTER TABLE work_reports ADD COLUMN reviewed_at DATETIME NULL;
CREATE INDEX IF NOT EXISTS idx_wr_review ON work_reports (report_kind, status, reviewed_at);
