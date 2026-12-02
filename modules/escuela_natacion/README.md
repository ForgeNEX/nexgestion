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

## Programa Creador Playoff 2.0.0

Implementa el flujo del cliente: BASE DE DATOS PLAYOFF → HORARIOS → CRIBADO → HORARIO CURSO → HORARIO DE USO DIARIO ↔ CONTROL DE ASISTENCIAS ↔ CLASES DE APOYO. Las pantallas reproducen los prototipos del cliente (Vercel «Escuela del Agua OS», Gemini Cribado, Control de Asistencia y Panel «EduGestion PLAYOFF»), dentro del menú y la cabecera del CRM.

### Vistas

| Vista | Fichero | Qué hace |
|---|---|---|
| `natacion_coordinacion` · Panel General | `views/panel.php` | Indicadores de plazas, alertas y propuestas; flujo en tiempo real; proyección de hoy; huecos para reasignar; sincronizador de la BD Playoff. |
| `natacion_curso` · Matrículas | `views/curso_playoff.php` | Fusión de la antigua DB e Inscripciones. Pestaña «Alumnos del curso» (ocupación, estado Matriculado/Reserva/Baja y alertas) y pestaña «Ficha de inscripción» (campos obligatorios, salud, especialidades, consentimientos y últimas altas). «Matricular Alumno» abre la ficha completa y ejecuta el cribado automático; «Invitar por correo» envía a la familia un enlace personal a la ficha. |
| `natacion_alumnos` · Alumnos | `views/alumnos_playoff.php` | Tabla del Loom con «Sistema de Semáforo» de pagos, ficha lateral (clases, asistencia y pagos) y alta, edición y baja. En el alta, «Gestionar categorías» crea, modifica y borra categorías. |
| `natacion_lista_espera` · Lista de Espera | `views/lista_espera_playoff.php` | Cola por días de espera (urgentes a partir de 14 días) y «Buscar Cupo», que propone plazas compatibles del horario curso y las asigna. (Loom) |
| `natacion_parametros` · Horarios · Temporadas y parámetros | `views/parametros.php` | Curso (sep-jun) e intensivos (3 quincenas, L-J). Por periodo se configuran: días, cupo, reglas de duración de la franja (20/30/40 min), ajuste ±, franjas maestras, ratios por categoría y profesorado (días, horas y turnos). Incluye el catálogo de categorías y la copia de configuración entre periodos. |
| `natacion_cribado` · Pre-horario · Cribado | `views/cribado_playoff.php` | Tema oscuro del prototipo: bandeja de pendientes, importación de Excel, CSV, JSON y XML, autoasignación (10, 50 o todas), franjas maestras activables, turnos ☀/🌙, congelar y confirmación hacia el Horario curso. |
| `natacion_horario_curso` · Horario curso | `views/horario_curso.php` | Columnas por profesor y franjas encadenadas (la duración depende del nº de alumnos y del ajuste ±5). Cupo n/cupo, asistente para añadir alumno, arrastrar para mover, altas y bajas con fecha, ausencia temporal del profesor con «Pendientes de reubicar», descargas y «Horario del Día». |
| `natacion_horario_diario` · Horario de uso diario | `views/horario_diario.php` | Proyección por fecha de todo el periodo. Las ausencias avisadas liberan la plaza, que se reasigna a apoyo, cambio puntual o recuperación. También sirve para pasar lista. |
| `natacion_asistencia` · Control de asistencia | `views/asistencia.php` | Pestañas Resumen, Ranking de faltas con seguimiento de llamada, Toma de asistencia, Lector/Pases QR (carnet imprimible) y Base de datos (CSV y copia JSON). |
| `natacion_apoyo` · Clases de apoyo | `views/apoyo.php` | Propuestas (PROP-xx) con estado, tutor y alumnos, y su asignación a huecos libres de una fecha. |
| `natacion_finanzas` · Finanzas | `views/finanzas_playoff.php` | Cobrado, pendiente, atrasado y tasa de cobro; historial de pagos; generación de mensualidades; cobros con método; cuotas; remesa CSV. (Loom) |

El menú sigue el orden del esquema del cliente: primero la entrada de datos (Base de datos: curso, inscripciones, alumnos y lista de espera), después Horarios (temporadas y parámetros) → Cribado → Horario curso → Horario de uso diario ↔ Control de asistencia ↔ Clases de apoyo, y al final Finanzas. La vista «Esquema Playoff» se retiró el 25-sep-2026: el propio orden del menú hace de esquema.

Desde la 2.1.0 salen del menú Pool Tetris, Agenda semanal, Grupos y sesiones, Credenciales QR e Incidencias: no están en los prototipos del cliente y el Horario curso o Control de asistencia los sustituyen. Siguen accesibles por URL y conservan sus datos. Se ha retirado el kiosco público (registraba en las tablas antiguas) y se han borrado las vistas y acciones que ya no se usaban (panel antiguo, cribado antiguo, alumnos, lista de espera y finanzas anteriores).

### Inscripción por correo (enlace personal)

