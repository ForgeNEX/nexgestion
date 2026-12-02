# Modulo `work_reports`

## Resumen
- Nombre: `Partes de Trabajo`
- Slug: `work_reports`
- Objetivo: planificar rutas/destinos en mapa y ejecutar partes de trabajo vinculados a esos destinos.
- Estado actual: operativo en CRM y móvil: planificación por tarea, equipo, ruta, formularios y revisión de entregas.

## Documentacion local del modulo

- Estado técnico estable: `modules/work_reports/README.md`
- Hitos del módulo: `modules/work_reports/CHANGELOG.md`
- Continuidad inmediata del módulo: `modules/work_reports/BITACORA.md`

## Alcance funcional implementado

### 1) Plantillas de partes
- Vista: `work_reports_admin` (`views/admin_templates.php`).
- Permite crear/editar estructura JSON de campos para parte dinamico.
- Cada campo soporta:
  - `key` interna estable,
  - `placeholder`,
  - `help`,
  - dependencia simple `depends_on` hacia un campo `check`.
- El instalador siembra 5 plantillas SAT base:
  - mantenimiento preventivo/correctivo,
  - soporte tecnico en cliente,
  - montaje e instalacion,
  - diagnostico y presupuesto,
  - puesta en marcha y formacion basica.
- Action:
  - `save_work_report_template` (POST).

### 2) Creacion y listado de partes
- Vistas:
  - `work_reports_create` (`views/create.php`) para alta de parte.
  - `work_reports_list` (`views/list.php`) para historial.
- Flujo:
  - selector de plantilla activa en la propia vista de alta,
  - alta de parte con datos estructurados (`data_json`),
  - visibilidad condicional de preguntas opcionales segun checks previos,
  - evidencia de fotos por upload action,
  - soporte de `plan_point_id` para cerrar ciclo desde planificador.
- Actions:
  - `save_work_report` (POST),
  - `upload_report_photo` (POST).

### 3) Planificador diario con mapa
- Vista: `work_reports_planner` (`views/planner.php`).
- Capacidades:
  - plan por fecha (`work_route_plans`),
  - destinos/puntos (`work_route_plan_points`) con:
    - prioridad,
    - cliente relacionado,
    - tecnico asignado,
    - estado (`pending|in_progress|completed|blocked`),
    - orden manual (drag/drop),
    - estilo visual de marcador (`marker_icon`, `marker_color`).
  - click derecho en mapa y en punto (context menu via `CorePines`):
    - agregar destino aqui,
    - iniciar ruta desde aqui,
    - centrar,
    - abrir ruta multipunto,
    - generar QR de ruta,
    - editar destino,
    - abrir destino en Google/Apple/OSM,
    - QR de destino,
    - eliminar destino (estado bloqueado).
  - pantalla completa del lienzo de mapa.
  - geocodificacion por direccion (Nominatim).
  - crear parte desde destino (`Nuevo parte`) con deep-link a `work_reports_create`.

### 4) Ejecución de tareas y revisión
- Una fecha admite varias tareas independientes; cada una conserva su equipo, ruta, estado y resultado.
- Una tarea puede tener un cliente principal; el perfil de ese cliente muestra su historial de tareas, incluidas las que se relacionaron por una parada concreta.
- El responsable puede asignar miembros y formularios reutilizables a toda la tarea o a un punto concreto.
- Cada asignación conserva una instantánea de su formulario y genera un borrador/entrega independiente por trabajador.
- La app móvil muestra las rutas asignadas, el mapa de puntos ordenados, la apertura de navegación externa, los formularios y adjuntos.
- Las entregas entran en `work_reports_inbox`: se aprueban o devuelven con una indicación visible para el trabajador. Al aprobar todos los formularios obligatorios, la tarea queda cerrada.
- El historial del cliente calcula las horas netas registradas en los partes asociados a sus paradas: entrada menos salida y pausa declarada.

### 5) Partes libres no planificados
- Vista CRM: `work_reports_free_report`; el técnico puede registrar una intervención oficial sin cliente, tarea ni ruta previa.
- Se instalan tres tipos base con `usage_scope = free`: intervención técnica, logística/desplazamiento y visita/revisión.
- El trabajador declara manualmente destino, contacto, dirección, origen, horarios, kilómetros y ubicación opcional; los adjuntos usan el almacenamiento del módulo.
- Los partes se crean con `report_kind = free` y estado `submitted`, se revisan desde `work_reports_inbox` y pueden aprobarse o devolverse. Una devolución queda visible en `Mis tareas asignadas` y permite corregir el mismo parte sin crear un duplicado.
- La app móvil consume las operaciones `free_templates`, `free_reports`, `upload_free_attachment` y `submit_free_report` del adaptador `staff_mobile`.

## Vistas y permisos (manifest)
- `work_reports_dashboard` -> `ver_propios|ver_todos`
- `work_reports_admin` -> `gestionar_plantillas`
- `work_reports_list` -> `ver_propios|ver_todos`
- `work_reports_create` -> `crear`
- `work_reports_planner` -> `ver_todos|crear`
- `work_reports_inbox` -> `ver_todos`

### Dashboard operativo
- `work_reports_dashboard` es la única entrada de menú del módulo. Sus accesos a Planificador, Historial, Entregas y Configuración viven en la navegación superior de la propia vista.
- `views/partials/module_hero.php` centraliza esos accesos en el hero común de todas las vistas staff del módulo, con el destino actual marcado como activo.
- La superficie reutiliza `module_hero.php`, `views/partials/core_dashboard_grid_editor.php`, `CoreDashboardGrid` y gráficas declarativas `data-crm-chart="echarts"` del Core.
- El perfil visual se persiste por usuario bajo el scope `work_reports_dashboard`, separado por breakpoint. No mantiene un dashboard local ni carga librerías de gráficas propias.

