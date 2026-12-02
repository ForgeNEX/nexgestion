ALTER TABLE `work_report_templates`
  ADD COLUMN `usage_scope` ENUM('planned','free') NOT NULL DEFAULT 'planned' AFTER `is_active`,
  ADD KEY `idx_wrt_usage_scope` (`usage_scope`, `is_active`);

ALTER TABLE `work_reports`
  MODIFY `client_id` INT UNSIGNED NULL,
  ADD COLUMN `report_kind` ENUM('planned','free') NOT NULL DEFAULT 'planned' AFTER `status`,
  ADD COLUMN `manual_destination` VARCHAR(180) NULL AFTER `report_kind`,
  ADD COLUMN `manual_contact` VARCHAR(180) NULL AFTER `manual_destination`,
  ADD COLUMN `manual_address` VARCHAR(255) NULL AFTER `manual_contact`,
  ADD COLUMN `origin_type` VARCHAR(40) NULL AFTER `manual_address`,
  ADD COLUMN `latitude` DECIMAL(10,7) NULL AFTER `origin_type`,
  ADD COLUMN `longitude` DECIMAL(10,7) NULL AFTER `latitude`,
  ADD COLUMN `travel_km` DECIMAL(10,2) NULL AFTER `longitude`,
  ADD KEY `idx_wr_kind_status_created` (`report_kind`, `status`, `created_at`);

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`, `usage_scope`)
SELECT * FROM (
  SELECT 'Parte libre · Intervención técnica', '[{"key":"motivo_intervencion","type":"text","label":"Motivo de la intervención","required":true,"placeholder":"Avería, solicitud, emergencia o trabajo encargado.","help":"Describe por qué se acudió.","depends_on":""},{"key":"activo_afectado","type":"text","label":"Equipo, sistema o elemento intervenido","required":true,"placeholder":"Equipo, instalación, software o activo.","help":"Identifica sobre qué se trabajó.","depends_on":""},{"key":"diagnostico","type":"text","label":"Diagnóstico o comprobaciones","required":true,"placeholder":"Pruebas realizadas y causa detectada.","help":"Deja trazabilidad técnica.","depends_on":""},{"key":"trabajo_realizado","type":"text","label":"Trabajo realizado","required":true,"placeholder":"Reparación, configuración, instalación o ajuste.","help":"Explica la actuación ejecutada.","depends_on":""},{"key":"material_utilizado","type":"check","label":"Se utilizaron materiales o repuestos","required":false,"placeholder":"","help":"Marca si se consumió o compró material.","depends_on":""},{"key":"detalle_material","type":"text","label":"Material utilizado","required":false,"placeholder":"Referencia, cantidad y procedencia.","help":"Relaciona el material usado.","depends_on":"material_utilizado"},{"key":"resultado_final","type":"text","label":"Resultado y próximos pasos","required":true,"placeholder":"Resuelto, pendiente, escalado o requiere seguimiento.","help":"Indica cómo queda la intervención.","depends_on":""},{"key":"evidencias","type":"photo","label":"Fotos o evidencias","required":false,"placeholder":"","help":"Adjunta fotos del problema o resultado.","depends_on":""}]', 1, 'free'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'Parte libre · Intervención técnica');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`, `usage_scope`)
SELECT * FROM (
  SELECT 'Parte libre · Logística y desplazamiento', '[{"key":"tipo_operacion","type":"text","label":"Operación realizada","required":true,"placeholder":"Traslado, recogida, entrega, compra o apoyo logístico.","help":"Clasifica la operación.","depends_on":""},{"key":"origen_carga","type":"text","label":"Origen","required":true,"placeholder":"Lugar de salida o recogida.","help":"Indica desde dónde se inició la operación.","depends_on":""},{"key":"destino_carga","type":"text","label":"Destino o entrega","required":true,"placeholder":"Lugar de entrega, instalación o destino final.","help":"Indica dónde terminó la operación.","depends_on":""},{"key":"material_transportado","type":"text","label":"Material, equipo o compra","required":true,"placeholder":"Descripción y cantidades.","help":"Relaciona lo trasladado o adquirido.","depends_on":""},{"key":"incidencias_logisticas","type":"text","label":"Incidencias y resultado","required":false,"placeholder":"Daños, esperas, faltantes o conformidad de entrega.","help":"Documenta cualquier incidencia.","depends_on":""},{"key":"justificante","type":"doc","label":"Albarán, ticket o justificante","required":false,"placeholder":"","help":"Adjunta evidencia documental si la hay.","depends_on":""}]', 1, 'free'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'Parte libre · Logística y desplazamiento');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`, `usage_scope`)
SELECT * FROM (
  SELECT 'Parte libre · Visita y revisión', '[{"key":"objeto_revision","type":"text","label":"Objeto de la visita o revisión","required":true,"placeholder":"Instalación, zona, equipo o servicio revisado.","help":"Identifica qué se ha revisado.","depends_on":""},{"key":"motivo_revision","type":"text","label":"Motivo de la visita","required":true,"placeholder":"Revisión periódica, aviso, comprobación o seguimiento.","help":"Explica el origen de la visita.","depends_on":""},{"key":"comprobaciones","type":"text","label":"Comprobaciones realizadas","required":true,"placeholder":"Pruebas, inspecciones y mediciones.","help":"Detalla las verificaciones.","depends_on":""},{"key":"estado_detectado","type":"text","label":"Estado detectado","required":true,"placeholder":"Correcto, incidencia detectada, riesgo o necesidad de intervención.","help":"Indica el resultado de la revisión.","depends_on":""},{"key":"recomendaciones","type":"text","label":"Recomendaciones o siguiente acción","required":false,"placeholder":"Acciones preventivas, presupuesto o nueva visita.","help":"Propón los siguientes pasos.","depends_on":""},{"key":"evidencia_revision","type":"photo","label":"Evidencia de la revisión","required":false,"placeholder":"","help":"Adjunta fotos o capturas relevantes.","depends_on":""}]', 1, 'free'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'Parte libre · Visita y revisión');
