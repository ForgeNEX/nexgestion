ALTER TABLE work_reports
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY template_id INT UNSIGNED NOT NULL,
    MODIFY client_id INT UNSIGNED NOT NULL,
    MODIFY user_id INT UNSIGNED NOT NULL,
    MODIFY plan_point_id INT UNSIGNED NULL;

ALTER TABLE work_reports
    ADD INDEX idx_wr_client (client_id),
    ADD INDEX idx_wr_user (user_id),
    ADD INDEX idx_wr_template (template_id);

ALTER TABLE work_reports
    ADD CONSTRAINT fk_wr_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_wr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_wr_template FOREIGN KEY (template_id) REFERENCES work_report_templates(id) ON DELETE RESTRICT;

ALTER TABLE work_report_files
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY report_id INT UNSIGNED NOT NULL;

ALTER TABLE work_report_files
    ADD INDEX idx_wrf_report (report_id);

ALTER TABLE work_report_files
    ADD CONSTRAINT fk_wrf_report FOREIGN KEY (report_id) REFERENCES work_reports(id) ON DELETE CASCADE;

ALTER TABLE work_route_plans
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY created_by INT UNSIGNED NOT NULL;

ALTER TABLE work_route_plans
    ADD INDEX idx_wrp_created_by (created_by);

ALTER TABLE work_route_plans
    ADD CONSTRAINT fk_wrp_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT;

ALTER TABLE work_route_plan_points
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY plan_id INT UNSIGNED NOT NULL,
    MODIFY client_id INT UNSIGNED NULL,
    MODIFY assignee_user_id INT UNSIGNED NULL,
    MODIFY completed_by INT UNSIGNED NULL;

ALTER TABLE work_route_plan_points
    ADD INDEX idx_wrpp_client (client_id);

ALTER TABLE work_route_plan_points
    ADD CONSTRAINT fk_wrpp_plan FOREIGN KEY (plan_id) REFERENCES work_route_plans(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_wrpp_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_wrpp_assignee FOREIGN KEY (assignee_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_wrpp_completed_by FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL;