### Historial de partes
- `work_reports_list` compone su tabla con CoreList: toolbar, filtros, selector de columnas, paginación y acciones de fila mantienen el chrome estándar del CRM.
- La consulta, filtros y detalle de un parte siguen siendo responsabilidad del módulo; CoreList solo gobierna la superficie y preferencias locales de columnas.

### Bandejas operativas
- El listado de tareas de una jornada y la bandeja de entregas usan el mismo chrome CoreList: toolbar, tabla, paginación y acciones de fila visibles al hover.
- Entregas abre el detalle seleccionado bajo la tabla para revisar respuestas, adjuntos y decisión sin cargar todas las fichas a la vez en la vista inicial.

### Contratos UIX del planificador
- Estado revisado de esta superficie:

  | Familia | Estado | Evidencia / frontera |
  | --- | --- | --- |
  | Campos, elecciones, acciones e insignias del planificador | `adopted` | `views/planner.php`; `tests/planner_uix_contract_test.js` |
  | Selects con catálogo PHP estable del planificador | `adopted` | CoreSelect con `id`/`name`; búsqueda PineUI para clientes |
  | Responsable e icono de marcador | `compatible` | Select nativo + CoreField porque Alpine materializa sus opciones con `x-for`; ver prueba focal |

- Los campos, choices, acciones e insignias del planificador usan `ui_field_classes()`, `ui_button_classes()` y `ui_badge_classes()`; el estado de cada parada expresa sus acentos semánticos mediante Theme V2/CoreStates.
- Los catálogos estables de clientes, plantillas, prioridades y tareas declaran CoreSelect con `id`/`name`; clientes habilita búsqueda PineUI y los selects pequeños permanecen en el motor nativo.
- Responsable e icono de marcador conservan selects nativos con la primitive de campo: Alpine genera sus opciones con `x-for`, por lo que no se montan como un catálogo estático de CoreSelect.
- Names serializables añadidos a controles fuera de formulario no alteran las cargas: el planificador sigue creando `FormData` explícitos con los mismos campos y endpoints.
- La regresión focal es `tests/planner_uix_contract_test.js`.

## Acciones (manifest)
- `save_work_report_template`
- `save_work_report`
- `upload_report_photo`
- `save_work_route_plan`
- `save_work_route_point`
- `set_work_route_point_status`
- `reorder_work_route_points`
- `update_work_route_point_position`
- `update_work_route_point_meta`
- `save_work_route_members`
- `save_work_route_form_assignment`
- `review_work_route_delivery`

## Datos y migraciones

Tablas principales:
- `work_report_templates`
- `work_reports`
- `work_route_plans`
- `work_route_plan_points`
- `work_route_plan_members`
- `work_route_form_assignments`
- `work_route_form_deliveries`

Migrations relevantes recientes:
- `20260529_000002_add_route_plans` (mysql/sqlite)
  - agrega planificador y vinculo `work_reports.plan_point_id`.
- `20260529_000003_add_route_point_marker_style` (mysql/sqlite)
  - agrega `marker_icon` y `marker_color`.
- `20260724_000005_route_task_execution` (mysql/sqlite)
  - incorpora estados de tarea, equipo, asignación de formularios y entregas revisables.
- `20260724_000006_allow_multiple_route_tasks` (sqlite)
  - elimina la restricción de una única tarea por fecha.
- `20260725_000007_link_route_tasks_to_client` (mysql/sqlite)
  - añade el cliente principal de la tarea e índice de consulta para su historial.
- `20260725_000008_free_reports` (mysql/sqlite)
  - distingue plantillas planificadas/libres y añade los metadatos manuales de partes libres.
- `20260725_000009_free_report_review` (mysql/sqlite)
  - añade devolución/aprobación, nota y auditoría de revisión a los partes libres.

## Integraciones core consumidas
- `core.geo.leaflet`:
  - render de mapa y manejo de marcadores/rutas.
- `core.qr`:
  - QR de ruta multipunto y de destino individual.
- `core-pines`:
  - toast y context menu visual consistente con shell.
- Adaptador móvil modular:
  - `api/staff_mobile.php` expone únicamente las operaciones y los datos del trabajador autenticado para CRM Flutter.

## Contratos operativos
- Interno (staff/HTMX):
  - `router.php?view=work_reports_planner`
  - `router.php?view=work_reports_planner&action=<...>`
  - `router.php?view=work_reports_create`
- Regla:
  - no exponer endpoints directos de modulo como contrato externo.

## Ejecución por operarios
- `work_reports_my_tasks` es la vista limitada para grupos con `ver_propios`: muestra solo rutas donde el usuario es miembro o responsable de una parada.
- La publicación de una ruta, o la incorporación posterior de un miembro a una ruta publicada, crea una notificación Core y encola el correo transaccional correspondiente.
- Las entregas se almacenan por pareja `form_assignment_id + submitted_by`; dos miembros no comparten ni sobrescriben un mismo borrador.

## QA minima recomendada
1. Crear dos tareas en una fecha, asignar un miembro y formularios de tarea/punto.
2. Agregar 3+ destinos, reordenarlos y validar persistencia.
3. En móvil, abrir la ruta, completar un formulario, guardar borrador y enviar entrega con adjunto.
4. Revisar la entrega desde la bandeja; devolverla y verificar la corrección; aprobarla y confirmar el cierre cuando no quede ningún obligatorio.

## Pendientes sugeridos
1. Historico de planes por rango de fechas con filtros por tecnico/estado.
2. Bloque de metricas (cumplidos, bloqueados, tiempo medio por destino).
3. Exportacion diaria de plan (PDF/CSV) y snapshot de ruta.
4. Notificaciones al tecnico asignado cuando cambia estado o ruta.
