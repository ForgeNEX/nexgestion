ALTER TABLE mod_it_companion_alerts
    ADD COLUMN task_id INT UNSIGNED NULL AFTER incident_id;

ALTER TABLE mod_it_companion_alerts
    ADD KEY idx_it_companion_alert_task (task_id);

ALTER TABLE mod_it_companion_alerts
    ADD CONSTRAINT fk_it_companion_alert_task
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL;
