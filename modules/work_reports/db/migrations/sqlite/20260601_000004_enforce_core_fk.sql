CREATE INDEX IF NOT EXISTS idx_wr_client ON work_reports(client_id);
CREATE INDEX IF NOT EXISTS idx_wr_user ON work_reports(user_id);
CREATE INDEX IF NOT EXISTS idx_wr_template ON work_reports(template_id);
CREATE INDEX IF NOT EXISTS idx_wrf_report ON work_report_files(report_id);
CREATE INDEX IF NOT EXISTS idx_wrp_created_by ON work_route_plans(created_by);
CREATE INDEX IF NOT EXISTS idx_wrpp_client ON work_route_plan_points(client_id);
