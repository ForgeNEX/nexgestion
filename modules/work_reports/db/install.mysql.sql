CREATE TABLE IF NOT EXISTS `work_report_templates` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `structure_json` TEXT NOT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `usage_scope` ENUM('planned','free') NOT NULL DEFAULT 'planned',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `work_report_templates`
  MODIFY `id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

CREATE TABLE IF NOT EXISTS `work_reports` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `template_id` INT UNSIGNED NOT NULL,
  `client_id` INT UNSIGNED NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `plan_point_id` INT UNSIGNED NULL,
  `arrival_time` DATETIME NULL,
  `departure_time` DATETIME NULL,
  `break_minutes` INT DEFAULT 0,
  `destinations_json` LONGTEXT NULL,
  `data_json` TEXT NULL,
  `status` ENUM('pending', 'submitted', 'returned', 'approved') DEFAULT 'pending',
  `report_kind` ENUM('planned','free') NOT NULL DEFAULT 'planned',
  `manual_destination` VARCHAR(180) NULL,
  `manual_contact` VARCHAR(180) NULL,
  `manual_address` VARCHAR(255) NULL,
  `origin_type` VARCHAR(40) NULL,
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  `travel_km` DECIMAL(10,2) NULL,
  `review_note` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_wr_client` (`client_id`),
  KEY `idx_wr_user` (`user_id`),
  KEY `idx_wr_template` (`template_id`),
  KEY `idx_wr_review` (`report_kind`, `status`, `reviewed_at`),
  CONSTRAINT `fk_wr_client` FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_wr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_wr_template` FOREIGN KEY (`template_id`) REFERENCES `work_report_templates`(`id`) ON DELETE RESTRICT
  ,CONSTRAINT `fk_wr_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `work_report_files` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `report_id` INT UNSIGNED NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(50) NOT NULL,
  `label` VARCHAR(100) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_wrf_report` (`report_id`),
  CONSTRAINT `fk_wrf_report` FOREIGN KEY (`report_id`) REFERENCES `work_reports`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `work_route_plans` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_date` DATE NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `notes` TEXT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_work_route_plans_date` (`plan_date`),
  KEY `idx_wrp_created_by` (`created_by`),
  CONSTRAINT `fk_wrp_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `work_route_plans`
  MODIFY `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY `created_by` INT UNSIGNED NOT NULL;

CREATE TABLE IF NOT EXISTS `work_route_plan_points` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_id` INT UNSIGNED NOT NULL,
  `client_id` INT UNSIGNED NULL,
  `title` VARCHAR(180) NOT NULL,
  `address` VARCHAR(255) NULL,
  `lat` DECIMAL(10,7) NOT NULL,
  `lng` DECIMAL(10,7) NOT NULL,
  `priority` ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  `status` ENUM('pending','assigned','in_progress','completed','blocked') NOT NULL DEFAULT 'pending',
  `assignee_user_id` INT UNSIGNED NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `marker_icon` VARCHAR(40) NULL,
  `marker_color` VARCHAR(7) NULL,
  `completed_at` DATETIME NULL,
  `completed_by` INT UNSIGNED NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_wrpp_plan` (`plan_id`),
  KEY `idx_wrpp_status` (`status`),
  KEY `idx_wrpp_assignee` (`assignee_user_id`),
  KEY `idx_wrpp_client` (`client_id`),
  CONSTRAINT `fk_wrpp_plan` FOREIGN KEY (`plan_id`) REFERENCES `work_route_plans`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wrpp_client` FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wrpp_assignee` FOREIGN KEY (`assignee_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wrpp_completed_by` FOREIGN KEY (`completed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `work_route_plan_points`
  MODIFY `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY `plan_id` INT UNSIGNED NOT NULL,
  MODIFY `client_id` INT UNSIGNED NULL,
  MODIFY `assignee_user_id` INT UNSIGNED NULL,
  MODIFY `completed_by` INT UNSIGNED NULL;

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`)
SELECT * FROM (
  SELECT 'SAT · Mantenimiento Preventivo y Correctivo',
  '[{"key":"equipo_tipo_modelo","type":"text","label":"Equipo o activo a intervenir","required":true,"placeholder":"Tipo de equipo, modelo o familia.","help":"Indica con claridad sobre que maquina se trabaja.","depends_on":""},{"key":"equipo_identificador","type":"text","label":"Identificador unico del equipo","required":true,"placeholder":"Numero de serie, matricula, codigo de barras...","help":"Permite trazar la intervencion sobre el activo concreto.","depends_on":""},{"key":"garantia_contrato","type":"text","label":"Estado de garantia o contrato","required":false,"placeholder":"En garantia, fuera de garantia, contrato activo...","help":"Aclara la cobertura del servicio.","depends_on":""},{"key":"lecturas_equipo","type":"text","label":"Lecturas del equipo","required":false,"placeholder":"Horas, kilometros, copias, ciclos...","help":"Anota los contadores disponibles.","depends_on":""},{"key":"motivo_aviso","type":"text","label":"Motivo del aviso o sintoma inicial","required":true,"placeholder":"Que comunica el cliente y que se observa al llegar.","help":"Resume el origen de la visita.","depends_on":""},{"key":"tipo_intervencion","type":"text","label":"Tipo de intervencion","required":true,"placeholder":"Preventivo, correctivo, instalacion, presupuesto...","help":"Clasifica el trabajo realizado.","depends_on":""},{"key":"diagnostico_tecnico","type":"text","label":"Diagnostico tecnico","required":true,"placeholder":"Causa detectada, averia encontrada y comprobaciones.","help":"Detalla la causa raiz y el diagnostico final.","depends_on":""},{"key":"trabajo_realizado","type":"text","label":"Trabajo realizado","required":true,"placeholder":"Reparacion, limpieza, configuracion, ajuste, soldadura...","help":"Explica paso a paso la actuacion del tecnico.","depends_on":""},{"key":"estado_final_equipo","type":"text","label":"Estado final del equipo","required":true,"placeholder":"Operativo, pendiente de piezas, inoperativo...","help":"Indica como queda el activo al cerrar la visita.","depends_on":""},{"key":"se_han_consumido_repuestos","type":"check","label":"Se han consumido repuestos o consumibles","required":false,"placeholder":"","help":"Marca si se usaron piezas, material o consumibles.","depends_on":""},{"key":"detalle_repuestos","type":"text","label":"Detalle de repuestos y consumibles","required":false,"placeholder":"Codigo, descripcion, cantidad y coste estimado.","help":"Lista el material usado durante la intervencion.","depends_on":"se_han_consumido_repuestos"},{"key":"tecnico_compro_material","type":"check","label":"El tecnico compro material o equipo durante la visita","required":false,"placeholder":"","help":"Activa el bloque de compras imprevistas.","depends_on":""},{"key":"detalle_compra_material","type":"text","label":"Detalle de material o equipo comprado","required":false,"placeholder":"Proveedor, articulo, cantidad e importe.","help":"Indica que tuvo que comprar el tecnico in situ.","depends_on":"tecnico_compro_material"},{"key":"justificante_compra","type":"doc","label":"Justificante de compra","required":false,"placeholder":"","help":"Adjunta ticket, factura o albaran de la compra.","depends_on":"tecnico_compro_material"},{"key":"hubo_horas_extra","type":"check","label":"Hubo horas extra","required":false,"placeholder":"","help":"Marca si la visita genero tiempo fuera de jornada.","depends_on":""},{"key":"detalle_horas_extra","type":"text","label":"Detalle de horas extra","required":false,"placeholder":"Motivo, tramo horario y aprobacion.","help":"Explica por que se hicieron horas extra.","depends_on":"hubo_horas_extra"},{"key":"hubo_desplazamiento_ampliado","type":"check","label":"Hubo desplazamiento ampliado","required":false,"placeholder":"","help":"Marca si el trayecto fue excepcional.","depends_on":""},{"key":"detalle_desplazamiento","type":"text","label":"Detalle de desplazamiento","required":false,"placeholder":"Kilometros, peajes, tiempo de viaje...","help":"Documenta el desplazamiento adicional.","depends_on":"hubo_desplazamiento_ampliado"},{"key":"fotos_antes","type":"photo","label":"Fotos antes de intervenir","required":false,"placeholder":"","help":"Evidencia visual previa al trabajo.","depends_on":""},{"key":"fotos_despues","type":"photo","label":"Fotos al finalizar","required":false,"placeholder":"","help":"Evidencia visual del resultado final.","depends_on":""},{"key":"firma_tecnico_cliente","type":"doc","label":"Firma o conformidad del cliente","required":false,"placeholder":"","help":"Adjunta documento o evidencia firmada.","depends_on":""},{"key":"observaciones_finales","type":"text","label":"Observaciones finales y recomendaciones","required":false,"placeholder":"Comentarios del cliente o proxima accion sugerida.","help":"Cierra el parte con contexto adicional.","depends_on":""}]',
  1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'SAT · Mantenimiento Preventivo y Correctivo');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`)
SELECT * FROM (
  SELECT 'SAT · Soporte Tecnico en Cliente',
  '[{"key":"servicio_solicitado","type":"text","label":"Servicio solicitado","required":true,"placeholder":"Incidencia, soporte, configuracion, formacion...","help":"Resume el motivo de la visita tecnica.","depends_on":""},{"key":"equipo_afectado","type":"text","label":"Equipo, sistema o software afectado","required":true,"placeholder":"Puesto, impresora, red, servidor, PLC...","help":"Identifica sobre que elemento se trabaja.","depends_on":""},{"key":"usuario_contacto","type":"text","label":"Persona de contacto en cliente","required":false,"placeholder":"Nombre y cargo del interlocutor.","help":"Deja trazado quien atiende al tecnico.","depends_on":""},{"key":"prioridad_servicio","type":"text","label":"Prioridad del servicio","required":false,"placeholder":"Urgente, alta, media, baja.","help":"Clasifica el nivel de urgencia recibido.","depends_on":""},{"key":"sintoma_inicial","type":"text","label":"Sintoma inicial reportado","required":true,"placeholder":"Descripcion de la incidencia tal como llega al tecnico.","help":"Anota el problema comunicado por el cliente.","depends_on":""},{"key":"diagnostico_soporte","type":"text","label":"Diagnostico del soporte","required":true,"placeholder":"Pruebas realizadas, causa localizada, impacto.","help":"Detalla el analisis tecnico efectuado.","depends_on":""},{"key":"acciones_ejecutadas","type":"text","label":"Acciones ejecutadas","required":true,"placeholder":"Reconfiguracion, cambio de pieza, ajuste, limpieza, reinstalacion...","help":"Explica la solucion aplicada.","depends_on":""},{"key":"resultado_servicio","type":"text","label":"Resultado del servicio","required":true,"placeholder":"Resuelto, pendiente, escalado, requiere segunda visita...","help":"Indica el estado final del caso.","depends_on":""},{"key":"se_han_consumido_repuestos","type":"check","label":"Se han consumido repuestos o consumibles","required":false,"placeholder":"","help":"Marca si se usaron materiales o piezas.","depends_on":""},{"key":"detalle_repuestos","type":"text","label":"Detalle de repuestos y consumibles","required":false,"placeholder":"Articulo, cantidad, referencia y coste.","help":"Describe el material consumido.","depends_on":"se_han_consumido_repuestos"},{"key":"tecnico_compro_material","type":"check","label":"El tecnico compro material o equipo durante la visita","required":false,"placeholder":"","help":"Activa el bloque de compra in situ.","depends_on":""},{"key":"detalle_compra_material","type":"text","label":"Detalle de la compra realizada","required":false,"placeholder":"Proveedor, articulo, cantidad, importe.","help":"Indica que compro el tecnico para poder cerrar la incidencia.","depends_on":"tecnico_compro_material"},{"key":"justificante_compra","type":"doc","label":"Ticket o factura de la compra","required":false,"placeholder":"","help":"Adjunta el justificante economico.","depends_on":"tecnico_compro_material"},{"key":"hubo_horas_extra","type":"check","label":"Hubo horas extra","required":false,"placeholder":"","help":"Marca si la incidencia se atendio fuera de horario.","depends_on":""},{"key":"detalle_horas_extra","type":"text","label":"Detalle de horas extra","required":false,"placeholder":"Franja horaria, aprobacion y motivo.","help":"Documenta el esfuerzo extraordinario.","depends_on":"hubo_horas_extra"},{"key":"capturas_o_fotos","type":"photo","label":"Capturas o fotos de evidencia","required":false,"placeholder":"","help":"Adjunta evidencia visual del problema o solucion.","depends_on":""},{"key":"documentacion_entregada","type":"doc","label":"Documentacion entregada","required":false,"placeholder":"","help":"Manual, acta, informe o export adjunto.","depends_on":""},{"key":"observaciones_cliente","type":"text","label":"Observaciones del cliente y cierre","required":false,"placeholder":"Conformidad, siguientes pasos, recomendaciones.","help":"Usa este campo para el cierre final.","depends_on":""}]',
  1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'SAT · Soporte Tecnico en Cliente');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`)
