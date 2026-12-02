ALTER TABLE mod_it_companion_alerts
    ADD COLUMN incident_id INT UNSIGNED NULL AFTER details_json;

ALTER TABLE mod_it_companion_alerts
    ADD KEY idx_it_companion_alert_incident (incident_id);

ALTER TABLE mod_it_companion_alerts
    ADD CONSTRAINT fk_it_companion_alert_incident
    FOREIGN KEY (incident_id) REFERENCES mod_it_incidents(id) ON DELETE SET NULL;
