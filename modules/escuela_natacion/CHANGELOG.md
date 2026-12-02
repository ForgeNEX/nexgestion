# Changelog — Escuela Natación

## 2.4.0 — 2026-09-25

- Colores del tema del CRM: los ~1.800 colores fijos de las pantallas pasan a variables `--sw-*` que salen de los tokens del tema (`--color-primary`, `--color-secondary`, `--color-tertiary`, `--color-neutral`, `--color-surface` y estados `--ds-semantic-status-*`). Un tema de Tema Studio se aplica al módulo sin tocar código. El Cribado deja su tema oscuro propio y sigue el del CRM. Se conservan los colores de categoría y de profesor (datos editables en Parámetros) y el código QR en blanco y negro.
- Cribado: la ficha del alumno se abre a la derecha sin velo ni desenfoque (el Cribado sigue visible y utilizable) y se coloca bajo la barra superior del CRM, a la altura visible de la ventana, para que se vean todos sus datos.
- Control de asistencia: la pestaña «Base de Datos» pasa a llamarse «Alumnos» (y su título, «Alumnos»).
- Cribado: los menús «Autoasignar» y «BD» tienen fondo blanco (color de tarjeta del tema) y el texto vuelve a leerse.
- Temporadas y parámetros: todas las tarjetas (Periodo, Franjas maestras, Ratios por categoría, Días no lectivos, Catálogo de categorías y Profesorado) se pliegan y despliegan al pulsar su título (empiezan plegadas y cada navegador recuerda cómo las dejasteis).
- Horario curso: el filtro de categoría pasa a un botón «Categoría» junto a los botones de arriba, con «Todas las categorías» y una ✕ para quitarlo; se retira la leyenda flotante de abajo a la derecha.
- Todas las pantallas siguen el tema del CRM (revisadas con un tema de prueba, también las vistas antiguas fuera del menú). Solo conservan color propio las categorías y los profesores. La página pública de inscripción usa los colores del tema que guarda el navegador del personal al enviar cada invitación.
- Categorías desplegables: en el alta de alumno la categoría se elige en un desplegable (antes, pastillas) y en Matrículas › Ficha de inscripción el bloque «Especialidades» sale plegado, con el recuento de marcadas.
- **Matrículas** (antes «DB») fusiona la DB e Inscripciones: pestañas «Alumnos del curso» y «Ficha de inscripción», un único formulario de alta (la ficha completa con consentimientos) que además ejecuta el cribado automático, e «Invitar por correo», que envía a la familia un enlace personal de un solo uso a la ficha pública `public/inscripcion.php`. Nueva tabla `mod_swim_invitations` (migración `20260925_000010`, también se crea sola si falta). Retirados la vista `natacion_inscripciones` y el alta corta `curso_enroll`; sus permisos pasan a `natacion_curso` (se añade `crear`).
- Alumnos: en el alta y la edición del alumno, «Gestionar categorías» permite crear, renombrar, cambiar el color y borrar categorías sin salir del formulario (acciones `alumnos_category_save` y `alumnos_category_delete`, permiso `natacion_alumnos.editar`). No se borra una categoría con alumnos activos ni la última activa.
- Menú ordenado según el esquema del cliente; se retira la vista «Esquema Playoff» y «Playoff» pasa a «DB» en todas las pantallas.

## 2.3.0 — 2026-09-25

Correcciones tras auditar, función por función, todos los prototipos de la carpeta del cliente: PDF, Loom, Vercel y Gemini.

**Cribado**
- Cada bloque es una clase: cupo de la categoría y sin mezclar.
- «Pendientes» muestra todos los días que faltan, con «Preferencia» y el origen del alumno, y añade «Limpiar».
- Los turnos se comportan como en el prototipo.
- Importación con los textos y valores por defecto del prototipo, incluido el JSON de este.
- Pestañas «Lunes (Tarde)» y color libre para el profesor.

**Motor de autoasignación**
- «Asignar N» cuenta alumnos colocados.
- Respeta el contrato en la fecha del cuadrante y las categorías deshabilitadas.
- Penaliza a los hermanos separados.

**Horario curso**
- «Horario del Día» interactivo: ausencia del día, pendientes y reubicación solo para ese día.
- La reubicación por ausencia vale solo durante la ausencia.
- Se conserva la baja programada al mover y se avisa de los hermanos.
- «Generar franjas», «Añadir Bloque» y el filtro por categoría que oculta profesores.
- Las duraciones se calculan según los alumnos de cada fecha y se marcan las clases fuera de la jornada.
- Descargas como en Vercel.

**Horario de uso diario**
- «Aplicar Cribado Playoff», «Añadir Bloque» y festivos.
- Reasignación también a franjas vacías.
- Solo las propuestas aprobadas reparten huecos, y pasan solas a «asignada».

