# Deduplicación y escalado de tareas automáticas

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. La prevencion esta hecha; la
> consolidacion historica y la restriccion unica NO.
> Evidencia de lo hecho: `bin/audit_automated_task_duplicates.php` existe y es de solo
> lectura (:20-27); el escalado idempotente es real (`src/Triggers/TriggerEngine.php:376`,
> :646-648, :678-684, :694); `db/migrations/mysql/20260805_000134_dedupe_automated_task_escalation.sql`
> reescribe los seis playbooks del sistema con `source_type` estable y anade
> `tasks.automation_last_escalation_key`; `20260805_000137_add_cross_entity_automation_idempotency.sql`
> anade `automation_key`/`idempotency_key` con `UNIQUE KEY` a cinco tablas; ambas tienen par
> SQLite; hay seis pruebas relacionadas en `tests/`.
> FALTA:
> - El unico indice sobre la clave es NO UNICO (`CREATE INDEX idx_tasks_automation_escalation_key`).
>   No existe ninguna restriccion `UNIQUE` sobre `tasks(source_type, source_id)` en
>   `db/migrations/`, ni en MySQL ni en SQLite.
> - No hay comando de consolidacion historica en `bin/`, solo el de auditoria.
> - DEFECTO DEL DOCUMENTO: los pasos 5 y 9 son el MISMO texto duplicado palabra por palabra.
> SIGUIENTE PASO EXACTO: fusionar los pasos 5 y 9 en uno y escribir
> `bin/consolidate_automated_task_duplicates.php` con `--dry-run` por defecto, apoyado en la
> salida del auditor existente.
> TAMANO: 1 comando (~200 lineas), 1 par de migraciones y 1 prueba. El paso 1 ya midio este
> tenant: 19 tareas abiertas y 0 grupos duplicados; el volumen real aqui puede ser cero y
> no lo sera en otros tenants.
<!-- /auditoria-planes -->

## Objetivo

Evitar que el cron cree cientos de tareas equivalentes por una misma acción o entidad. Cada necesidad automática debe tener un único seguimiento activo; las repeticiones notifican por la campana y actualizan esa tarea, y una tarea completada no se recrea por el mismo evento lógico.

## Diagnóstico comprobado

- `bin/cron_entry.php` ejecuta `AutomationEngine`, `ReminderCron`, automatización modular y la cola en el mismo ciclo.
- `AutomationEngine` limita `task.overdue` a una señal por tarea y día mediante `automation_event_locks`, pero ese lock solo controla la emisión del evento.
- `TriggerEngine` ya deduplica algunos `create_task` con `source_type/source_id` y `automation_task_dispatches`; cuando encuentra una tarea existente devuelve `no_op`, no la reprograma ni eleva su prioridad.
- Los playbooks históricos de vencimiento, inactividad y tickets nacieron sin identidad estable explícita; el derivador actual cubre parte de ellos, pero las tareas antiguas repetidas siguen en la base y no hay una política común de consolidación.
- `ReminderCron` ya deduplica recordatorios por `(reminder_scope, entity_id, window_key)`; no debe convertirse en productor de tareas nuevas.
- `TaskService` es el contrato común de creación y actualización operativa; no deben introducirse INSERT directos ni una variante de tarea en el cron.

## Política funcional propuesta

1. **Punto de partida:** cada automatización que pueda crear trabajo declara una identidad de caso estable, por ejemplo `automation_client_inactivity:123`, `automation_prospect_inactivity:456`, `automation_task_overdue:789` o `automation_ticket_customer_reply:321`.
2. **Primera detección:** si no existe un seguimiento abierto para esa identidad, se crea una tarea real con responsable, vencimiento, prioridad y origen.
3. **Repetición mientras está abierta:** no se crea otra tarea. Se conserva el mismo ID, se emite una notificación de campana y se aplica una operación de escalado idempotente: prioridad máxima entre la actual y la nueva, fecha de revisión/vencimiento recalculada y descripción/contexto actualizado sin borrar el historial humano.
4. **Tarea completada:** no se recrea por reejecuciones del mismo caso. Una nueva tarea solo requiere una nueva identidad de evento/caso, explícitamente emitida por el dominio cuando exista una nueva respuesta, reapertura o ciclo comercial.
5. **Cambio manual:** si un usuario reprograma o completa la tarea, el cron no debe deshacer esa decisión salvo que el playbook declare una política de escalado aprobada. El estado actual de la entidad debe comprobarse antes de ejecutar pasos diferidos.
6. **Avisos:** la campana es el canal visible canónico; los recordatorios periódicos siguen usando `ReminderCron`. No se crearán tareas de aviso secundarias.

## Plan

