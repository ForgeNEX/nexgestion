ALTER TABLE mod_it_companion_alerts ADD COLUMN incident_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_it_companion_alert_incident ON mod_it_companion_alerts(incident_id);
