# Bitácora · gestion_prospectos_clientes

## Relevo 2026-09-24 — forecast CoreKpiCard

- Hecho: las cuatro métricas de `views/forecast.php` consumen CoreKpiCard compacto con tono neutral; el botón de snapshot usa CoreButton. El importe weighted y los KPI financieros ya no fingen un color de éxito.
- Conservado: fuente/cálculo, etiquetas, acción POST `pipeline_snapshot`, permiso `gpc_forecast.ver`, target `#main-content` y swap `innerHTML`; colores hex de series ECharts siguen siendo configuración de gráfica, no piel de componente.
- Verificado: `tools/forecast_uix_contract_test.php` renderiza un registro con SQLite `:memory:` y valida métricas/manifiesto/HTMX; PHP lint y auditoría UIX pasan. Módulo 36 → 29; baseline intacta.
- Siguiente paso exacto: abrir `captacion_vehiculos/views/form.php` y seguir callers, `BUILD_SPEC.md`, CoreForm/CoreAction, manifest y pruebas del flujo duplicado; normalizar sólo después de identificar cada variante y preservar las ramas de alta/edición. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — Seguimiento UIX/lifecycle

- Hecho: `views/followup.php` adopta CoreButton/CoreSelectable/CoreBadge, acentos semánticos Theme V2 y tokens para interacción/contacto. Se conservan como dato de dominio los colores personalizados de etapa.
- Autorización visible: convertir/reactivar sólo aparece con `gpc_prospects.editar`, permiso real de `prospect_move`. Drag/drop: raíz `data-gpc-followup-root`, listeners locales idempotentes y formulario HTMX declarado `followup_move`, con `id`/`followup_stage_id` y `#main-content`/`innerHTML` preservados.
- Verificado: render SQLite `:memory:` y manifiesto/permisos/payload (`tools/followup_uix_contract_test.php`), ejecución JSDOM de dos montajes/swaps, PHP lint, guard JS/Alpine, vista en cero hallazgos estrictos y `git diff --check`.
- Pendiente: smoke visual autenticado. Siguiente paso exacto: inspeccionar `views/_helpers.php` y callers contrastándolos con `tools/shared_helpers_uix_contract_test.php`; separar shims de preview/colores de negocio de insignias reales y modificar sólo el markup emitido que tenga contrato claro.

## Relevo 2026-09-24 — historial remoto UIX

- `actions/prospect_history.php` adopta CoreBadge/Theme V2 y CoreForm/CoreButton en la respuesta HTML; las respuestas JSON, nombres/IDs y acciones permanecen intactas. Responder nota sólo se muestra con `gpc_prospects.editar`.
- Lifecycle legacy todavía no resuelto: el drawer inserta HTML por `target.innerHTML` sin `htmx.process()`, por lo que el formulario `hx-post` no queda activo. Procesarlo ahora expondría un POST a `#main-content` sin `mode`/`id` que puede renderizar la lista por fallback. No activar ni alterar la ruta hasta acordar el contrato de respuesta.
- `tools/prospect_history_uix_contract_test.php` verifica que el caller y su montaje actual permanecen sin procesamiento parcial; pendiente definir una respuesta/ruta segura y hacer smoke autenticado.

## Relevo 2026-09-24 — notas rápidas del dashboard

- Los dos textareas de los popups «Respondido» y «Servicios» usan `ui_field_classes('textarea', 'md')`; sus labels apuntan a los mismos IDs y desaparece el estilo inline que anulaba Theme/CoreForm.
- Se mantienen la apertura/enfoque JS, IDs, `id`/`note`, `id`/`services`, acciones del manifiesto, permisos y fetch existente.
- Test de contrato/render SQLite `:memory:` sin warnings, PHP lint, guard JS/Alpine, auditoría estricta y diff-check pasan. Dashboard en cero hallazgos de campos; módulo 100 → 98, sin rebaseline.
- Pendiente: smoke autenticado/visual. Siguiente paso exacto: analizar callers y respuesta HTMX de `actions/prospect_history.php` (el siguiente input y botón estrictos, más 16 insignias/paleta) y normalizar sólo la respuesta fragmentaria sin cambiar payload ni target.