SELECT * FROM (
  SELECT 'SAT · Montaje e Instalacion de Equipamiento',
  '[{"key":"equipo_instalado","type":"text","label":"Equipo o sistema a instalar","required":true,"placeholder":"Descripcion comercial y modelo del equipamiento.","help":"Identifica claramente el montaje realizado.","depends_on":""},{"key":"identificador_equipo","type":"text","label":"Numero de serie o identificador","required":false,"placeholder":"Serie, codigo interno o activo asociado.","help":"Permite trazar el material instalado.","depends_on":""},{"key":"ubicacion_instalacion","type":"text","label":"Ubicacion de instalacion","required":true,"placeholder":"Sala, linea, planta, puesto o area exacta.","help":"Indica donde se monta el equipo.","depends_on":""},{"key":"alcance_montaje","type":"text","label":"Alcance del montaje","required":true,"placeholder":"Montaje, conexion, puesta en marcha, formacion...","help":"Describe el alcance pactado de la visita.","depends_on":""},{"key":"preparacion_previas","type":"text","label":"Comprobaciones previas","required":false,"placeholder":"Tomas, red, anclajes, espacio, seguridad...","help":"Resume las validaciones antes de montar.","depends_on":""},{"key":"trabajo_realizado","type":"text","label":"Trabajo realizado","required":true,"placeholder":"Montaje mecanico, cableado, parametrizacion, pruebas...","help":"Explica con detalle la instalacion ejecutada.","depends_on":""},{"key":"material_aportado","type":"text","label":"Material aportado por el tecnico","required":false,"placeholder":"Equipos, accesorios, tornilleria, consumibles.","help":"Lista el material movilizado para el montaje.","depends_on":""},{"key":"se_han_consumido_repuestos","type":"check","label":"Se han consumido piezas o consumibles adicionales","required":false,"placeholder":"","help":"Marca si el montaje exigio material no previsto.","depends_on":""},{"key":"detalle_repuestos","type":"text","label":"Detalle de piezas o consumibles adicionales","required":false,"placeholder":"Articulo, cantidad, referencia y uso.","help":"Documenta el material extra usado en instalacion.","depends_on":"se_han_consumido_repuestos"},{"key":"tecnico_compro_material","type":"check","label":"El tecnico compro material o equipo adicional","required":false,"placeholder":"","help":"Activa el bloque para compras no previstas.","depends_on":""},{"key":"detalle_compra_material","type":"text","label":"Detalle de la compra adicional","required":false,"placeholder":"Proveedor, articulo, cantidad, importe.","help":"Explica la compra realizada durante el montaje.","depends_on":"tecnico_compro_material"},{"key":"justificante_compra","type":"doc","label":"Justificante de compra","required":false,"placeholder":"","help":"Adjunta ticket o factura del material comprado.","depends_on":"tecnico_compro_material"},{"key":"resultado_puesta_en_marcha","type":"text","label":"Resultado de la puesta en marcha","required":true,"placeholder":"Operativo, pendiente de ajustes, pendiente de material...","help":"Indica como queda la instalacion al cerrar.","depends_on":""},{"key":"hubo_horas_extra","type":"check","label":"Hubo horas extra","required":false,"placeholder":"","help":"Marca si el montaje se alargo fuera de horario.","depends_on":""},{"key":"detalle_horas_extra","type":"text","label":"Detalle de horas extra","required":false,"placeholder":"Motivo, horario y aprobacion.","help":"Justifica el exceso de jornada.","depends_on":"hubo_horas_extra"},{"key":"fotos_montaje","type":"photo","label":"Fotos del montaje e instalacion","required":false,"placeholder":"","help":"Adjunta imagenes del proceso y del resultado.","depends_on":""},{"key":"documentacion_entregada","type":"doc","label":"Documentacion entregada al cliente","required":false,"placeholder":"","help":"Manual, certificacion, esquema o acta.","depends_on":""},{"key":"observaciones_finales","type":"text","label":"Observaciones finales","required":false,"placeholder":"Formacion dada, incidencias, tareas pendientes.","help":"Completa el cierre de la instalacion.","depends_on":""}]',
  1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'SAT · Montaje e Instalacion de Equipamiento');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`)
SELECT * FROM (
  SELECT 'SAT · Visita Tecnica de Diagnostico y Presupuesto',
  '[{"key":"activo_a_revisar","type":"text","label":"Equipo o instalacion a revisar","required":true,"placeholder":"Activo, sistema o area afectada.","help":"Identifica el objeto de la visita tecnica.","depends_on":""},{"key":"contacto_cliente","type":"text","label":"Contacto presente en la visita","required":false,"placeholder":"Nombre y cargo.","help":"Deja constancia del interlocutor del cliente.","depends_on":""},{"key":"descripcion_necesidad","type":"text","label":"Necesidad o incidencia planteada","required":true,"placeholder":"Que solicita el cliente o que problema presenta.","help":"Recoge el contexto previo de la visita.","depends_on":""},{"key":"inspeccion_realizada","type":"text","label":"Inspeccion y comprobaciones realizadas","required":true,"placeholder":"Mediciones, pruebas, revision visual, chequeos...","help":"Describe como se hizo el diagnostico.","depends_on":""},{"key":"diagnostico_preliminar","type":"text","label":"Diagnostico preliminar","required":true,"placeholder":"Causa probable, riesgos, limitaciones, piezas afectadas...","help":"Resume la conclusion tecnica de la visita.","depends_on":""},{"key":"propuesta_intervencion","type":"text","label":"Propuesta de intervencion","required":true,"placeholder":"Reparacion, sustitucion, mejora, mantenimiento...","help":"Indica la accion recomendada al cliente.","depends_on":""},{"key":"necesita_presupuesto_formal","type":"check","label":"Requiere presupuesto formal","required":false,"placeholder":"","help":"Marca si la visita debe derivar en presupuesto.","depends_on":""},{"key":"detalle_presupuesto","type":"text","label":"Alcance para presupuesto","required":false,"placeholder":"Lineas estimadas, trabajos, materiales, tiempos.","help":"Deja preparado el alcance para oficina tecnica.","depends_on":"necesita_presupuesto_formal"},{"key":"riesgos_detectados","type":"text","label":"Riesgos o bloqueos detectados","required":false,"placeholder":"Seguridad, accesos, permisos, piezas no disponibles...","help":"Anota cualquier condicion que afecte al trabajo futuro.","depends_on":""},{"key":"requiere_segunda_visita","type":"check","label":"Requiere segunda visita","required":false,"placeholder":"","help":"Marca si no se pudo cerrar el analisis en una sola visita.","depends_on":""},{"key":"motivo_segunda_visita","type":"text","label":"Motivo de la segunda visita","required":false,"placeholder":"Pruebas pendientes, acceso parcial, material a preparar...","help":"Justifica la necesidad de volver.","depends_on":"requiere_segunda_visita"},{"key":"evidencia_visual","type":"photo","label":"Fotos o evidencia visual","required":false,"placeholder":"","help":"Adjunta imagenes del estado observado.","depends_on":""},{"key":"anexos_tecnicos","type":"doc","label":"Anexos tecnicos","required":false,"placeholder":"","help":"Croquis, informe, mediciones o presupuesto preliminar.","depends_on":""},{"key":"observaciones_finales","type":"text","label":"Observaciones finales","required":false,"placeholder":"Comentarios al cliente y siguientes pasos.","help":"Cierra la visita de diagnostico.","depends_on":""}]',
  1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'SAT · Visita Tecnica de Diagnostico y Presupuesto');

INSERT INTO `work_report_templates` (`name`, `structure_json`, `is_active`)
SELECT * FROM (
  SELECT 'SAT · Puesta en Marcha y Formacion Basica',
  '[{"key":"equipo_o_solucion","type":"text","label":"Equipo o solucion puesta en marcha","required":true,"placeholder":"Sistema, maquina, software o instalacion.","help":"Identifica el elemento entregado al cliente.","depends_on":""},{"key":"identificador_equipo","type":"text","label":"Identificador o numero de serie","required":false,"placeholder":"Serie, activo o referencia interna.","help":"Permite trazar el equipo puesto en marcha.","depends_on":""},{"key":"objetivo_visita","type":"text","label":"Objetivo de la visita","required":true,"placeholder":"Puesta en marcha, validacion, configuracion final, formacion...","help":"Resume el alcance funcional de la actuacion.","depends_on":""},{"key":"configuracion_realizada","type":"text","label":"Configuracion realizada","required":true,"placeholder":"Parametros, cuentas, conectividad, pruebas y ajustes.","help":"Detalla como se dejo preparado el sistema.","depends_on":""},{"key":"pruebas_validacion","type":"text","label":"Pruebas de validacion","required":true,"placeholder":"Test funcionales realizados y resultado obtenido.","help":"Documenta la verificacion de la puesta en marcha.","depends_on":""},{"key":"formacion_impartida","type":"text","label":"Formacion impartida al cliente","required":false,"placeholder":"Usuarios formados, contenidos explicados, recomendaciones.","help":"Resume la transferencia de conocimiento hecha en cliente.","depends_on":""},{"key":"se_han_consumido_repuestos","type":"check","label":"Se han consumido repuestos o consumibles","required":false,"placeholder":"","help":"Marca si hubo material adicional para dejarlo operativo.","depends_on":""},{"key":"detalle_repuestos","type":"text","label":"Detalle de repuestos o consumibles","required":false,"placeholder":"Articulo, cantidad, referencia.","help":"Lista el material adicional empleado.","depends_on":"se_han_consumido_repuestos"},{"key":"tecnico_compro_material","type":"check","label":"El tecnico compro material o equipo adicional","required":false,"placeholder":"","help":"Activa el bloque de compra sobre la marcha.","depends_on":""},{"key":"detalle_compra_material","type":"text","label":"Detalle de compra adicional","required":false,"placeholder":"Proveedor, articulo, importe y motivo.","help":"Explica la compra realizada durante la visita.","depends_on":"tecnico_compro_material"},{"key":"hubo_horas_extra","type":"check","label":"Hubo horas extra","required":false,"placeholder":"","help":"Marca si la puesta en marcha excedio la jornada prevista.","depends_on":""},{"key":"detalle_horas_extra","type":"text","label":"Detalle de horas extra","required":false,"placeholder":"Motivo, horario y aprobacion.","help":"Deja registro del exceso de jornada.","depends_on":"hubo_horas_extra"},{"key":"fotos_resultado","type":"photo","label":"Fotos del resultado final","required":false,"placeholder":"","help":"Adjunta evidencia del equipo funcionando.","depends_on":""},{"key":"documentacion_entregada","type":"doc","label":"Documentacion o acta entregada","required":false,"placeholder":"","help":"Manual, checklist, acta de puesta en marcha o firma.","depends_on":""},{"key":"observaciones_finales","type":"text","label":"Observaciones finales","required":false,"placeholder":"Pendientes, recomendaciones o seguimiento necesario.","help":"Completa el cierre de la puesta en marcha.","depends_on":""}]',
  1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM `work_report_templates` WHERE `name` = 'SAT · Puesta en Marcha y Formacion Basica');
