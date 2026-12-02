# Changelog · gestion_prospectos_clientes

## Sin cambio de versión — 2026-09-24 · forecast CoreKpiCard

- `views/forecast.php` adopta CoreKpiCard neutral en sus cuatro métricas y CoreButton en la captura del snapshot; importes monetarios conservan tono neutral y formato de dominio.
- Se preservan la consulta/cálculo, permiso read-only de la vista, acción POST `pipeline_snapshot` y target/swap HTMX. `tools/forecast_uix_contract_test.php` protege render, métricas, manifiesto y navegación en SQLite `:memory:`.
- Prueba focal, PHP lint y auditoría pasan; el módulo baja 36 → 29 sin rebaseline. No se modifican las paletas propias de ECharts.

## Sin cambio de versión — 2026-09-24 · seguimiento UIX/lifecycle

- `views/followup.php` adopta CoreButton/CoreSelectable/CoreBadge y tonos Theme V2; etapas y colores configurables siguen siendo dato de dominio.
- La conversión/reactivación queda visible sólo con `gpc_prospects.editar`. El drag/drop usa raíz idempotente y formulario HTMX hacia `followup_move`, conservando `id`, `followup_stage_id`, target y swap; se eliminan listeners globales y reemplazo manual de `#main-content`.
- Test de contrato/render SQLite y runtime JSDOM con dos montajes, PHP lint, guarda JS/Alpine y diff-check pasan. Vista en cero hallazgos UIX estrictos; el módulo conserva sus desviaciones en otras superficies, sin rebaseline. Smoke autenticado/visual pendiente.
- `_prospect_import_review.php` corrige un falso positivo del auditor causado por `<select>` literal en un comentario JS; el test SQLite existente añade la protección. No cambia el HTML ni el comportamiento del mapeo.

## Sin cambio de versión — 2026-09-24 · historial remoto UIX

- `actions/prospect_history.php` adopta badges/acentos Theme V2 y CoreForm/CoreButton en respuestas; la respuesta `json` y el contrato de campos, IDs y acciones se mantienen.
- La forma de respuesta a notas sólo se muestra con `gpc_prospects.editar`.
- Lifecycle HTMX pendiente de decisión: el caller inserta HTML con `innerHTML` y no procesa la forma; activarla sin resolver la URL sin `mode`/`id` podría cambiar el contenido de `#main-content`. Se preservan ruta/target/procesamiento y se registra el bloqueo en README/BITACORA, sin habilitar un mount parcial.

## Sin cambio de versión — 2026-09-24 · notas rápidas CoreForm

- Los dos textareas de los popups rápidos del dashboard usan CoreForm y labels asociados; se retira su piel inline física.
- Se preservan IDs y lecturas JS, `prospect_reply` (`id`/`note`) y `prospect_services` (`id`/`services`), rutas/permisos del manifiesto y lifecycle actual.
- Test de contrato y render SQLite `:memory:` sin warnings, PHP lint, guard JS y diff-check pasan. Dashboard en cero campos desviados; módulo 100 → 98, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · importador CoreFilePond/permiso

- `_prospect_import.php` sustituye la dropzone/Input+DataTransfer propio por CoreFilePond, conserva el nombre `csv_file` con `storeAsFile` multipart y adapta el tamaño cliente al menor de `upload_max_filesize` y `post_max_size`. URLs, polling y nombres del payload no cambian.
- `prospects.php` sólo ofrece el importador y su rama directa con `gpc_prospects.importar`; handlers y rutas declaradas permanecen iguales.
- Render SQLite `:memory:`, test del importador, campañas/cartera/prospectos/helpers, PHP lint, runtime FilePond, guard JS/Alpine, auditoría UIX y diff-check pasan. La superficie queda en cero hallazgos; módulo 106 → 100 sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · cartera UIX/permisos

- `views/clients.php` asocia labels, aplica variantes CoreForm, CoreSelect y CoreBadge semántico al sector y migra acciones/filtro a CoreButton/CoreSelectable.
- Crear, editar, eliminar y exportar respetan `gpc_clients.crear/editar/eliminar/exportar`; una URL directa de formulario sin permiso no presenta controles mutantes.
- Test de render SQLite `:memory:` comprueba nombres/payloads, manifiesto, permisos y HTMX. PHP lint, auditoría focal y diff-check pasan; cartera sin hallazgos estrictos. Módulo 114 → 106, sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · contratos UIX de campañas

