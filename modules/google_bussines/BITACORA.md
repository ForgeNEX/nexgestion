# BITÁCORA · google_bussines

# Relevo 2026-09-24 — UI del listado de fichas

- Hecho: `views/listings.php` usa CoreField con variantes reales, CoreSelect montado en filtros/alta, CoreButton en once acciones, labels asociados, dos roots CorePines Modal y CoreFilePond CSV montado tras portalizar el overlay.
- Preservado: `gb_listings.ver`, acción `listing_save` (`gb_listings.crear`), `listing_delete` (`gb_listings.eliminar`), exportación/import CSV, nombres de archivo/JSON, filtros, `partial=table`, swaps HTMX y `gb-invalid`.
- Preservado: `gb_listings.ver`, `listing_save`/`listing_delete` y sus permisos, export/import, nombres y payloads, filtros, `partial=table`, swaps HTMX, errores `gb-invalid` y límite 5 MB.
- Verificado: test contractual, runtime JSDOM CorePines/FilePond de esta vista, runtimes core, PHP/JS lint y `git diff --check`. Auditoría 818 → 777; vista en cero campos/botones estrictos, sin rebaseline. El test PHP avisa drift preexistente de `20260811_000144_add_notification_attention.sql` y termina OK.
- Pendiente: smoke visual autenticado para foco, CoreSelect, FilePond, alta/importación y filtros HTMX.
- Siguiente paso exacto: revisar el contrato, caller, acciones y pruebas de `modules/recursos_humanos/views/evaluaciones.php` (22 campos y 7 botones estrictos; `rrhh_evaluaciones`), el siguiente corte limpio del ranking. Excluir `modules_lab/` y `docker/`.

# Relevo 2026-09-24 — UI SEO local

- Hecho: `views/seo.php` adopta CoreForm/CoreChoice, CoreSelect nativo, botones e insignias semánticas, barra CoreStates con ARIA y modal CorePines con foco inicial/cierre declarativo. Se asocian labels e IDs accesibles.
- Contrato funcional preservado: permisos y acciones de keywords/competidores/exportación, campos y nombres enviados, `FormData`, región `#gb-seo-region`, refresco parcial y charts. El backdrop ya no cierra el modal según el contrato oficial; Escape lo gestiona CorePines.
- Verificado: `tests/google_bussines_seo_ui_contract_test.php`, PHP lint y auditoría UIX; SEO queda sin hallazgos estrictos de campos/botones/badges, módulo 899 → 818, sin rebaseline.
- Pendiente: smoke visual autenticado del formulario keyword, CoreSelect, comparativa y modal; probar guardar/editar/toggle y refresco parcial en el CRM.
- Siguiente paso: priorizar `energia` (757 hallazgos, 451 no cromáticos en censo global) e inspeccionar contratos y callers antes de escoger vista. Excluir `modules_lab/` y `docker/`.

# Relevo 2026-09-24 — UI de ficha

- Hecho: `views/listing.php` adopta variantes Core de campos y botones, CoreSelect (native/PineUI), selección declarativa Alpine, tabs UIX y completitud CoreStates progress. El hero ya delegaba en `module_hero.php` y se conserva.
- Helpers compartidos verificados: `gb_tabs()` también sirve a `views/reviews.php`; `gb_input_cls()` conserva su API existente y acepta variante/ancho opcionales; `gb_completitud_bar()` lo consumen `views/listings.php`, `views/seo.php` y `mounts/client_panel.php`.
- Verificado: test focal `tests/google_bussines_listing_ui_contract_test.php`, PHP lint de los tres PHP cambiados, auditoría módulo 973 → 899 y `git diff --check` (pendiente de repetir al cerrar). No se modificó la baseline.
- El auditor no sigue `gb_input_cls()` como alias; para que el cero de campos sea evidencia real, la vista consume directamente `ui_field_classes()` y conserva `gb-invalid` como estado transitorio previo.
- Pendiente: revisar visualmente con sesión autenticada la ficha (Datos/Horarios/Historial), selects PineUI/native y HTMX tras guardar; la prueba imprime un aviso preexistente de drift de migración pero termina OK.
- Fuera de alcance: `node tests/ui_selected_render_test.js` falla en el localizador de pestañas fiscales; la prueba espera una cadena `<nav>` distinta al marcado actual de `views/configuracion_facturacion.php`. No se modificó ese archivo ni la prueba; sí pasa la guarda `ui_selected_handwritten_guard_test.php`.
- Siguiente paso exacto: inspeccionar `views/seo.php` (134 hallazgos en el censo actual) con su contrato, acciones y llamadores; seleccionar un corte de primitivas de campos/botones/estados sin tocar catálogo de colores de dominio ni rebaseline.

