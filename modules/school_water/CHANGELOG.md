# Changelog — Escuela Natación

## Sin publicar — 2026-08-10

- Barrido UIX v2 de las 11 vistas declaradas y del kiosco público, sin cambiar
  rutas, acciones, permisos, campos, esquema ni semántica HTMX.
- Alumnos y Grupos adoptan CoreList v2; todos los selects staff aplicables usan
  el motor nativo de CoreSelect v2.
- Agenda, Alumnos, Credenciales, Cribado y Pool Tetris migran detalle, alta y
  confirmaciones a CorePines con foco, Escape, backdrop, cuerpo desplazable y
  footer contractual.
- Theme V2 reemplaza paletas físicas en las vistas declaradas; FullCalendar,
  Tabulator y drag-and-drop continúan como motores especializados.
- Se añaden pruebas focales de contrato y render SQLite para todo el módulo.

## 1.0.0 — 2026-08-01

- Se incorpora la consola de coordinación con plazas, sesiones de hoy, asistencia pendiente, faltas justificadas, alertas de disponibilidad, incidencias y ranking minimizado por referencia operativa.
- Grupos y matrículas guardan modalidad (`curso` o `intensivo`) y uno de los cinco programas deportivos no clínicos permitidos; la tutela verificada sigue siendo obligatoria para menores.
- Se añade una cola Tabulator de incidencias estrictamente operativas, con responsable, resolución, historial y notificación interna mediante `core_notify`.
- El cribado automático usa disponibilidad persistente, especialidad operativa y capacidad; explica cada incompatibilidad y preserva columnas congeladas.
- La tarea de seguimiento de asistencia no contiene motivos, contactos ni datos sanitarios y nunca inicia contacto familiar automático.
- Se mantiene el kiosco supervisado con token opaco, revocación e idempotencia, sin cámara autónoma ni identidad pública.

## 0.7.0 — 2026-08-01

- Se añade Pase de lista por sesión a partir de matrículas activas, con Tabulator y estados de asistencia declarados.
- La agenda enlaza al pase de lista sin exponer alumnado en sus tarjetas o diálogos operativos.

## 0.6.0 — 2026-08-01

- Agenda semanal permite crear sesiones mediante la action declarada `create_session_from_agenda`.
- El profesor queda asignado a la sesión materializada, permitiendo reasignar solo una clase futura sin alterar el profesor base del grupo.
- La reasignación valida habilitación, disponibilidad, solapes y la proyección de calendario.
- Se corrige el error de sintaxis que provocaba respuesta 500 al cargar Agenda semanal.

## 0.5.1 — 2026-08-01

- Agenda semanal incorpora Tabulator para el listado de franjas activas.
- La retirada es una desactivación reversible y rechaza cambios que dejarían una sesión futura sin disponibilidad alternativa.

## 0.5.0 — 2026-08-01

- Se incorporan franjas de disponibilidad docente persistentes, compatibles con MySQL y SQLite.
- Las nuevas sesiones exigen estar dentro de la franja vigente del profesor, además de cumplir horario y no solapar agenda.
- Agenda semanal muestra disponibilidad como fondo y utiliza CoreSelect para la selección de profesorado y día.

## 0.4.0 — 2026-08-01

- Se incorpora Agenda semanal con FullCalendar para la proyección segura de sesiones materializadas.
- La agenda no incluye identidad, contacto ni tutela de menores. El detalle se limita a grupo, profesor, plazas y estado operativo de asistencia.

## 0.3.1 — 2026-08-01

- El hook `module.lifecycle.collect` cierra de forma idempotente la asistencia pendiente una vez superado `inicio + tolerancia` del grupo.
- Solo crea faltas automáticas en el módulo y avisa al profesor en el centro de notificaciones; no contacta a familias ni procesa datos sensibles.

## 0.3.0 — 2026-08-01

- Se añade la vista `Grupos y sesiones` y las actions declaradas para crear grupo, verificar tutela, matricular, crear sesión y registrar asistencia por sesión.
- La matrícula de menores queda bloqueada hasta que exista una tutela verificada por personal autorizado.
- La creación de sesión valida el horario semanal y el solape de calendario del profesor antes de proyectar el evento operativo.

## 0.2.0 — 2026-08-01

- Se incorpora la migración académica compatible MySQL/SQLite: tutela, consentimientos versionados, grupos, horarios, matrículas, sesiones y asistencia por sesión.
- Los pagadores existentes se enlazan como tutores en estado pendiente: una migración nunca certifica patria potestad o tutela por sí misma.
- Se mantiene la asistencia diaria heredada hasta que la interfaz y el cron adopten el nuevo modelo.

## 0.1.2 — 2026-08-01

- Se endurece el despacho de acciones staff: el guard usa el manifiesto como fuente de verdad para slug, método y permiso.
- Se extrae la reasignación de bloques de la vista de Cribado a `reassign_cribado_block`, con comprobación de profesor habilitado, pertenencia al módulo y solapes.
- Se declara y protege `add_sandbox_refuerzo`.
- Se eliminan las rutas legacy directas de Espera y Finanzas.

Compatibilidad: no hay cambios de esquema. Las URLs staff siguen el contrato `router.php?view=<vista>&action=<acción>`.
## 0.8.0 — 2026-08-01

- Se incorpora la base persistente de credenciales QR opacas: el valor legible nunca se guarda, solo su hash SHA-256.
- La auditoría de escaneo registra exclusivamente resultado, sesión y etiqueta del kiosco; no almacena el token, identidad, IP ni huella del dispositivo.