- `views/campaigns.php` normaliza campos, acciones, estados y resumen del embudo con primitivas Core/Theme V2, CoreKpiCard y la rampa oficial de ECharts.
- Las acciones visibles respetan `crear`/`editar`/`eliminar`/`gestionar`. Se conservan rutas, nombres/payloads, permisos del manifiesto, navegación y `#main-content`/`innerHTML`.
- Render contractual de lista/ficha en SQLite `:memory:`, permisos de sólo lectura, PHP lint y pruebas vecinas pasan. La vista queda en cero hallazgos de controles/acciones/paleta; auditoría del módulo 119 → 114, sin rebaseline. Queda pendiente smoke visual autenticado.

## Sin cambio de versión — 2026-09-24 · normalización UIX/lifecycle de Kanban

- `views/kanban.php` adopta CoreForm/CoreSelect, CoreButton, CoreSelectable y tonos Theme V2. La agrupación por etapas y los colores configurables siguen siendo del dominio; CoreList queda compatible, no se fuerza una tabla plana.
- Drag/drop usa listeners idempotentes en la raíz y un formulario HTMX a `kanban_move`, con payload `id`/`kanban_stage_id` y target/swap intactos. Modal/Toast de respuesta pasan a CorePines; el acordeón de etapas ahora es teclado/ARIA accesible. Sin `innerHTML` manual.
- Contrato de render SQLite, guard JS/Alpine, runtimes CorePines/HTMX y diff-check pasan; auditoría de módulo 188 → 143 sin rebaseline, Kanban 43 → 0.
- El borrado de prospectos sin fase pasa a la acción POST `kanban_delete_stageless`, con permiso granular `gpc_kanban.eliminar`, guard común y borrado transaccional por lotes. La vista sólo muestra el formulario a grupos autorizados y conserva confirmación, payload y refresco HTMX.

## Sin cambio de versión — 2026-09-24 · listado de prospectos UIX/lifecycle

- Filtros y acciones de la lista adoptan CoreForm/CoreSelect/CoreChoice/CoreButton; estados lead/SLA/status y avisos usan tonos Theme V2. Se conserva el layout agrupado por sector/subsector.
- Modal de respuesta y feedback de asignación usan CorePines Modal/Toast; se retira el Escape global duplicado. Borrado masivo conserva ruta, payload y target HTMX, sin reconstrucción manual del shell.
- Contrato de render SQLite `:memory:`, tests cercanos, PHP lint, guard JS/Alpine, runtime/modal contractual y diff-check pasan. Auditoría módulo 217 → 188; sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · revisión de importación UIX

- `views/_prospect_import_review.php` adopta CoreSelect para catálogos estáticos/dependientes, CoreChoice para checkbox/radio, CoreForm para el mensaje editable y CoreButton para las cinco acciones visibles. Los estados duplicado/email/nuevo usan acentos Theme V2; los colores propios de las etiquetas siguen siendo datos del dominio.
- Los subsectores dependientes usan `CoreSelect.setOptions()` y los cambios programáticos sincronizan los wrappers. La inclusión de fila ahora tiene handler local, sin registrar un listener global `document.change` por cada swap HTMX.
- Se preservan nombres de campos, permisos, rutas, acciones, confirmación y target/swap `#main-content` de HTMX. `tools/prospect_import_review_uix_contract_test.php` verifica render SQLite, primitivas, campos y navegación. Auditoría de módulo: 318 → 268, sin rebaseline; la vista queda sin hallazgos propios, salvo un falso positivo de campo sobre un comentario JavaScript.

## Sin cambio de versión — 2026-09-24 · clases estáticas para salidas standalone

- `prospect_present` y `prospects_pdf` resuelven las tres clases CSS de lead score mediante `gpc_lead_score_output_class()`. Sus documentos autónomos conservan los selectores y estilos locales, pero dejan de concatenar clases desde el valor persistido.
- La prueba de helpers cubre `hot`, `warm`, `cold` y fallback seguro, coteja los selectores CSS de ambas salidas y confirma que las rutas siguen declaradas. Auditoría: interpolaciones 2 → 0; módulo 320 → 318.

