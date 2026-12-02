# Changelog `work_reports`

## 2026-09-25

### Normalización UIX del planificador
- Los controles de campos, choices, botones e insignias pasan por las primitivas del core; los estados de parada usan acentos semánticos Theme V2 en lugar de una paleta local.
- Clientes, plantillas, prioridades y tareas declaran CoreSelect con ids/names estables; cliente usa búsqueda PineUI. Los selects `x-for` mantienen el motor nativo y la primitive visual.
- Se conservan rutas, permisos, actions y payloads explícitos; la prueba `tests/planner_uix_contract_test.js` protege ese contrato.
- El auditor focal pasa de 139 a 104 hallazgos del módulo y deja planner en cero desviaciones strict de campos, botones e insignias, sin rebaseline.

## 2026-07-30

### Contrato ZIP
- El panel de cliente se expone desde `mounts/`, como exige el contrato de módulos externos.

## 2026-07-24

### Tareas de ruta ejecutables desde móvil
- El planificador deja de limitar la operativa a un único plan diario: una fecha puede tener varias tareas.
- Cada tarea admite equipo, puntos ordenados, uno o varios formularios generales o por punto y estados comprensibles de ejecución.
- Se incorporan borradores, adjuntos, entrega, devolución con motivo y aprobación desde una bandeja CRM.
- La app móvil recibe el módulo dinámicamente y ofrece lista de rutas asignadas, mapa de recorrido, apertura en Google Maps y ejecución de los formularios asociados.
- Al aprobarse todos los formularios obligatorios de una tarea, esta se cierra automáticamente.

## 2026-07-25

### Partes libres oficiales y móvil
- Se incorporan tres partes libres base para intervenciones técnicas, logística/desplazamientos y visitas/revisiones no planificadas.
- El técnico puede registrarlos desde CRM o Flutter con destino, contacto, ubicación, horarios, kilómetros, evidencia y formulario dinámico, sin forzar una relación previa con cliente o ruta.
- Los partes libres pasan por la misma bandeja de revisión: se aprueban o devuelven con nota; la devolución se puede corregir y reenviar sobre el mismo registro.
- El adaptador móvil corrige la consulta de rutas asignadas y expone las operaciones de plantillas, partes libres, adjuntos, envío y corrección.

### Dashboard compuesto con el Core
- Se concentra la entrada del módulo en `Partes de trabajo`; el resto de operaciones se accede desde su menú superior.
- Todas las vistas staff reutilizan el mismo hero de módulo; la navegación ya no exige volver al resumen ni replica una barra secundaria.
- El historial de partes abandona la tabla local y adopta CoreList con filtros, columnas persistentes, paginación y acción de detalle al hover.
- Planificador y Entregas adoptan también el chrome CoreList; la revisión detallada de una entrega se abre de forma explícita desde su fila.
- El resumen adopta el layout editable común y Apache ECharts mediante el contrato del Core, con widgets de indicadores, estado de rutas, entregas, planificación próxima y actividad reciente.
- Se elimina la variante de dashboard estática/local para conservar los perfiles visuales y el comportamiento de los paneles existentes del CRM.

### Corrección de duplicados y formularios fantasma en planner
- El alta de paradas en el planificador ahora reutiliza el mismo punto si recibe dos POST idénticos en una ventana corta, evitando la duplicación persistida por doble envío.
- La UI bloquea reentradas mientras una parada se está guardando.
- Al eliminar una parada sin entregas iniciadas, también se eliminan sus asignaciones de formularios para que no queden referencias huérfanas en la ruta.

### Historial de tareas en cliente
- Una tarea puede asociarse a un cliente principal desde el planificador.
- El perfil 360 del cliente muestra tareas relacionadas directamente o por sus paradas.
- Se contabilizan las horas netas de los partes con entrada, salida y pausa, sin inventar duración cuando no hay marcajes completos.

### Ejecución de rutas por miembro
- Se añade la bandeja CRM limitada `work_reports_my_tasks` para completar rutas asignadas sin exponer planificación ni configuración.
- Publicar una ruta avisa a cada miembro por notificación Core y correo encolado; añadir un miembro a una ruta ya publicada emite el mismo aviso solo a ese nuevo miembro.
- La migración `20260725_000007_delivery_per_member` hace únicas las entregas por formulario y operario, evitando sobrescrituras entre miembros.

## 2026-06-02

### Plantillas SAT semilla y dependencias
- El módulo queda listo para arrancar en entornos SAT sin diseñar toda la estructura desde cero tras instalar.
- Se añade `lib/template_fields.php` para normalizar el contrato de campos de plantilla.
- `save_work_report_template` sanea y persiste:
  - `key`
  - `placeholder`
  - `help`
  - `depends_on`
- `work_reports_admin` permite editar claves internas, ayudas y dependencias simples de visibilidad.
- `work_reports_create` deja elegir plantilla activa y renderiza bloques opcionales según checks previos.
- `work_reports_list` oculta en detalle los campos dependientes no activados.
- `install.mysql.sql` y `install.sqlite.sql` siembran 5 plantillas base orientadas a SAT.

## 2026-05-29

### Planificador diario geoespacial operativo
- El módulo consolida planificador diario visual sobre Leaflet con:
  - mapa operativo,
  - menú contextual,
  - destinos con icono y color,
  - QR de ruta y de destino,
  - enlace directo a creación de parte desde cada destino.
- El ciclo queda enlazado por `plan_point_id` para cerrar ejecución desde el propio plan.
