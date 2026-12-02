# Escuela Natacion (Modulo Externo)

## Estado actual

### UIX v2

- Las 11 vistas declaradas componen el hero compartido y expresan estados,
  KPI, badges e indicadores mediante Theme V2.
- `Alumnos` y `Grupos y sesiones` usan el compositor completo CoreList v2.
- Los selects staff adoptan el motor nativo de CoreSelect v2.
- Agenda, Alumnos, Credenciales, Cribado y Pool Tetris componen sus overlays y
  confirmaciones con CorePines; no conservan `dialog`, overlays locales ni
  `window.confirm()`.
- FullCalendar, Tabulator y los dos tableros drag-and-drop se mantienen como
  motores especializados dentro del shell semántico del framework.
- El kiosco supervisado conserva su contrato público, no muestra identidad y
  ofrece una superficie responsive, accesible y autocontenida.
- La regresión focal está en `tools/uix_v2_contract_test.php` y el render real
  de todas las vistas en `tools/uix_v2_render_test.php`.

### Implementado
- Estructura de modulo y manifiesto (`manifest.json`) con vistas:
  - `Alumnos`
  - `Pool Tetris`
  - `Lista de Espera`
  - `Finanzas`
- SQL de instalacion/desinstalacion para MySQL y SQLite.
- CRUD base de alumnos:
  - crear, editar, eliminar
  - ficha visual en modal
  - contacto tutor primario
  - estado de pago visual
- Asistencia:
  - registro rapido (`presente`, `falta`, `justificada`)
  - historial por alumno
- Pool Tetris (lectura semanal por profesor):
  - crear bloques de clase
  - definir grupos admitidos por bloque (`bebé`, `niño`, `adolescente`, uno o varios)
  - definir cupo máximo por bloque (capacidad)
  - contador visual por bloque (`actual/max`)
  - badges inline de grupos admitidos
  - color de estado por ocupación (vacío / medio / lleno / con plazas)
  - leyenda visual de estados
  - mover bloque (+/- minutos)
  - redimensionar bloque (+/- minutos)
  - drag and drop entre profesor/dia
  - selector de hora al soltar
  - edición de capacidad desde modal
  - eliminación de bloque desde modal de confirmación
- Asignacion de alumnos a bloque:
  - alta/baja de alumno dentro de cada bloque
  - mover alumno entre bloques con drag and drop
  - modal minimalista para agregar alumno por bloque
  - filtro de alumnos por grupos admitidos del bloque
  - validación de cupo máximo (no permite exceder capacidad)
  - validación de compatibilidad de categoría (backend y frontend)
  - tabla pivote `mod_swim_block_students`
- Seguridad de horario en modulo:
  - no permite solapar bloques del mismo profesor con **ningun** evento del `core_calendar_events` (no solo eventos del modulo).
- Politica de modulo configurable desde `Pool Tetris`:
  - ajuste `mod_swim_single_teacher_per_event` guardado en `settings`
  - cuando esta activo, en calendario core solo permite 1 participante staff por evento.

### Corregido en calendario core (global)
- Se bloqueo solape en `create_event` y `update_event` para owner y participantes.
- Se bloqueo solape en `move_event` y `resize_event` para owner y participantes.
- Resultado: un mismo usuario/profesor ya no puede tener dos eventos cruzados en horario.
- Las respuestas AJAX de acciones de módulo soportan `?ajax=1` para devolver JSON consistente.

## Pendiente (proximas fases)
- `Lista de Espera`: logica funcional completa (alta, conversion a alumno, priorizacion).
- `Finanzas`: cuotas, cobros, impagos, conciliacion y reportes.
- Integracion opcional de la consola de coordinación como widget montable en el dashboard principal del CRM.
- Reglas avanzadas de negocio:
  - nivel/edad por clase
  - restricciones por piscina/carril/actividad
  - politicas de cancelacion y recuperacion.
- Plantillas reutilizables de disponibilidad y horarios repetitivos.
- Auditoria funcional de permisos por rol para operaciones sensibles del modulo.

## Claves tecnicas
- Marcador de eventos del modulo en `core_calendar_events.description`:
  - `[[SWIM_MODULE:escuela_natacion]]`
- Metadatos de bloque en `description`:
  - `[[SWIM_ALLOWED:bebe,nino,adolescente]]`
  - `[[SWIM_CAPACITY:4]]`
- Tabla de asignacion bloque-alumno:
  - `mod_swim_block_students`
- Ajuste de politica de profesor unico:
  - `settings.key = mod_swim_single_teacher_per_event`
- Acciones de bloque principales:
  - `create_pool_block`
  - `move_pool_block`
  - `resize_pool_block`
  - `reassign_pool_block`
  - `update_pool_block_meta`
  - `delete_pool_block`
- Acciones de alumnos en bloque:
  - `assign_student_block`
  - `unassign_student_block`
  - `move_student_block`
