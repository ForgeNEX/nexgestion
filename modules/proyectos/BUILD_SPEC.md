# PROYECTOS · Gestión de proyectos de clientes (roadmap + cronograma)
## BUILD SPEC — contrato de generación (leer ANTES de escribir código)

Módulo NEXGESTION slug `proyectos`, prefijo de vistas `proyectos_`, prefijo de
tablas `pj_`, prefijo de funciones `pj_`. UI 100% en español, formatos es-ES:
fechas `DD/MM/YYYY` (`pj_date_es`), dinero `1.500,00 €` (`pj_money`), horas
`12,5 h` (`pj_horas_fmt`). En BD siempre ISO (`Y-m-d`) y decimales con punto.

**Referencia de patrones (leer como plantilla, son el estándar):**
- `/workspace/proyectos/includes/*.php` — API pj_* YA creada: usarla SIEMPRE, no redefinir.
- `/workspace/gestion_obras/PATTERNS.md` — esqueletos de vista/acción/export/kanban/tabs (adaptar go_→pj_).
- `/workspace/gestion_obras/views/proyecto_detalle.php` — tabs + Gantt CSS.
- `/workspace/EXTERNAL_DEV_GUIDE.md`, `/workspace/STACK_CORE_UI.md`.

## Reglas duras (idénticas a gestion_obras salvo prefijos)

1. **NO implementar roles/seguridad propios.** Vistas: `pj_require('ver');`
   (stub en includes/permissions.php). Acciones staff: `require _guard.php`
   (guard con degradación a preview si no existe el core, patrón email_studio).
2. **Contrato de acciones del router**: array devuelto → flash + re-render (HX)
   o JSON (fetch). Éxito de form de página → `header('HX-Redirect: ...&saved=1'); return;`
   Errores → `return ['errors'=>[campo=>msg],'old'=>$_POST]`. Acciones que emiten
   body propio (export/PDF/JSON manual) → emitir y `return;` (NUNCA doble JSON).
   Todo fetch JS a acción debe ir SIN cabecera HX-Request para recibir JSON.
3. **Vistas**: docblock + `require_once __DIR__.'/../includes/ui.php';` +
   `pj_require('ver');` + `$flash = $module_action_result ?? null;`. Sin require
   de db.php. Root `<div data-module-root="proyectos" x-data>`. Al final
   `<?= pj_shared_js() ?>`.
4. **Listados**: form de filtros FUERA de la región `#pj-<x>-region`;
   `hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"`
   sobre `?partial=table`, swap outerHTML. Paginación `pj_pagination`, orden
   `pj_th`, chips `pj_chips`, KPIs clicables `pj_kpis`.
5. **JS**: delegación de eventos en `document`, guards `window.__pjXInit`,
   `<script data-fragment-script="pj-...">`. Iconos lucide (no bindear con
   `:data-lucide`). Charts: `<div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfg)) ?>" style="min-height:240px">`.
6. **Portabilidad SQLite/MySQL OBLIGATORIA**: jamás `datetime('now')`,
   `date('now'...)`, `strftime`, `julianday`, `||` concat en SQL. Usar SIEMPRE
   `pj_sql_now($pdo)`, `pj_sql_today($pdo)`, `pj_sql_date_add_days($pdo,expr,n)`,
   `pj_sql_month_expr($pdo,col)`, `pj_sql_datediff($pdo,a,b)`, `pj_sql_concat($pdo,...)`
   de includes/helpers.php, o calcular la fecha en PHP y pasarla como parámetro
   (preferido). Smoke test antes de cerrar: grep de esas funciones fuera de helpers.
7. Todo `target="_blank"` lleva `hx-boost="false"` delante.
8. El Tailwind compilado de producción NO tiene clases arbitrarias (`w-[768px]`),
   ni utilidades de grid complejas, ni `pl-10`: usar style inline en esos casos.
9. Auditoría en mutaciones relevantes: `pj_audit($proyectoId,$entidad,$id,$accion,$campo,$old,$new)`
   — PRIORIZAR cambios de fechas, responsables y dependencias (requisito).