## Relevo 2026-09-23 — UI de Publicaciones

- Hecho: `views/posts.php` adopta primitivas de campo, botón y selección; tokens Theme V2 y tonos semánticos; prueba focal `tests/google_bussines_posts_ui_contract_test.php`. La vista queda en 0 hallazgos estrictos; módulo 1128 → 973, sin rebaseline. Se preservaron filtros, permisos, payloads, job simulado, calendario, navegación y swaps.
- Límite: no se ejecutó smoke autenticado ni revisión visual en CRM real.
- Siguiente paso exacto: reauditar prioridades y continuar en `crm_gestion_obras`, que lidera ahora con 1104 hallazgos; leer su contexto y contrato UIX, revisar `views/presupuesto_form.php` (58 hallazgos) y callers antes de escoger un lote focal. Mantener inalteradas `modules_lab/` y `docker/`.


## Relevo 2026-09-13 — verificación contra MySQL real

- Hecho: install idempotente y barrido de vistas/acciones contra MariaDB 10.11 real sin errores SQL; corregido `fputcsv` sin `escape` y la lectura sin `??` de `format` en exportaciones.
- Límite: acciones probadas con payload mínimo (validaciones y lecturas), no formularios completos.
- Siguiente paso exacto: comprobar a ojo en el CRM real (sigue pendiente del relevo del 11-sep).

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php google_bussines`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

Decisiones y trampas de la construcción (para quien mantenga el módulo).

## 2026-07-17 · v1.0.0

- **Sin APIs reales en preview:** la sincronización con Google y el análisis
  del radar se SIMULAN de forma determinista (mt_srand con crc32 de
  clave+fecha/semana) para que la demo sea creíble y reproducible. Puntos de
  enchufe reales documentados: `gb_sync_pull_listing()` (cuenta_sync) y los
  drivers de `gb_radar_fuentes()` (includes/radar.php).
- **Capa IA (includes/ai.php):** punto de entrada único `gb_ai_generate()`.
  El proveedor «plantillas» (generador local sin coste) garantiza que TODAS
  las funciones IA operan sin configurar nada; los proveedores externos
  degradan a plantillas automáticamente si no hay clave/saldo/red (con aviso).
  DEEPSEEK_API_KEY existe en el entorno pero la cuenta está sin saldo.
- **Regla del modo manual:** cualquier mutación (datos, horarios, posts,
  fotos, respuestas) sobre una ficha cuya cuenta es `manual` crea además una
  fila en `gb_tareas` con el checklist a aplicar a mano en Google.
- **Completitud:** cacheada en `gb_listings.completitud`; recalcular SIEMPRE
  con `gb_completitud_refresh()` tras mutaciones que la afecten.
- **Tickets CRM:** `gb_core_ticket_create()` detecta en runtime la tabla de
  tickets del core (tickets/crm_tickets/…); en preview cae al fallback
  `gb_tareas` — confirmar el nombre real de la tabla en producción.
- **Imágenes de posts:** viven en `gb_posts.imagen_path` pero se registran
  también en `gb_fotos` para servirlas siempre vía la acción `foto_ver`
  (nunca rutas de disco directas).
- **Publicador/subidor simulados:** al cargar las vistas posts/fotos, los
  elementos programados con fecha vencida pasan a publicado/subida (con
  historial). En producción el cron del core puede llamar a `gb_radar_run()`
  y a estos mismos jobs.
- **SQL portable:** prohibidas las funciones de fecha de SQLite en crudo;
  helpers `gb_sql_*` en includes/helpers.php (lección de gestion_obras: los
  bugs solo aparecen en el MySQL real de producción).
- **install.mysql.sql** generado desde el SQLite con conversor propio
  (TEXT+DEFAULT→VARCHAR(191), columnas de UNIQUE/INDEX→VARCHAR(191), KEY
  dentro del CREATE). Si se regenera, reaplicar esas reglas.
- **Límite de sesión (2 cortes):** la ola 2 original murió entera por el
  límite; el patrón «bis» (agentes que LEEN lo superviviente y casan campos
  en vez de reescribir) funcionó sin retrabajo.

## Relevo 2026-09-24 — configuración

- `views/config.php`: CoreField por tipo, CoreSelect nativo (el selector de
  modelos recibe options dinámicos por Alpine), CoreButton y etiquetas
  accesibles. Sin tocar el helper compartido ni acciones/manifiesto.
- La prueba focal verifica controles, selects, labels, cuatro botones,
  payloads/actions y permisos del manifest. La vista no tiene hallazgos
  estrictos de campo/botón; el módulo queda en 761 sin rebaseline.

Siguiente paso exacto: inspeccionar contrato, callers y ciclo de vida de
`views/radar.php` (104 hallazgos en el censo, archivo limpio); fijar alcance
después de clasificar sus estados de dominio y montajes. Preservar permisos,
payloads y HTMX; excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Radar

- `views/radar.php` sustituye los overlays Alpine locales por dos diálogos
  CorePines accesibles; CorePines gestiona montaje, foco, Escape y cierre.
  CoreForm/CoreChoice/CoreSelect nativo normalizan los controles; las etiquetas
  quedan asociadas y botones/badges consumen primitivas semánticas.
- Se preservan nueve actions y sus permisos, nombres/payloads, recarga HTMX,
  gráfica y resumen del análisis; el texto remoto se asigna con `textContent`.
- `tests/google_bussines_radar_ui_contract_test.php`, PHP lint, runtime CorePines
  Modal, guarda JS/Alpine y `git diff --check` pasan. La vista queda en cero
  hallazgos estrictos de campos/botones/badges; quedan 54 tokens cromáticos por
  clasificar. Censo actual del módulo: 711, sin rebaseline. Smoke visual
  autenticado pendiente.

Siguiente corte: inspeccionar callers, actions/permisos y contratos de
`views/reviews.php` (16 hallazgos estrictos; archivo limpio). No tocar otras
vistas de Google Business modificadas concurrentemente. Excluir
`modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Reseñas y preguntas