- [x] 1. Medir y clasificar duplicados existentes por `source_type/source_id`, entidad, título normalizado, estado y fecha; separar duplicados históricos, tareas manuales legítimas y casos automáticos todavía activos. → Verificar: `php bin/audit_automated_task_duplicates.php` inspeccionó 19 tareas abiertas y encontró 0 grupos duplicados inequívocos en el tenant actual; no se mutaron datos.
- [x] 2. Cerrar el contrato de identidad y ciclo de vida: `source_type/source_id` identifica el origen; tareas `realizada/completada` no se recrean por el mismo origen; la repetición abierta puede reprogramar mediante `escalation_due_minutes`. → Verificar: matriz aplicada a vencimiento e inactividad y playbooks base.
- [x] 3. Implementar la operación mínima de escalado en `TriggerEngine`: localizar la tarea existente, actualizar prioridad/fecha y registrar `automation_last_escalation_key`; mantener `create_task` compatible. → Verificar: prueba de repetición y reintento idempotente.
- [x] 4. Hacer explícita la identidad en los playbooks base de vencimiento, inactividad y tickets; la inactividad ya no usa buckets de días y las respuestas comparten el caso `automation_ticket_followup/{ticket_id}`. → Verificar: migración nueva y derivador estable.
- [ ] 5. Consolidar los datos históricos con una migración/command seguro: elegir la tarea canónica por caso, conservar el registro de las descartadas y no fusionar tareas manuales ambiguas automáticamente. Después añadir la restricción o índice que impida más de un seguimiento automático abierto por identidad. → Verificar: el procedimiento es reversible/auditable y MySQL/SQLite quedan equivalentes.
- [x] 6. Integrar el estado vigente antes de escalar: una tarea completada devuelve `no_op` y `task.overdue` actualiza la tarea original mediante `escalate_task`. → Verificar: prueba de no recreación y ausencia de tarea hija.
- [x] 7. Ajustar avisos y observabilidad: el escalado notifica la tarea existente y deja resultado `task_escalated`/`task_escalation_already_applied`; se añade informe JSON de duplicados legacy. → Verificar: pruebas focalizadas y comando de auditoría de solo lectura.
- [x] 8. Extender el contrato a efectos laterales: notas, eventos, campana y jobs declaran claves únicas opcionales; los módulos de Servicios, IT y Energía reutilizan esas identidades y el cron usa la fecha del hito. → Verificar: migración SQLite y smokes de tareas/notas/eventos/jobs.
- [ ] 9. Consolidar los datos históricos con una migración/command seguro: elegir la tarea canónica por caso, conservar el registro de las descartadas y no fusionar tareas manuales ambiguas automáticamente. Después añadir la restricción o índice que impida más de un seguimiento automático abierto por identidad. → Verificar: el procedimiento es reversible/auditable y MySQL/SQLite quedan equivalentes.
- [ ] 10. Probar el contrato completo en SQLite y MySQL y desplegar por etapas: idempotencia, carreras, reintentos at-least-once, módulos lifecycle, staging, auditoría por tenant y activación progresiva. → Verificar: lint PHP, smoke de cron aislado sin crecimiento de entidades, backup/rollback y aprobación de limpieza histórica.

## Criterios de cierre

- Para una misma identidad de caso existe como máximo una tarea automática activa.
- Repetir el cron no incrementa el número de tareas; como máximo actualiza la existente y emite el aviso definido.
- Completar una tarea corta definitivamente la cadena de ese caso.
- Una nueva respuesta o ciclo de negocio tiene una identidad nueva y sí puede crear un seguimiento nuevo.
- La limpieza de históricos no elimina tareas manuales ni pierde trazabilidad.
- Las dos bases soportan la misma semántica y los adaptadores web, REST, agentes y módulos siguen usando los contratos del core.

## Decisiones pendientes

1. ¿Al repetirse un caso abierto, la fecha debe pasar a `ahora + N horas/días` (revisión futura) o quedar vencida para que suba inmediatamente en la lista? Recomendación: fecha de próxima revisión configurable y prioridad escalada, evitando alterar una fecha manual sin señal de escalado aprobada.
2. ¿Al completar una tarea de inactividad se debe cerrar definitivamente ese caso hasta que haya una nueva interacción, o reabrirlo si el cliente vuelve a quedar inactivo? Recomendación: cerrar el caso actual y emitir una nueva identidad cuando exista una interacción que reinicie el ciclo.
3. ¿La limpieza de las cientos de tareas existentes debe ejecutarse automáticamente según reglas seguras o primero quedar como informe para aprobación humana? Recomendación: informe + previsualización y aprobación; fusionar automáticamente solo duplicados con identidad automática inequívoca.

## Límites

- No crear un módulo, un cron paralelo, una tabla de notificaciones alternativa ni una pantalla paralela de tareas.
- No aplicar una restricción única a `tasks` antes de medir y consolidar duplicados existentes.
- No tocar contratos de URLs/API sin revisar `.voktty/domains/RUTAS_CONTRATOS.md` y los contratos de API afectados.