10. Notificaciones: `pj_notify($userId,$tipo,$titulo,$mensaje,$link,$clave=null)`
    (inserta pj_notificaciones + core_notify() si existe). Notificar: asignación/
    reasignación de tarea, entrega entregada/aprobada (al equipo), riesgo alto,
    recordatorios de jobs.
11. `php -l` limpio. Sin mbstring extendida. Probar con harness CLI
    (`php tools/render_view.php <vista>`), NUNCA borrar `_mascotas_preview.db`.
12. Confirmación antes de acciones destructivas (pjConfirm) y toast tras cada
    acción (pjToast / pj_flash_toast / pj_saved_toast).

## API de includes (creada en la ola 1 — el resto de olas la CONSUME)

- **helpers.php**: s() ya global; pj_setting_get/set, pj_notify, pj_audit,
  pj_current_user_id/name, pj_users_options() (users core), pj_clients_options(),
  pj_client_name($id), pj_fetch($tabla,$id), pj_date_es, pj_datetime_es, pj_money,
  pj_pct, pj_horas_fmt, pj_dec, pj_days_until, pj_ago, pj_sql_* (portabilidad),
  pj_sort/pj_per_page/pj_paginate/pj_qs (listados),
  catálogos `[clave=>['label','color','icon']]`: pj_fases, pj_saludes,
  pj_estados_tarea, pj_prioridades, pj_tipos_hito, pj_estados_hito,
  pj_probabilidades, pj_impactos, pj_estados_riesgo, pj_estados_revision,
  pj_cadencias, pj_colores_iniciativa, pj_tipos_plantilla, pj_origenes_horas.
- **integraciones (en helpers.php)**: pj_core_task_create(array) (detección de
  tabla candidata tasks/crm_tasks/... — patrón gestion_obras), pj_core_event_create(array)
  (candidatas events/calendar_events/core_events/citas — proyección directa además
  del calendar provider; devuelve tabla o null), pj_core_tickets($clientId) (lista
  tickets del cliente desde tabla candidata tickets/crm_tickets/support_tickets;
  [] si no hay), pj_media_list($entityType,$entityId) y pj_media_options()
  (core_media si existe). TODAS devuelven null/[] sin romper si el core no
  expone la tabla (y la UI lo dice honestamente: "módulo X no disponible").
- **plan.php (motor)**: pj_avance_proyecto($pdo,$pid) (% global ponderado por
  horas estimadas; subtareas→tarea si avance_auto), pj_recalc_avance_tarea,
  pj_camino_critico($pdo,$pid) (ids en el camino más largo por dependencias+duraciones),
  pj_replan_cascade($pdo,$pid,$tareaId) (si una fecha se mueve, empuja las
  dependientes que arranquen antes del fin de su predecesora; devuelve nº
  movidas; audita), pj_carga_equipo($pdo,$filtros) (por usuario: total/hechas/
  pendientes/vencidas/horas asignadas/% sobre el total; suma % = 100),
  pj_salud_calcular($pdo,$pid) (verde/ámbar/rojo por tareas vencidas, hitos en
  riesgo, desviación horas y baseline), pj_desviacion_baseline($pdo,$pid),
  pj_prediccion_fin($pdo,$pid) (ritmo real: avance/semana → fecha estimada),
  pj_bloqueos($pdo,$pid) (tareas que frenan a otras), pj_horas_resumen($pdo,$pid).
- **ai.php (motor IA)**: pj_ai_available(), pj_ai_llm($messages,$opts) (usa
  \App\AI\AIEngine si existe src/AI/AIEngine.php y hay key; si no → ['ok'=>false]),
  pj_ai_generar_plan($texto,$params) — SIEMPRE devuelve plan válido: intenta LLM
  con prompt JSON-estricto; si falla, motor heurístico (parsea plazo "N semanas",
  "N desarrolladores", tipo por keywords web/tienda/crm/app/automatización/
  marketing; plantillas base internas de fases/tareas/horas por tipo; reparte
  fechas laborables según devs × horas_dia_efectivas; estimacion_semanas; aviso
  "plazo no realista" si plazo_usuario < estimación; motor:'heuristico'|'llm').
  pj_ai_iterar_plan($draft,$instruccion) (añade/quita fases o tareas, acorta/
  alarga plazo, renombra — heurístico + LLM si hay), pj_ai_resumen_estado($pdo,$pid)
  (texto NL con datos reales), pj_ai_acta_revision($pdo,$pid),
  pj_ai_chat($pdo,$pid,$pregunta) (intents por patrón: qué falta para hito X,
  tareas vencidas, quién está sobrecargado, cuándo acaba… honesto si no sabe),
  pj_ai_sugerir_replan($pdo,$pid). Formato del plan JSON = pj_plantillas.estructura
  (ver install.sqlite.sql) + claves fecha_inicio, estimacion_semanas, avisos[].