## Sin cambio de versión — 2026-09-24 · helpers compartidos UIX/lifecycle

- `views/_helpers.php` migra cabecera, asignación, campana, búsqueda y modal de plantillas a primitivas core de selección, botón, campo e insignia; SLA, lead score y ticket conservan geometría usando piel semántica Theme V2. `gpc_color_palette()` permanece como datos de color configurables del dominio.
- Búsqueda, timeline y modal escuchan sus mismos eventos con `Alpine .window`, ligados al ciclo de vida del fragmento; CoreSelect se refresca después de reconstruir opciones. Se mantienen endpoints, eventos públicos y navegación HTMX.
- `tools/shared_helpers_uix_contract_test.php` verifica markup, eventos, rutas declaradas y render SQLite `:memory:`. Auditoría de `sistema_seguimientos`: 350 → 320, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · normalización UIX de ficha de prospecto

- `views/_prospect_detail.php` adopta primitivas core para campos, acciones e insignias; fechas y eventos usan tonos Theme V2, y prioridad de tickets usa la escala oficial.
- Se corrige el uso de `ui_field_label_classes()` como piel de tres inputs; se aplican variantes de campo y CoreChoice/CoreSelect donde corresponde.
- Se conservan nombres y cantidad de campos, 17 rutas de acción declaradas, permisos, bindings Alpine y semántica HTMX. La prueba focal renderiza datos, ramas de edición y error en SQLite `:memory:`.
- Auditoría UIX de la vista: 78 → 0; módulo: 428 → 350. Sin rebaseline.

## Sin cambio de versión — 2026-09-24 · normalización UIX de configuración

- `views/config.php` adopta las primitivas core de campos, botones, insignias y selección; los estados de feedback se expresan con acentos/tonos semánticos Theme V2.
- Se conservan los 17 tabs, todos los nombres y multiplicidad de campos, rutas/acciones/permisos, Alpine, y destino/swap/push URL HTMX.
- `tools/config_uix_contract_test.php` comprueba las primitivas, contratos de ruta/campo y renderiza los 17 tabs con SQLite `:memory:`. Auditoría focal: 0 hallazgos UIX en `config.php`; no se rebaselinea.

## Sin cambio de versión — 2026-09-24 · rutas de recuperación por vista

- Se declaran las acciones de recuperación para sus callers reales: el dashboard conserva `gpc_dashboard.ver` y General usa IDs propios con `gpc_config.gestionar`.
- Se registran las acciones JSON `prospect_reply` y `prospect_services`, invocadas desde el popup del dashboard bajo `gpc_prospects.editar`.
- `prospect_recover_orphans.php` admite ambos permisos en su guard interno; el router y el guard común mantienen la validación exacta del manifiesto, método y origen.
- `tools/config_uix_contract_test.php` verifica el par vista/acción y renderiza los 17 tabs en SQLite `:memory:`. No se cambian campos, payloads ni comportamiento de formularios.


## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 144 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **157** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 75 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **289** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **6 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/prospects.php`, `views/_prospect_form.php`, `views/kanban.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## Sin cambio de versión — 2026-09-24 · formulario de prospecto UIX

- `_prospect_form.php` adopta CoreForm, CoreChoice, CoreSelect, CoreButton y CorePines Modal. Se preservan names/multiplicidad de campos, acciones, permisos, payloads y navegación HTMX.
- El estado Alpine de etiquetas queda en la raíz portalizada del modal; la selección se refleja en chips e inputs `tag_ids[]` con nodos/texto seguro. El subsector dependiente actualiza CoreSelect sin concatenar HTML de datos; el modal IA delega foco y cierre al core.
- Test de render crear/editar SQLite `:memory:`, suite cercana CoreSelect/CorePines/HTMX, guarda de fragmentos Alpine, auditoría focal y `git diff --check` pasan. Vista en cero hallazgos UIX; módulo en 232 sin rebaseline. Smoke autenticado/visual pendiente.