**Panel General**
- Tarjetas del Loom: Alumnos activos, Ingresos, Pagos pendientes, Lista de espera, Alumnos con ausencias y Cumpleaños.
- Resumen ejecutivo de Vercel con gráficos.
- Diagnóstico del motor de cribado y campana de avisos.
- Regla única de alertas por alumno.

**Gestión del Curso y BD Playoff** (pantalla nueva)
- Barra de ocupación y estados Matriculado / Reserva Plaza / Baja.
- Alertas y «Matricular».

**Playoff**
- Sin cambios falsos de edad.
- Columna «Estado=Baja».
- Bajas por periodo.

**Asistencia**
- Capa de alertas: «Solo Alertas».
- La ausencia avisada enlaza al Horario diario.
- El QR respeta el cupo y acepta el código numérico.
- Últimos registros y Sesiones del día.
- Textos y comportamiento del prototipo.

**Alumnos, Finanzas y Apoyo**
- Alumnos: semáforo con pagos pendientes.
- Finanzas: avisos de Atrasados y Proyección.
- Apoyo: «Aprobar» e «Iniciar revisión».

**Parámetros**
- Días no lectivos (festivos) por periodo, con la migración `20260925_000009_festivos`.

**Verificación final** (3 verificadores con navegador real; se pulsaron uno a uno todos los controles de las 13 pantallas)
- Kit 2.0.3:
  - Escape ya no cierra la ventana de debajo de una confirmación.
  - «Atrás» restaura la pantalla después de una navegación interna.
  - Los menús no se cierran al usar sus propios selectores.
- Buscador global operativo (Horario curso lee `?q=`).
- Botón de turno del Cribado clicable.
- La campana ya no avisa de previsualizaciones de Playoff descartadas.
- Una baja de Playoff libera las reservas futuras del alumno.
- Las propuestas pasan solas a «realizada» cuando se imparten todas sus clases.
- El Panel no ofrece huecos ya ocupados.

## 2.2.0 — 2026-09-25

- Auditoría del Cribado, como el «Engine de Cribado & Ratios» del prototipo de Gemini:
  - detecta cupo superado (en el pre-horario y en el horario curso), turno, día o franja apagados, especialidad incorrecta y asignaciones forzadas;
  - «Auto-Corregir», individual o de todo;
  - «Vista General de Bloques y Ratios».
- «Forzar» en excedentes y en la ficha del alumno, como en el pre-horario de Vercel: ignora el cupo y la especialidad, deja la asignación marcada y la consolidación la respeta.
- Motor de autoasignación por puntuación (como el de Vercel):
  - junta a los hermanos;
  - premia el día y el bloque pedidos;
  - penaliza asignar necesidades especiales a un profesor sin Terapia.
- «Actividad reciente» en el Panel General: historial de las acciones del módulo.
- Disponibilidad del profesor por semana: jornada distinta o día libre en una semana concreta, sin tocar el horario del periodo. Se gestiona en Horario curso, Horario diario y Parámetros.
- Migración `20260925_000008_auditoria_actividad_semanas`.

## 2.1.0 — 2026-09-25

- Pantallas del Loom y de Vercel que faltaban:
  - Alumnos: tabla con semáforo de pagos y ficha.
  - Lista de Espera: cola inteligente y «Buscar Cupo», que asigna la plaza en el horario curso.
  - Finanzas: mensualidades, cobros, atrasos, tasa de cobro y remesa CSV.
  - Inscripciones: configuración de la ficha y formulario de alta con consentimientos.
- «Cumpleaños Hoy» en el Panel General.
- Migración `20260925_000007` (pagos, configuración de ficha y consentimientos).
- Fuera del menú: Pool Tetris, Agenda, Grupos, Credenciales QR e Incidencias. Se retira el kiosco público y se borran las vistas y acciones antiguas que ya no se usaban.

## 2.0.0 — 2026-09-25

- Programa Creador Playoff: Panel General, Temporadas y parámetros, Cribado, Horario curso, Horario de uso diario, Control de asistencia, Clases de apoyo y Esquema Playoff, con el aspecto de los prototipos del cliente.
- Curso regular e intensivos de verano como periodos con parámetros propios; se puede copiar la configuración del curso a los intensivos.
- El cribado se confirma en el horario curso de franjas encadenadas, con altas y bajas con fecha. El horario de uso diario se proyecta desde el horario curso.
- Las ausencias avisadas liberan la plaza del día, que se puede reasignar a apoyo, a un cambio puntual o a una recuperación.
- Sincronización con la BD Playoff (exportación Excel, CSV, JSON o XML) con previsualización de altas, bajas y cambios.
- Permiso `natacion_asistencia.datos_sensibles` para necesidades especiales, contactos y notas de llamada.
- La tarea de seguimiento de faltas cuenta también la asistencia diaria nueva.
- Pool Tetris, Agenda y Grupos se mantienen en el menú, al final.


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