- **ui.php**: pj_page_header, pj_kpis, pj_tabs, pj_chips, pj_th, pj_th_plain,
  pj_pagination, pj_badge($cat,$clave), pj_avatar($userId|$nombre), pj_btn,
  pj_empty, pj_label, pj_field_error, pj_input_cls, pj_flash_toast, pj_saved_toast,
  pj_progress_bar($pct,$color), pj_semaforo($salud), pj_carga_bar($pct,$umbral),
  pj_shared_js() (pjToast, pjConfirm, pjPost(url,data,cb) fetch JSON con
  Same-Origin, re-init lucide en htmx:afterSwap).
- **export.php**: pj_export_menu($actionUrl,$extra,$label), pj_export_emit($fmt,
  $nombre,$cabecera,$filas,$meta) CSV/XLS/PDF-print, pj_export_period($_GET)
  → [desde,hasta,etiqueta] (día/mes/año/rango), pj_pdf_shell($titulo,$html,$meta).

## Jerarquía de datos

proyecto → iniciativas (andariveles del roadmap) → listas de tareas → tareas →
subtareas (parent_id). Hitos/entregas cuelgan de proyecto (opcional iniciativa).
El roadmap es DELIBERADAMENTE ligero (iniciativas+hitos+fases); el detalle vive
en el cronograma. Clientes = tabla core `clients`. Equipo = tabla core `users`.

## Especificación por vista

### proyectos_dashboard (dashboard.php)
KPIs: proyectos activos, % avance medio, hitos próximos 30d, tareas retrasadas,
tareas sin responsable, riesgos activos (por nivel), horas mes vs presupuestadas.
Charts ECharts: barras % avance por proyecto, línea horas acumuladas por semana,
pastel distribución de carga por persona; semáforos de salud por proyecto
(pj_semaforo). Lista hitos próximos + tareas vencidas + riesgos altos + panel de
notificaciones del módulo (notif_read/notif_read_all). Filtro período
(día/semana/mes/año/rango, defecto mes actual) y por cliente → afecta KPIs
(partial `#pj-dash-region`). Criterios de éxito del proyecto visibles con su
cumplimiento (campo criterios_exito + avance). Export dash_export.
Auto-refresh cada 60s del partial.

### proyectos_roadmap (roadmap.php) — SECCIÓN 1
Listado/tablero de proyectos: nombre, cliente, responsable (avatar), fase
(badge), salud (semáforo), fechas, % avance (pj_progress_bar), nº hitos.
Búsqueda en vivo + filtros cliente/estado(salud)/responsable/fase + chips.
Cada fila expandible (Alpine) → mini-Gantt de alto nivel del proyecto:
línea temporal por MESES entre fecha_inicio y fecha_fin; una barra por
iniciativa (color, responsable) posicionada por sus fechas; hitos como
rombos ◆ en su fecha; clic en iniciativa → cronograma filtrado
(`view=proyectos_cronograma&pid=X&ini=Y`). Barras CSS con style inline
(left/width % calculados en PHP). Botones: Nuevo proyecto (form), Crear desde
plantilla (modal selector → form con plantilla_id), Ver cronograma, Ver detalle,
Exportar (roadmap_export: PDF estado/CSV/XLS por período). Eliminar con confirmación.

### proyectos_form (proyecto_form.php)
Alta/edición: nombre*, cliente (select con búsqueda de clients core)*, objetivo,
responsable (users)*, decisor, fechas inicio/fin objetivo, fase, salud,
presupuesto importe y horas, criterios de éxito, cadencia de revisión +
próxima revisión, plantilla opcional (si plantilla_id o ?plantilla=N → al crear
se aplica pj_plantilla_aplicar: precarga iniciativas/listas/tareas/hitos
desplazados desde fecha_inicio). Validación: nombre+cliente+responsable;
fin > inicio. Errores inline + old. Éxito → HX-Redirect al detalle.