## Relevo 2026-09-24 — importador CSV/Sheets

- Hecho: `_prospect_import.php` usa CoreFilePond con `storeAsFile`, accept CSV, un archivo y sin preview de imágenes; el control cliente reproduce los límites efectivos configurados por PHP. Se retiran `DataTransfer` y la segunda dropzone para evitar dos fuentes de estado.
- Se conservan `csv_file`, `sheet_url`, `sheet_urls`, `progress_token`, polling, endpoint `prospect_import_preview`, POST multipart y target/swap. `prospects.php` oculta el enlace y bloquea el branch directo si falta `gpc_prospects.importar`.
- Verificado: test de render SQLite `:memory:`, contratos de handler/manifiesto, tests campañas/cartera/prospectos/Kanban/helpers, PHP lint, runtime CoreFilePond, guarda JS/Alpine, auditor y diff-check. La superficie queda en cero; módulo 106 → 100, sin rebaseline.
- Pendiente: smoke autenticado/visual. Siguiente paso exacto: inspeccionar los dos inputs restantes de `views/dashboard.php` (únicos campos estrictos visibles que devuelve el auditor), asociar labels y variantes sin cambiar sus filtros/acciones.

## Relevo 2026-09-24 — cartera UIX/permisos

- Hecho: `views/clients.php` asocia labels/controles, adopta CoreForm/CoreSelect/CoreBadge/CoreButton y CoreSelectable para el desplegable de filtros. La muestra de color del sector sigue siendo dato de dominio.
- Seguridad de interfaz: alta, edición, borrado y exportación se muestran según `gpc_clients.crear`, `editar`, `eliminar` y `exportar`; la ruta directa `mode=new` sin permiso muestra retorno sin formulario. Los handlers/manifest no cambiaron.
- Test SQLite `:memory:` valida lista/alta/edición, fields/names/payloads/rutas/permisos y navegación HTMX. PHP lint, test focal, auditoría y diff-check pasan. Cartera en cero hallazgos estrictos; módulo 114 → 106, sin rebaseline.
- Pendiente: smoke autenticado/visual. Siguiente paso exacto: inspeccionar callers, acciones y contrato de `views/_prospect_import.php` (3 campos, botón y avisos), asegurar CoreFilePond/HTMX multipart y preservar nombres, payload y swaps.

## Relevo 2026-09-24 — campañas UIX/permiso

- Hecho: `views/campaigns.php` usa CoreForm/CoreSelect/CoreButton, insignias Theme V2, CoreKpiCard y paleta `ramp` de ECharts. Los formularios de alta, edición de pasos/estado, borrado y despacho se ocultan según su permiso granular; los enlaces de lectura siguen accesibles.
- Contrato: test SQLite `:memory:` valida lista/ficha, seis campos, payloads/acciones del manifiesto y grupo sin mutaciones. Conservados métodos/rutas, names, permisos, `#main-content`/`innerHTML` y push URL. PHP lint, pruebas Kanban/prospects/helpers, guard JS/Alpine y diff-check pasan. Auditoría de módulo 119 → 114, sin rebaseline; la vista queda sin desvíos UIX.
- Pendiente: smoke visual autenticado con grupo limitado. Siguiente paso exacto: inspeccionar contrato y callers de `views/clients.php` (5 campos, 2 botones, 1 insignia), montar render seguro SQLite y normalizar sin alterar flujo de cartera ni payloads.

## Relevo 2026-09-24 — Kanban UIX/lifecycle