- Hardening inicial de acciones (`manifest.json` v0.1.2):
  - todas las acciones físicas están declaradas en el manifiesto;
  - el guard resuelve slug, permiso y método desde el manifiesto, no desde valores locales;
  - la reasignación del tablero de Cribado usa `reassign_cribado_block`, que valida pertenencia del bloque, profesor habilitado y solapes;
  - `add_sandbox_refuerzo` queda protegido y declarado;
  - Espera y Finanzas usan el router contractual, sin rutas `/mod/...` directas.

## Seguridad operativa actual

- Las actions staff pasan por `actions/_guard.php`: método, Same-Origin, sesión, módulo habilitado, acceso de grupo y permiso granular.
- Cribado no ejecuta mutaciones desde la vista. Sus cambios pasan por actions declaradas y auditables por el router del CRM.
- Este hardening no convierte todavía el módulo en apto para operar asistencia de menores: la asistencia continúa siendo diaria y la migración a sesiones, tutela y minimización de datos sigue pendiente.

## Operación académica 0.3.0

- La migración `20260801_000001_academic_sessions_and_guardians.sql` introduce el nuevo modelo sin eliminar la asistencia diaria heredada:
  - `mod_swim_student_guardians` relaciona alumno y cliente CRM tutor/pagador; las relaciones migradas desde `payer_client_id` quedan `pending`, nunca verificadas por inferencia.
  - `mod_swim_guardian_consents` conserva finalidad, base jurídica, versión, alta y retirada de finalidades opcionales.
  - `mod_swim_groups`, `mod_swim_group_schedules` y `mod_swim_enrollments` representan grupo, regla semanal y matrícula.
  - `mod_swim_sessions` materializa cada clase y enlaza opcionalmente el evento de calendario.
  - `mod_swim_session_attendance` registra una asistencia por alumno y sesión, con origen y auditoría.
- No se crea ninguna tabla de salud ni se migra `special_need`: esos datos requieren definición de finalidad, acceso de necesidad de conocer y validación previa del responsable/DPO.
- La vista **Grupos y sesiones** permite crear grupos con regla semanal, matricular alumnado, materializar sesiones en el calendario del profesor y registrar asistencia por sesión.
- La matrícula de un menor exige al menos una tutela con estado `verified`. La verificación es una atestación de personal autorizado tras revisar documentación; no se infiere del cliente pagador y queda auditada por el router.
- La materialización valida que la sesión coincida con el horario semanal activo, evita el solape de agenda del profesor y solo proyecta metadatos operativos mínimos al calendario.
- El cron sigue sobre el modelo heredado hasta su siguiente entrega; no hay cambio automático de recordatorios ni de QR.

## Agenda semanal 0.4.0

- `natacion_agenda` usa la copia local de FullCalendar ya integrada en el core. Muestra exclusivamente sesiones materializadas y no convierte el calendario visual en fuente de verdad.
- El detalle de una tarjeta no expone identidad ni contacto del alumnado. Las correcciones de asistencia permanecen en la vista staff de grupos.

## Disponibilidad docente 0.5.0

- `mod_swim_teacher_availability` guarda franjas semanales vigentes por profesor. No se infiere disponibilidad a partir de otras agendas.
- Crear una sesión exige una franja que cubra por completo su horario. Esto mantiene la agenda como protección adicional y no como único control.
- Las franjas se desactivan, no se eliminan. Antes de retirarlas se comprueba que las sesiones futuras continúen cubiertas por otra franja vigente.

## Operaciones desde Agenda 0.6.0

- La agenda crea sesiones mediante una action declarada y reutiliza todas las validaciones del dominio.
- Una sesión tiene profesor propio. Reasignarla no modifica el profesor estable del grupo ni otras clases, y actualiza su evento operativo de calendario dentro de una transacción.

## Pase de lista 0.7.0

- `natacion_sesion` obtiene el alumnado esperado desde las matrículas activas en la fecha de la sesión. La asignación deja de depender de bloques legacy.
- El pase de lista expone el mínimo necesario para operar: nombre, inicial de apellido, edad y asistencia. No muestra datos de contacto, pagador, tutela ni notas.

## Coordinación operativa 1.0.0

- `natacion_coordinacion` sustituye las métricas simuladas por consultas reales sobre grupos, matrículas, sesiones, asistencia, disponibilidad e incidencias.
- El ranking usa `mod_swim_sessions` y `mod_swim_session_attendance`; muestra únicamente `Alumno #ID`, recuentos y fechas operativas, nunca identidad, contacto, pagos o motivos.
- Las tareas de seguimiento son internas, se asignan a un usuario CRM y no disparan mensajes a familias.
- `natacion_incidencias` admite solo instalación, material, seguridad de piscina y organización. No existe relación con alumno o cliente y el servidor rechaza texto sanitario o disciplinario.
- Grupos y matrículas persisten modalidad y programa a partir de catálogos cerrados no clínicos.
- El pre-horario conserva asignaciones de columnas congeladas, comprueba la disponibilidad docente en la semana propuesta y expone motivos de incompatibilidad comprensibles.