### proyectos_detalle (detalle.php) — tabs con `?tab=`
Cabecera: nombre, cliente (link a su ficha si el core la expone: solo texto),
responsable, fase editable rápida (proyecto_fase), semáforo, avance global,
fechas, botones [Cronograma] [Resumen IA (ia_resumen → modal texto)] [Guardar
como plantilla] [Exportar]. Tabs (todas las forms llevan `&tab=`):
- **resumen**: objetivo, criterios de éxito, iniciativas (CRUD inline:
  iniciativa_save/delete con color y responsable), predicción IA de fin
  (pj_prediccion_fin) + desviación vs baseline + bloqueos detectados,
  próxima revisión, últimos movimientos (auditoría).
- **entregas** (SECCIÓN 3): tabla hitos/entregas: nombre, tipo, fecha, estado,
  requiere_aprobacion, docs adjuntos. hito_save/delete/estado (entregado→
  notifica equipo; aprobado ídem). Adjuntar documento: doc_save (media_id de
  core_media si hay, o URL) / doc_delete.
- **riesgos** (SECCIÓN 4): tabla con prob/impacto/nivel automático coloreado
  (1-2 verde, 3-4 ámbar, 6-9 rojo), mitigación, responsable, estado; filtros
  nivel/estado. riesgo_save recalcula nivel y si pasa a alto (≥6) → pj_notify
  al responsable del proyecto. riesgo_delete con confirmación.
- **revisiones** (SECCIÓN 5): cadencia + próxima revisión (edita pj_proyectos,
  crea evento core si pj_core_event_create), decisor. Historial de revisiones:
  programar (revision_save), registrar acta con decisiones (revision_acta,
  timestamp+autor), borrador IA (revision_ia → rellena textarea con
  pj_ai_acta_revision). revision_delete.
- **horas** (SECCIÓN 6): presupuesto del proyecto (importe y/o horas,
  presupuesto_save, solo gestionar); timesheet: alta manual (fecha, tarea del
  proyecto, horas, nota) horas_save + CRONÓMETRO Alpine (start/stop → al parar
  precarga el form con las horas transcurridas, origen cronometro);
  histórico filtrable por tarea/persona/rango; acumulado vs presupuestadas con
  desviación y barra; horas_delete; export horas_export (día/semana/mes/año).
  AVISO VISIBLE: "Registro interno — no se envía a Facturas".
- **notas**: pj_notas con timestamp y autor (nota_save/nota_delete).
- **tickets**: tickets del cliente (pj_core_tickets) con vincular/desvincular
  (ticket_link/ticket_unlink); si el core no expone tickets, mensaje honesto.
- **auditoria**: log filtrable (quién/qué/cuándo), cambios de fechas,
  responsables y dependencias destacados.
- Asistente conversacional (Premium): caja de chat flotante o sección en
  resumen → ia_chat (fetch JSON, historial en Alpine).

### proyectos_cronograma (cronograma.php) — SECCIÓN 2
`?pid=X` obligatorio (selector de proyecto si falta). Cabecera compacta +
[Guardar baseline] (baseline_save: congela snapshot; muestra comparación
plan vs real en Gantt con marcas). Conmutador de VISTA sin recarga
(`?modo=gantt|kanban|lista|cal` sobre partial `#pj-cron-region`):
- **gantt**: filas = iniciativa → lista → tarea → subtarea (indentadas);
  columnas por semanas/días entre min y max fecha; barra por tarea (color
  estado; borde rojo si en camino crítico pj_camino_critico; icono candado si
  tiene dependencias; rombo por hito). Barra baseline (gris fina) si hay.
  Dependencias: lista "espera a #id" en tooltip/celda. Al editar fechas
  (modal tarea_save) → pj_replan_cascade re-planifica dependientes y el flash
  informa "N tareas re-planificadas". Botón sugerencia IA (ia_replan).