- Hecho: filtros, acciones, selector Kanban/Lista, badges/estados y acordeón adoptan primitivas Core/Theme. La tabla por etapa queda compatible con CoreList para conservar el layout de pipeline; los colores configurables de etapas son dato de dominio.
- Drag/drop deja de escuchar en `document` y de reconstruir `#main-content`: una raíz HTMX idempotente usa el formulario `kanban_move` con `id`/`kanban_stage_id`. Modal/Toast de respuesta usan CorePines, sin Escape global por render.
- Verificado: test focal/render SQLite `:memory:`, PHP lint, guarda JS/Alpine, runtime/modal contractual, HTMX fragment script y `git diff --check`. Auditoría módulo 188 → 143; Kanban 43 → 0, sin rebaseline.
- Corrección contractual: `delete_stageless` ahora usa la acción `kanban_delete_stageless`, declarada POST con `gpc_kanban.eliminar`; el guard común repite el permiso y la eliminación de registros relacionados ocurre en transacción por lotes. La vista sólo muestra el formulario a grupos autorizados y conserva confirmación, campo y swap HTMX, pero ya no ejecuta DML desde una ruta de lectura.
- Verificado: test focal Kanban y PHP lint pasan. El validador global reconoce la acción/manifiesto, pero continúa fallando por `crm_gestion_obras` (1004 desvíos, sin baseline); no se modificó ese baseline. Smoke con usuario no administrador pendiente.
- Siguiente paso exacto: leer callers, acciones, contrato UIX y montar un render SQLite para `views/campaigns.php` (máximo restante: 6 campos, 4 acciones, insignias y paleta), preservando nombres/payloads, manifiesto y swaps HTMX.

## Relevo 2026-09-24 — listado de prospectos UIX/lifecycle

- Hecho: filtros usan CoreForm/CoreSelect y selección/acciones CoreChoice/CoreButton. Lead, SLA, status y avisos delegan colores a tonos semánticos Theme V2; se conserva la agrupación de dominio por sector/subsector. CoreList queda compatible porque no es una tabla convencional.
- Lifecycle: modal de respuesta y toasts de respuesta/asignación delegan a CorePines. Quitado el Escape global por fragmento. La eliminación masiva usa formulario HTMX con el mismo `op=delete`, `ids[]`, acción y `#main-content`/`innerHTML`; se elimina `main-content.innerHTML` manual.
- Verificado: contrato/render SQLite `:memory:`, tests helpers/form/importación, PHP lint, guard JS/Alpine, runtime CorePines Modal, test contractual del modal y `git diff --check`. Auditoría 217 → 188, no se rebaselinea.
- Pendiente: smoke visual/autenticado; auditor aún detecta colores/controles en menús de mover/asignar y avatar, deuda de tonos en la vista.
- Siguiente paso exacto: leer callers, contratos y tests de `views/kanban.php`; auditar los 32 matices, 5 acciones, 4 insignias y 2 estados seleccionados antes de modificar, preservando drag/drop, filtros y HTMX. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — revisión de importación UIX

- Hecho: `views/_prospect_import_review.php` adopta CoreSelect/CoreChoice/CoreButton y los campos usan variantes CoreForm. `setOptions()` mantiene catálogos dependientes; cambios programáticos sincronizan la UI de Pines. La inclusión por fila ahora se liga al fragmento y deja de acumular listeners globales tras swaps.
- Verificado: nuevo contrato de render en SQLite `:memory:`, tests de helpers/detalle/config, PHP lint, guard JS de módulos y `git diff --check`. El auditor baja 318 → 268 sin rebaseline; la única marca del parcial es un falso positivo sobre un comentario dentro del script.
- Pendiente: smoke visual/autenticado. Los colores dinámicos por fuente y etiqueta son datos del dominio.
- Siguiente paso exacto: leer callers, contrato y test/render de `views/_prospect_form.php`; clasificar los 14 campos y 6 botones antes de migrarlos y preservar names, payload, permisos, bindings Alpine y HTMX. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — clases seguras en salidas standalone

- Hecho: `prospect_present` y `prospects_pdf` usan `gpc_lead_score_output_class()` para emitir sólo `score-hot`, `score-warm` o `score-cold`; mantienen sus selectores CSS locales. Los valores desconocidos caen a cold, igual que la etiqueta actual.
- Verificado: el test compartido contrasta mapeo, las seis reglas CSS y los pares de manifiesto; PHP lint y auditor UIX pasan. Interpolaciones del módulo 2 → 0; total 320 → 318. Sin cambio de ruta ni baseline.
- Siguiente paso exacto: leer contratos, callers y estado del importador en `views/_prospect_import_review.php` (51 hallazgos), y normalizar sus primitives preservando campos, payloads y HTMX. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — helpers compartidos UIX/lifecycle