- `views/reviews.php` normaliza CoreForm, CoreSelect nativo, CoreSelectable,
  CoreButton, CoreBadge y el modal FAQ con CorePines. Se elimina el overlay
  Alpine duplicado; CorePines recibe montaje, apertura/cierre y foco inicial.
- Labels/IDs y errores FAQ quedan asociados. Las confirmaciones escapan texto
  de autor/pregunta antes de pasarlo al helper que inserta HTML.
- Se preservan los ocho actions, permisos, métodos, campos/payloads, filtros,
  paginación, `partial=table`, targets/swap HTMX y reglas de respuestas IA.
- La prueba focal verifica 32 contratos y las ocho declaraciones
  action/permisos. PHP lint, CorePines contract/runtime, CoreSelect nativo,
  guard JS/Alpine y diff-check pasan. Vista: cero hallazgos estrictos y 31
  cromáticos pendientes. Auditor actual del módulo: 642; sin rebaseline.
  Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, permisos y contratos de
`modules/google_bussines/views/fotos.php` (11 hallazgos estrictos; ruta limpia),
antes de normalizar UI y ciclo de vida. Preservar cambios concurrentes;
excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Fotos

- `views/fotos.php` migra subida múltiple a formulario `FormData` con
  CoreFilePond; CoreSelect/CoreForm normalizan filtros/campos, CoreSelectable
  los filtros de categoría, CoreButton/CoreBadge las acciones/estados, y
  CorePines gestiona menú contextual y modal de programación. CoreDatepicker
  se monta antes del portal del modal.
- Se conservan permisos, endpoints, campos (`listing_id`, `categoria`,
  `fecha_programada`, `fotos[]`), payloads, sugerencias, galería y recarga
  HTMX. Los nombres usados en confirmaciones HTML se escapan.
- Prueba focal: 22 contratos, 5 regresiones y 6 declaraciones
  action/permisos. PHP lint, runtime Alpine/FilePond/CorePines, contratos y
  runtimes compartidos, guarda JS/Alpine y diff-check pasan. Cero hallazgos
  estrictos en la vista; quedan 17 clases cromáticas por clasificar. El censo
  completo del módulo incluye cambios concurrentes; no se reescribió baseline.
  Smoke visual autenticado pendiente.

Siguiente paso exacto: reordenar el radar global de módulos por hallazgos,
cruzarlo con `git status --short` y seleccionar un archivo limpio antes de
leer sus contratos/callers. Preservar cambios concurrentes; excluir
`modules_lab/` y `docker/`.