- **kanban**: columnas Por hacer/En curso/En revisión/Hecho; drag&drop
  (fetch tarea_move SIN HX-Request, revertir con alert si !ok); card: título,
  proyecto/iniciativa (color), avatar clicable → popover reasignar
  (tarea_asignar), prioridad, fecha límite (roja si vencida), % subtareas.
- **lista**: tabla completa con búsqueda/orden/paginación/chips; edición
  rápida de estado (select inline → tarea_estado) y avatar clicable para
  reasignar; bulk marcar completadas.
- **cal**: calendario mensual (grid PHP 7 cols, navegación ?mes=YYYY-MM):
  tareas por fecha_limite, hitos ◆, revisiones; clic → modal detalle.
Filtros comunes (form fuera de la región): responsable, estado, prioridad,
rango fechas, iniciativa. Modal tarea (Alpine, tarea_save): título*, descripción
(textarea, admite enlaces/checklist markdown simple), asignado* (users con
avatar), seguidores (multiselect), estado, prioridad, fechas, dependencias
(multiselect de tareas del proyecto, valida ciclos en servidor), horas
estimadas, % avance (deshabilitado si avance_auto y tiene subtareas), lista,
iniciativa, parent_id para subtarea. Asignar → pj_notify al asignado + intenta
pj_core_task_create (tarea espejo en módulo Tareas del core; si crea, guarda
nota en auditoría). [Marcar completado] rápido (tarea_estado hecho → avance
100, completada_at, recalcula padre). Añadir subtarea desde la fila.
Export cron_export (CSV/XLS/PDF del plan filtrado).

### proyectos_equipo (equipo.php) — SECCIÓN 8
pj_carga_equipo con filtros proyecto/cliente/rango/estado. Una card por
persona: avatar+nombre, tareas total/completadas/pendientes (y pendientes:
en curso/pendiente/vencida), % de carga sobre el total (suma 100%),
pj_carga_bar (verde equilibrado / ámbar > umbral_carga_alto_pct de la media /
rojo > umbral_carga_pct — umbrales de pj_settings, editables en config),
horas asignadas vs capacidad (capacidad_semanal_horas × semanas del rango).
Resaltado visual del sobrecargado y del que tiene margen (comparativa).
Clic en persona → panel detalle con sus tareas (proyecto, fecha límite,
estado) + botón reasignar por tarea (equipo_reasignar: select persona →
notifica al nuevo responsable) + marcar hecha/no completada. Export
equipo_export (PDF/Excel por día/mes/año/rango). Chart pastel de distribución.

### proyectos_plantillas (plantillas.php) — SECCIÓN 7
Listado por tipo con nº iniciativas/tareas/hitos. Crear/editar (modal o form:
nombre, tipo, descripción + editor JSON simple de estructura con validación
servidor), duplicar, eliminar (confirmación). Botón "Usar" → proyectos_form
con ?plantilla=N. Las plantillas guardan estructura SIN fechas concretas
(offsets en días). proyecto_plantilla (desde detalle) serializa un proyecto
real a plantilla.

### proyectos_ia (ia_generador.php) — ⭐ FUNCIÓN PRINCIPAL
Layout 2 columnas: izquierda chat/entrada ("Describe el proyecto…" + historial
de iteraciones del draft), derecha PREVISUALIZACIÓN EDITABLE del plan.
Flujo: textarea libre → ia_generar (crea pj_ia_drafts, devuelve draft JSON) →
preview renderizada (Alpine): resumen (tipo detectado, estimación en semanas,
aviso si plazo no realista, motor usado heurístico/LLM con honestidad),
iniciativas con listas/tareas/horas editables inline (inputs bindeados al JSON),
hitos. Iterar en lenguaje natural (ia_iterar: "añade fase de pruebas",
"acórtalo a 4 semanas", "quita X") → re-genera y guarda historial en params.
[Confirmar y crear proyecto] → ia_confirmar: pide cliente+responsable+fecha
inicio (mini-form), crea proyecto real completo (iniciativas, listas, tareas
asignables, subtareas, dependencias, hitos con fechas repartidas) y
HX-Redirect al detalle. [Guardar como plantilla] (ia_plantilla). [Descartar]
(ia_descartar). Drafts anteriores listados (retomar/descartar). El JSON editado
en preview se envía en ia_confirmar (campo hidden), no solo el guardado.

