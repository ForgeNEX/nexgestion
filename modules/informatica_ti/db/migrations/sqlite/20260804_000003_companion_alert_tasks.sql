ALTER TABLE mod_it_companion_alerts ADD COLUMN task_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_it_companion_alert_task ON mod_it_companion_alerts(task_id);