- **Tipo de comunicación:** correo transaccional saliente (`crm_core.mail_runtime`), con `system_mail_render()` y `smtp_mailer_transactional_send()` del core. No crea transporte propio.
- **Desencadenante:** Matrículas › «Invitar por correo» (acción `curso_invite_send`, permiso `natacion_curso.crear`). Destinatario: el email que escribe el personal.
- **Enlace:** `router.php?public_alias=natacion/inscripcion&token=…` (endpoint público `public/inscripcion.php`). Es personal, de un solo uso y caduca (3, 7, 14 o 30 días). En la base de datos (`mod_swim_invitations`) solo se guarda el SHA-256 del token. Se puede anular desde la misma ventana (`curso_invite_revoke`).
- **Seguridad del endpoint:** token válido y vigente, Same-Origin en el POST (`app_verify_same_origin_request`), campo trampa y tiempo mínimo de relleno firmado con el token. Sin sesión de usuario; `noindex`.
- **Efectos:** crea el alumno (STU), su contacto y sus consentimientos firmados (origen `web`) y lo inscribe en el periodo de la invitación como pendiente de cribado (aparece en Cribado y Lista de Espera). La invitación pasa a «usada».
- La página pública está fuera del CRM y no recibe el tema directamente: al enviar una invitación, el navegador del personal manda los colores vigentes del tema (`--color-*` y estados) y se guardan en `mod_swim_form_settings.public_theme`. Si cambiáis el tema en Tema Studio, la página pública lo recoge en la siguiente invitación.

### Colores

Las pantallas no llevan colores propios: todo sale del tema del CRM a través de las variables `--sw-*` que define `includes/ui_kit.php` (neutros `--sw-n-50…950`, acento `--sw-a-*` = `--color-tertiary`, estados `--sw-g-*`, `--sw-y-*` y `--sw-r-*`). Para cambiar el aspecto, edita el tema en Tema Studio; no añadas colores hexadecimales en las vistas. Solo son fijos los colores de categoría y de profesor (se editan en Temporadas y parámetros).

### Modelo de datos (migración `20260925_000006_playoff_horario_curso`)

- Categorías (9, editables) y ratios por periodo: `mod_swim_categories` y `mod_swim_period_categories`.
- Periodos: `mod_swim_periods`, con días, cupo, reglas de duración, ajustes y franjas maestras.
- Profesorado por periodo: `mod_swim_period_teachers` y `mod_swim_period_teacher_days`. Ausencias temporales: `mod_swim_teacher_absences`.
- Cribado: `mod_swim_period_students` (bandeja de pendientes), `mod_swim_cribado_assignments` y `mod_swim_center_slot_overrides`.
- Horario curso: `mod_swim_course_slots` y `mod_swim_slot_students`. Las altas y bajas llevan `valid_from`/`valid_until`, así que un cambio afecta al curso desde una fecha sin perder el historial.
- Uso diario y asistencia: `mod_swim_daily_marks`, una fila por fecha, franja y alumno.
  - Estados: `presente`, `ausente`, `justificado`, `retraso`, `avisada` (libera plaza), `cambio` (sale por cambio puntual) y `reservado` (extra futuro).
  - Los extras llevan `is_extra` y `extra_kind` (apoyo, cambio_puntual o recuperacion).
- Apoyo: `mod_swim_support_proposals` y `mod_swim_support_students`. Seguimiento de llamadas: `mod_swim_followups`.
- Playoff: `mod_swim_playoff_imports` y `mod_swim_playoff_import_rows`, con previsualización de altas, bajas y cambios antes de aplicar.
- Migración `20260925_000009_festivos`: `mod_swim_periods.closed_dates_json` (días no lectivos; `swim_period_closed_dates()`).
- Migración `20260925_000008_auditoria_actividad_semanas`: `mod_swim_activity_log` (Actividad reciente, se escribe con `swim_log()` / `swim_logged()`), `mod_swim_teacher_week_overrides` (disponibilidad por semana, que aplica `swim_teacher_cfg_on()` en la proyección diaria) y las columnas `forced` y `force_reason` del cribado. La auditoría está en `swim_cribado_audit()` y `swim_cribado_audit_fix()`.
- Migración `20260925_000007_finanzas_inscripciones`: `mod_swim_payments` (un cargo por alumno, mes y concepto; «atrasado» = pendiente con vencimiento pasado), `mod_swim_form_settings` (configuración de la ficha) y `mod_swim_student_consents`. En MySQL, `payment_status` pasa a VARCHAR(20).
- `mod_swim_students` añade `student_code` (STU-xxxx), `playoff_ref`, `special_need`, `extra_data_json` y `age_months`. En MySQL, `category` pasa de ENUM a VARCHAR(40).

### Capas compartidas

- `includes/playoff.php`: datos y reglas del dominio (periodos, franjas encadenadas con recálculo en cascada, proyección diaria, marcas, motor del cribado, consolidación en el horario curso e importación de ficheros sin dependencias). Fija `Europe/Madrid` si PHP no tiene zona horaria.
- `includes/ui_kit.php`: la piel de los prototipos, en clases `.swim-*` acotadas a `[data-module-root="escuela_natacion"]`, más `window.SwimUI` (acciones con `ajax=1`, avisos, modales, confirmaciones accesibles y navegación HTMX). Los campos usan `ui_field_classes()` del core.
- `includes/<area>_helpers.php`: una capa de ayuda por vista.

### Permisos

- `natacion_asistencia.datos_sensibles`: controla el texto de las necesidades especiales, los contactos, los enlaces de llamada y WhatsApp y las notas de llamada. Sin él solo se muestra «⚠ NE» y los datos no llegan al navegador.
- Cada vista declara `ver` y `editar` (el Cribado, `ejecutar` y `consolidar`; Apoyo, `crear`), y las acciones comprueban el suyo en `_guard.php`.

### Adopción UIX

- Las vistas del Programa Creador son `compatible`: marcado local con clases acotadas que reproducen los prototipos del cliente (decisión del usuario), campos con la primitiva `ui_field_classes()`, HTMX-safe y sin CDNs.
- Los tableros de arrastrar y soltar (Cribado y Horario curso) son `exception`: son motores especializados.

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