### proyectos_config (config.php)
pj_settings: umbrales de carga, capacidad semanal, días aviso hito, horas/día
efectivas del estimador, temperatura IA. config_save. Estado de integraciones
(pj_integration_status: qué tablas core detecta — tareas/eventos/tickets/medios
— con badge disponible/no disponible). Acceso también desde mount admin.settings.

## Mounts / hooks / public

- sidebar_link.php: grupo "Proyectos" (icono kanban-square) → dashboard,
  roadmap, equipo, plantillas, IA (solo para el CORE real; el preview usa el
  sidebar del router).
- dashboard_widget.php: nº proyectos activos + semáforos + hitos 7d (compacto).
- client_panel.php: proyectos del cliente ($client_id en contexto): nombre,
  fase, avance, próximo hito; link al detalle.
- config_button.php: botón a proyectos_config.
- calendar_provider.php: proyecta en `$calendar_provider_context` (month_start/
  month_end) SOLO eventos del rango: hitos (fecha_objetivo), revisiones (fecha),
  fechas límite de tareas no hechas. Payload semántico: id estable
  `proyectos:hito:ID`, title, start, type, source:'proyectos', url al detalle,
  extendedProps {client_id, owner_user_id, kind}.
- hooks ai_customer_block.php / ai_ticket_block.php: bloque texto compacto:
  proyectos activos del cliente, fase, avance, próximo hito, riesgos altos,
  tareas vencidas, siguiente acción recomendada. Ticket: si el ticket está
  vinculado (pj_ticket_links), estado del proyecto vinculado.
- public/status.php: JSON salud autocontenido (require db.php propio si hace
  falta, recuento de tablas portable information_schema/sqlite_master, versión).

## Automatizaciones (includes/jobs.php → pj_run_daily_jobs($pdo))
Idempotentes por clave en pj_notificaciones.clave (UNIQUE):
- tarea llega a su fecha límite HOY → recordatorio al asignado + aviso al
  responsable del proyecto ("¿hecha o no completada?") [tarea_due:ID:fecha]
- tarea vencida sin completar → notif al responsable [tarea_vencida:ID:fecha]
- hito a ≤dias_aviso_hito → aviso al responsable [hito_proximo:ID]
- revisión de estado hoy → recordatorio al decisor [revision_due:ID]
- riesgo pasa a nivel alto → alerta (lo hace riesgo_save, no el job)
- recalcular salud de proyectos activos (pj_salud_calcular → update salud)
db.php del preview llama pj_run_daily_jobs 1 vez por carga (guard por fecha en
pj_settings.jobs_last_run).

## Seed de preview (db/seed.preview.php, guard por COUNT de pj_proyectos)
Usuarios core 1-3 ya existen (añadir 4 'Marta Vidal' y 5 'Diego Serrano' con
INSERT OR IGNORE). 4 proyectos realistas de una agencia de desarrollo
(web clínica en_curso con baseline y desviación; CRM inmobiliaria en
planificacion desde plantilla; automatización facturación en_revision;
tienda online cerrado) sobre clients core existentes; ~8 iniciativas,
~45 tareas con subtareas, dependencias (con camino crítico apreciable),
2-3 tareas vencidas y 1 sin responsable (para el dashboard), hitos en varios
estados (uno próximo ≤7d), riesgos (uno nivel alto), revisiones (una hoy,
actas con decisiones), horas repartidas (~60 registros, desviación visible en
un proyecto), 2 plantillas (web, crm), 1 draft IA de ejemplo, notas, docs
(media_id de core_media sembrada), 1 ticket link si hay tabla. Fechas RELATIVAS
a hoy calculadas en PHP (nada de date('now') SQL), para que el preview viva bien.

## Checklist de cierre por agente
1. `php -l` en cada fichero creado.
2. Vista: renderiza sin warnings vía tools/render_view.php (lo pasa el
   verificador, pero pruébalo si existe).
3. Grep de portabilidad (regla 6) sobre tus ficheros.
4. Ningún `echo json_encode` + `return array` en la misma acción.
5. Acciones destructivas piden confirmación en la UI que las dispara.
