ALTER TABLE work_report_templates ADD COLUMN usage_scope TEXT NOT NULL DEFAULT 'planned';
CREATE INDEX IF NOT EXISTS idx_wrt_usage_scope ON work_report_templates (usage_scope, is_active);

PRAGMA foreign_keys = OFF;
CREATE TABLE work_reports_next (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  template_id INTEGER NOT NULL,
  client_id INTEGER NULL,
  user_id INTEGER NOT NULL,
  plan_point_id INTEGER NULL,
  arrival_time DATETIME NULL,
  departure_time DATETIME NULL,
  break_minutes INTEGER DEFAULT 0,
  destinations_json TEXT NULL,
  data_json TEXT NULL,
  status VARCHAR(50) DEFAULT 'pending',
  report_kind TEXT NOT NULL DEFAULT 'planned',
  manual_destination VARCHAR(180) NULL,
  manual_contact VARCHAR(180) NULL,
  manual_address VARCHAR(255) NULL,
  origin_type VARCHAR(40) NULL,
  latitude REAL NULL,
  longitude REAL NULL,
  travel_km REAL NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (template_id) REFERENCES work_report_templates(id) ON DELETE RESTRICT,
  FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);
INSERT INTO work_reports_next (id, template_id, client_id, user_id, plan_point_id, arrival_time, departure_time, break_minutes, destinations_json, data_json, status, created_at)
SELECT id, template_id, client_id, user_id, plan_point_id, arrival_time, departure_time, break_minutes, destinations_json, data_json, status, created_at
FROM work_reports;
DROP TABLE work_reports;
ALTER TABLE work_reports_next RENAME TO work_reports;
CREATE INDEX IF NOT EXISTS idx_wr_kind_status_created ON work_reports (report_kind, status, created_at);
PRAGMA foreign_keys = ON;

INSERT INTO work_report_templates (name, structure_json, is_active, usage_scope)
SELECT 'Parte libre · Intervención técnica', '[{"key":"motivo_intervencion","type":"text","label":"Motivo de la intervención","required":true,"placeholder":"Avería, solicitud, emergencia o trabajo encargado.","help":"Describe por qué se acudió.","depends_on":""},{"key":"activo_afectado","type":"text","label":"Equipo, sistema o elemento intervenido","required":true,"placeholder":"Equipo, instalación, software o activo.","help":"Identifica sobre qué se trabajó.","depends_on":""},{"key":"diagnostico","type":"text","label":"Diagnóstico o comprobaciones","required":true,"placeholder":"Pruebas realizadas y causa detectada.","help":"Deja trazabilidad técnica.","depends_on":""},{"key":"trabajo_realizado","type":"text","label":"Trabajo realizado","required":true,"placeholder":"Reparación, configuración, instalación o ajuste.","help":"Explica la actuación ejecutada.","depends_on":""},{"key":"resultado_final","type":"text","label":"Resultado y próximos pasos","required":true,"placeholder":"Resuelto, pendiente, escalado o requiere seguimiento.","help":"Indica cómo queda la intervención.","depends_on":""}]', 1, 'free'
WHERE NOT EXISTS (SELECT 1 FROM work_report_templates WHERE name = 'Parte libre · Intervención técnica');
INSERT INTO work_report_templates (name, structure_json, is_active, usage_scope)
SELECT 'Parte libre · Logística y desplazamiento', '[{"key":"tipo_operacion","type":"text","label":"Operación realizada","required":true,"placeholder":"Traslado, recogida, entrega, compra o apoyo logístico.","help":"Clasifica la operación.","depends_on":""},{"key":"origen_carga","type":"text","label":"Origen","required":true,"placeholder":"Lugar de salida o recogida.","help":"Indica desde dónde se inició la operación.","depends_on":""},{"key":"destino_carga","type":"text","label":"Destino o entrega","required":true,"placeholder":"Lugar de entrega, instalación o destino final.","help":"Indica dónde terminó la operación.","depends_on":""},{"key":"material_transportado","type":"text","label":"Material, equipo o compra","required":true,"placeholder":"Descripción y cantidades.","help":"Relaciona lo trasladado o adquirido.","depends_on":""}]', 1, 'free'
WHERE NOT EXISTS (SELECT 1 FROM work_report_templates WHERE name = 'Parte libre · Logística y desplazamiento');
INSERT INTO work_report_templates (name, structure_json, is_active, usage_scope)
SELECT 'Parte libre · Visita y revisión', '[{"key":"objeto_revision","type":"text","label":"Objeto de la visita o revisión","required":true,"placeholder":"Instalación, zona, equipo o servicio revisado.","help":"Identifica qué se ha revisado.","depends_on":""},{"key":"motivo_revision","type":"text","label":"Motivo de la visita","required":true,"placeholder":"Revisión periódica, aviso, comprobación o seguimiento.","help":"Explica el origen de la visita.","depends_on":""},{"key":"comprobaciones","type":"text","label":"Comprobaciones realizadas","required":true,"placeholder":"Pruebas, inspecciones y mediciones.","help":"Detalla las verificaciones.","depends_on":""},{"key":"estado_detectado","type":"text","label":"Estado detectado","required":true,"placeholder":"Correcto, incidencia detectada, riesgo o necesidad de intervención.","help":"Indica el resultado de la revisión.","depends_on":""}]', 1, 'free'
WHERE NOT EXISTS (SELECT 1 FROM work_report_templates WHERE name = 'Parte libre · Visita y revisión');