- Hecho: cabecera, asignación, campana, búsqueda y modal usan primitivas core; los estados SLA/lead/ticket delegan piel semántica. Búsqueda, timeline y plantillas conservan eventos, ahora con listeners Alpine `.window` liberados al retirar el fragmento. CoreSelect se remonta tras regenerar opciones.
- Verificado: contrato shared helpers y los tests de ficha/config pasan en SQLite `:memory:`; PHP lint, guard Alpine y diff-check pasan. Censo del módulo 350 → 320. No se rebaselinea. Quedan 22 hallazgos en `_helpers.php`, entre shims de preview, paleta de dominio y superficies del overlay.
- El siguiente paso de esta línea queda registrado en el relevo más reciente de la bitácora; después de las clases estáticas, prioriza `views/_prospect_import_review.php` (51 hallazgos). Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — ficha de prospecto UIX

- Hecho: `_prospect_detail.php` normalizado contra controles, acciones, insignias y tonos semánticos core; el test renderiza detalle y ramas de edición/error en SQLite `:memory:`. Preservados campos, rutas, Alpine y HTMX. Auditoría de la vista 78 → 0; módulo 428 → 350, sin rebaseline.
- Siguiente paso exacto: revisar contrato y usos de `views/_helpers.php` (52 hallazgos del censo) separando funciones de presentación de datos/colores de dominio antes de cambiarlo. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — configuración y contratos UIX

- Hecho: `views/config.php` migrada a primitivas core de controles, badges, selección y tonos; cero hallazgos UIX para este archivo. Test focal: 17 tabs en SQLite `:memory:`, rutas declaradas y nombres/cantidad de campos estables. PHP lint, guard JS/Alpine y diff-check pasan.
- Pendiente: el auditor aún marca 428 hallazgos en todo el módulo (incluye helpers, detalle, importación y otras vistas); no se rebaselineó. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: leer contrato UIX, consumidores y callers de `views/_prospect_detail.php` (78 hallazgos del censo actual), clasificar estado Alpine/HTMX y geometría de campos antes de editar. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — rutas de recuperación

- Hecho: corregidas las declaraciones por vista de recuperación de prospectos. General usa `prospect_restore_assignments_config` y `prospect_recover_orphans_config`; dashboard conserva sus acciones bajo `gpc_dashboard.ver`. También se declararon `prospect_reply` y `prospect_services` del popup bajo `gpc_prospects.editar`.
- Verificado: el dispatcher core compara vista/acción; el test focal valida rutas declaradas y renderiza los 17 tabs en SQLite `:memory:`. PHP lint y JSON del manifiesto pasan.
- Siguiente paso exacto: continuar el barrido de UIX de `views/config.php`, empezando por campos y botones visibles; preservar nombres de campos, rutas, permisos, respuestas y swaps HTMX. Ejecutar el test focal y el auditor de `sistema_seguimientos`; no tocar la base preview.

## Relevo 2026-09-24 — formulario de prospecto UIX

- Hecho: `_prospect_form.php` consume primitivas Core para controles, botones, elecciones, selectores, insignias/estados y CorePines Modal. El estado Alpine de etiquetas reside en la raíz portalizada; la dependencia de subsector conserva CoreSelect y ya no concatena HTML de datos. Campos, payloads, permisos, acciones y navegación HTMX preservados.
- Verificado: test de render crear/editar en SQLite `:memory:`, pruebas vecinas, runtime CoreSelect/CorePines/HTMX, guard de JS/Alpine, auditoría focal (cero hallazgos) y `git diff --check`. Censo módulo: 232, sin rebaseline. Falta smoke visual autenticado.
- Siguiente paso exacto: revisar callers, contratos y prueba de `views/prospects.php` (8 campos, 5 botones, 2 insignias); clasificar filtros, listado, navegación y HTMX antes de editar. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gestion_prospectos_clientes`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
