# Normalización de contratos de módulos externos

## Continuación 2026-09-25 — `coaching` ficha, panel y mounts

`modules/coaching/views/engagement.php` conserva seis payloads, actions,
permiso y semántica HTMX al adoptar CoreField/CoreButton/CorePines,
CoreSelect/CoreDatepicker y CoreFilePond. El input `coaching_media` conserva
multipart y límite de 12 MB. El panel y los tres mounts usan CoreStates/Theme
V2 para badges, icon tiles, progreso y acentos; se elimina el helper local de
paleta que quedó sin consumidores. `tools/coaching_engagement_uix_contract_test.js`
renderiza los formularios con helpers reales y comprueba el mount real de
FilePond, además de panel/mounts y navegación. Auditoría estricta del módulo:
0 desviaciones, sin rebaseline. PHP/JS lint, test focal, auditoría y diff-check
pasan; smoke visual autenticado pendiente.

Siguiente paso exacto: ejecutar smoke visual autenticado de Coaching en claro,
oscuro y móvil; después correr la medición global del auditor y escoger otro
módulo por evidencia. Excluir `modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-25 — `recursos_humanos` ausencias

`modules/recursos_humanos/views/ausencias.php` adopta CoreField, CoreSelect,
CoreButton, CoreSelectable, CoreFilePond y badges semánticos. Se preservan los
payloads de alta/revisión, actions, permisos, filtros GET, multipart y HTMX;
los MIME y el límite FilePond reflejan lo que ya valida el action. La prueba
SQLite `tests/recursos_humanos_ausencias_ui_contract_test.php`, lint PHP,
guard JS/Alpine y diff-check pasan. Vista: 0 hallazgos estrictos; módulo:
638 → 550 sin rebaseline. Se deja documentada deuda de paleta y overlays.

Siguiente paso exacto: ejecutar una medición global del auditor, verificar
`git status` del paquete candidato y comenzar por la superficie con mayor
deuda estricta que tenga contratos comprendidos y archivos limpios. Excluir
`modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-25 — `zulip` Panel

`modules/zulip/views/panel.php` adopta CoreForm (`ui_field_classes`),
CoreChoice, CoreAction y CoreStates/insignias oficiales. Los formularios de
guardar y probar conexión solo se renderizan con `zulip_panel.gestionar`, que
es el permiso que exigen manifest y actions; lectura sigue visible sin él.
Se preservan names, tipos, rutas, POST, targets/swap HTMX y SecretVault: la API
key no se prellena ni se emite como value. La prueba
`tools/panel_uix_contract_test.php` cubre render SQLite con perfiles read-only y
gestionar, secreto, permisos y contratos de formulario. Contrato del módulo,
CoreForm guard, lint y strict de Zulip pasan: 0 desviaciones, sin rebaseline.
README y changelog registran el corte. Manifest, actions, lib y permisos no
cambiaron; smoke autenticado/visual pendiente.

Siguiente paso exacto: inspeccionar `panel.php` alrededor del textarea de
comentarios y `list.php` alrededor del CTA, junto a `add_comment.php`, guards,
manifest y JS de mount. La auditoría estricta da 2 desviaciones: textarea de
`panel.php:101` y CTA de `list.php:24`; el editor principal usa una UI de canvas
propia. Verificar además si guardar/comentar deben ocultarse según `editar` /
`comentar`, sin confundir el permiso de ver con el de mutar. Solo después
normalizar esos controles convencionales y cubrir la respuesta/HTMX; preservar
canvas, drag/drop y toolbar especializados. Excluir `modules_lab/` y `docker/`;
no rebaselinear.

## Continuación 2026-09-25 — `blog` Taxonomía y cierre de módulo

`modules/blog/views/taxonomia.php` adopta CoreForm en búsqueda, texto y color,
CoreAction en altas/edición/borrado y CoreSelectable en la pestaña activa. Se
preservan `name`, `description`, `color`, `id`, las cuatro actions API, la
confirmación delegada y la navegación HTMX. La vista muestra las mutaciones
según los permisos efectivos que acepta el guard (`crear` o `editar`; `eliminar`).
`tools/taxonomia_uix_contract_test.php` renderiza datos SQLite con perfiles
read-only, write, edit-only y delete-only. Vista: 9 → 0; auditor Blog: 9 → 0,
sin rebaseline. No hubo smoke autenticado/visual.

Discrepancia preservada y documentada: el manifest de `blog_category_save`
declara `blog_taxonomia.crear`, pero el action/guard también acepta
`blog_taxonomia.editar`. La UI sigue el guard efectivo; el manifest no se tocó.

Siguiente paso exacto: tomar una nueva medida de módulos con
`php scripts/audit_module_ui_primitives.php --limit=0`, cruzarla con el plan y
el estado git para elegir una vista estructuralmente acotada y sin rutas
concurrentemente sucias. Continuar la normalización; mantener fuera
`modules_lab/` y `docker/`, preservar cambios ajenos y no rebaselinear.

## Continuación 2026-09-25 — `blog` Posts y exportación

`modules/blog/views/posts.php` adopta CoreForm/CoreSelect nativo/CoreChoice/
CoreAction y CoreSelectable. Se conservan los filtros GET, los targets y swaps
HTMX, rutas, paginación, acciones y permisos. La exportación corregía un
desacople comprobable con `actions/blog_export.php`: ahora envía `periodo`,
`month/year`, `from/to`, `q/estado/categoria/tag` y conserva POST, ruta y
formatos. La prueba `tools/posts_uix_contract_test.php` cubre render SQLite
completo/parcial y payload. Vista: 16 → 0; Blog: 25 → 9, sin rebaseline.
Smoke visual autenticado pendiente. La guarda CoreForm estática conserva un
falso positivo en la pestaña de navegación, que usa correctamente
`ui_selectable_classes('tab')` + `aria-current`; el contrato focal lo verifica.

Siguiente paso exacto: inspeccionar contrato, acciones, permisos y mount de
`modules/blog/views/taxonomia.php` (9 campos restantes) y normalizar solo esa
vista, conservando nombres/payloads y HTMX. Después volver a ejecutar auditoría
focal de Blog, registrar la siguiente superficie elegible y no rebaselinear.
Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-25 — `blog` Diseño

`views/design.php` adopta CoreForm/CoreSelect/CoreChoice/CoreAction; las dos
cargas usan CoreFilePond y conservan el endpoint JSON `blog_upload_image`, el
campo multipart `file` y el destino de cada valor. Names, values, HTMX, Alpine,
guardado y permisos quedan preservados. `.bg-*` deja de prevalecer sobre
`.ui-field`; el rango queda nativo porque el core no ofrece esa variante. La
prueba SQLite `tools/design_uix_contract_test.php`, runtime de CoreFilePond,
guard CoreForm, lint focal, pruebas CoreSelect/guard de fragmentos y
`git diff --check` pasan. Auditor Blog: 89 → 64, sin rebaseline. Falta smoke
visual autenticado; la prueba global de geometría sigue bloqueada por su
fixture previo (`views/partials/crm_help/widget.php` sin `<textarea>`).
La verificación global `ui_field_form_signature_parity_test.php` también queda
roja por diferencias en `views/configuracion_general.php` y `admin.php`, además
del manifiesto ausente de `crm_help/widget.php`; esos paths ya estaban sucios y
no forman parte de este corte.

Siguiente paso exacto: revisar README, handlers, permisos, HTMX y controles de
`modules/blog/views/post_form.php` (20 hallazgos estrictos en el ranking actual)
antes de editar. Preservar editor rico, carga/galería e IA; determinar qué
campos corresponden a CoreForm/CoreChoice/CoreFilePond y qué CSS de Blog debe
dejar de ganar. Excluir `modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-25 — `blog` Estadísticas

`views/stats.php` adopta CoreForm/CoreSelect en los cuatro filtros y CoreAction
en la navegación de regreso, guía, control de exportación y opciones CSV/XLS/PDF.
Los selects conservan el nodo nativo; names GET/POST, autosubmit, HTMX, filtros
de rango y ruta de exportación no cambian. El CSS de etiquetas legacy deja de
ganar frente a `.ui-field-label`. `tools/stats_uix_contract_test.php` renderiza
el esquema SQLite aislado en modo global y por blog y verifica clases, values,
acciones, names y rutas. CoreForm guard, CoreSelect native/live, guard JS/Alpine,
lint y diff-check pasan; strict de `blog` 93 → 89 sin rebaseline. La prueba
global de geometría no llega a Chromium: su fixture falla al exigir un
`textarea` ausente en `views/partials/crm_help/widget.php`; smoke visual queda
pendiente. La comprobación global de la línea base sigue fallando por deuda de
otros paquetes sin modificar en este corte (`crm_gestion_obras` y `school_water`
sin fila de baseline, `docuinmo` y `escuela_natacion` con incremento observado);
no se actualiza ni se regraba el baseline global.

La continuación siguiente migró Diseño; ver su sección superior para estado y
paso exacto actual.

## Continuación 2026-09-25 — `blog` Editor de posts

`views/post_form.php` adopta CoreForm/CoreSelect/CoreChoice/CoreAction y
CoreFilePond. Los selects siguen siendo nativos; switches preservan el hidden
`0` antes del checkbox `1`, y tags conservan `tag_ids[]`. La portada sigue
en `FormData(form)`; la galería conserva `blog_upload_image` y multipart
`file`. Se mantiene `content_html` y el editor contenteditable: el
CoreRichEditor convierte HTML libre a bloques y no cumple este contrato.

`tools/post_form_uix_contract_test.php` cubre creación/edición SQLite,
selección de categoría/tags, estado, names, values y acciones. El runtime
`tools/post_form_filepond_runtime_test.js` verifica endpoint, archivo multipart,
ruta añadida a galería y limpieza del pond. CoreForm guard, CoreSelect, guard
JS/Alpine, lint focal y diff-check pasan. Vista: 16 desviaciones estrictas → 0;
Blog: 60 → 44 sin rebaseline. Falta smoke visual autenticado.

Siguiente paso exacto: migrado en la continuación Panel UIX descrita abajo.

## Continuación 2026-09-25 — `blog` Panel

`views/panel.php` adopta CoreForm, CoreSelect nativo, CoreChoice y CoreAction
para filtros, formularios, exportación y acciones de tabla/modales. Conserva
filtros GET, names/values, HTMX (`#nxbg-region` / `#main-content)), hooks del
JS delegado y payload de exportación. No se cambia manifest, action, permisos ni
el flujo de los modales. `tools/panel_uix_contract_test.php` verifica el render
SQLite, sus seis selects nativos, CoreChoice, exportación y targets. PHP lint,
CoreForm guard, fragment JS guard y diff-check pasan; panel: 19 → 0, Blog: 44 →
25 sin rebaseline.

Hallazgo de contrato sin resolver y fuera de este corte: el manifest permite
`blog_save` con `blog_panel.crear`, mientras el guard de la action permite
`blog_panel.crear` y `blog_panel.editar`. Se preserva, sin ampliar permisos.

Siguiente paso exacto: inspeccionar callers, contrato, permisos y lifecycle de
`modules/blog/views/posts.php` (16 campos estrictos), luego
`taxonomia.php` (9). Excluir `modules_lab/` y `docker/`; no tocar paths
concurrentemente sucios ni rebaselinear.

## Continuación 2026-09-25 — `gob_base` navegación de catálogos

`views/config.php` sustituye el estado local manual de los enlaces de catálogo
y etapas por `ui_selectable_classes('row')` +
`ui_selected_attribute(..., 'current')`; Exportar CSV usa
`ui_button_classes('secondary', 'sm')`. Se mantienen las URLs y el POST de
exportación. `tools/config_catalog_uix_contract_test.php`, lint PHP y
`git diff --check` pasan. Auditor focal 265 → 261 sin rebaseline. No se
modifican helpers compartidos: `gob_input_cls()` ya delega en
`ui_field_classes()`, aunque el auditor estático no lo reconoce; la paleta de
vista previa PDF sigue siendo intencional. No hubo smoke autenticado/visual.

Siguiente paso exacto: volver a medir el ranking global y, si `gob_base` sigue
siendo el corte prioritario, investigar el render de solo lectura y los guards
de permisos de `gobc_config` antes de decidir si se ocultan controles mutables
en `views/config.php`. Preservar la lectura para `.ver`, separar los permisos
propios del editor de etapas (`gobs_pipeline.editar`/`.eliminar`) y no tocar
`includes/ui.php`, `includes/export.php`, manifest/actions ni paths sucios sin
evidencia. Excluir `modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-24 — Broker Hipotecario: expediente

La acción `update_expediente_status` y sus callers vuelven a compartir el
bootstrap real `broker_action_bootstrap()`. Su permiso en manifest y guard se
alinea con `broker_expediente_detalle.editar`, que ya es el contrato declarado
por la vista y las demás acciones del detalle. La vista conserva lectura, pero
oculta mutaciones a quien no tiene ese permiso; campos, acciones, rutas, método
POST y payloads se mantienen. Se normaliza el markup a CoreForm/CoreSelect,
CoreButton y Theme V2. Prueba focal SQLite de render/permisos, lint, auditor y
guard JS pasan; la vista queda sin hallazgos estrictos. Auditor total 284 →
245, sin rebaseline. Smoke autenticado y visual pendiente.

## Continuación 2026-09-24 — Hospitality Ops: Accesos

`views/accesos.php` adopta helpers CoreForm para campos/botones nativos y
conserva CoreSelect, CorePines y CoreListV2. La vista con permiso solo lectura
mantiene datos e inventarios; solo `hospitality_ops_accesos.gestionar` muestra
acciones POST y permite abrir configuración/alta, coherente con manifest y
guards. No cambian endpoints, métodos, fields, payloads ni semántica HTMX. La
vista queda sin hallazgos estrictos; los contratos de render/UIX y lint focal
pasan. `functional_contract_test.php` se detiene en una aserción de
`.min-h-20{min-height:5rem}` del CSS compilado de la agenda, fuera del lote.
`git diff --check` pasa; smoke autenticado/visual pendiente. Auditor total
301 → 242, sin rebaseline.

El ranking global actualizado y el estado de Git muestran trabajo iniciado en
varios de los módulos con mayor volumen total. `gestion_documental` está limpio
y acumula la mayor deuda estricta entre los módulos limpios (168), pero su
vista principal tiene quince pestañas/áreas funcionales; se difiere para evitar
mezclar dominios. `flota/views/config.php` concentraba 102 hallazgos totales,
de los que 14 eran estrictos (10 campos, 2 botones y 2 insignias); esa vista ya
está normalizada. El auditor focal actualizado reporta 40 hallazgos totales:
35 referencias de paleta, 3 chips de color elegido por usuario y 2 campos que
no interpreta el escáner pese a que el render prueba la clase `ui-field`.

Siguiente paso exacto: rehacer el ranking global UIX y cruzarlo con los paths
limpios para elegir el siguiente corte estricto de menor riesgo. Excluir
`modules_lab/` y `docker/`.

La comprobación de línea base se ejecutó sin rebaseline: Broker mantiene un
hallazgo roto ya presente en su baseline; DocuInmo aparece con dos hallazgos
vivos de script/interpolación (baseline 0), que quedan como seguimiento
separado y no se mezclan en los lotes de este turno.

## Continuación 2026-09-24 — planificación de `taller_reparaciones`

`views/orden.php` migra los tres campos de planificación a CoreForm y mantiene
CoreSelect/CoreDatepicker, sus nombres/valores, permiso `tr_orden.editar`, la
acción `update_planning` y el POST/HTMX existentes. La prueba SQLite diaria
verifica el render. La cascada heredada de etiquetas CorePines se acotó para
respetar `ui-field-label`; los bloques migrados desactivan sólo su gap heredado.
La vista baja 44 → 41 campos estrictos y el módulo 374 → 371. PHP lint, prueba,
auditoría y diff-check pasan. Graphify actualizado: 159632 nodos, 181161
aristas y 14274 comunidades; `graph.html` no se genera por el límite de 5000.
Smoke visual autenticado pendiente.

Siguiente paso exacto: continuar en `taller_reparaciones/views/orden.php` con
los formularios de incidencias (líneas de alta/edición) y validar que sus
selects CoreSelect y sus payloads HTMX no cambien. Luego piezas/mano de obra;
excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — orden completa de `taller_reparaciones`

Planificación, alta/edición de incidencias y modales de alta/edición de piezas
y mano de obra usan CoreForm; selectores/calendarios mantienen CoreSelect y
CoreDatepicker. Se asocian etiquetas de la edición de incidencias y CorePines
usa su adaptador de choice para las casillas. La acción HTMX ERP de almacén
usa CoreForm sin cambiar su payload. No se cambian rutas, permisos ni handlers.
Render SQLite prueba los diez campos de incidencia y treinta controles de
piezas/mano de obra, sus clases, etiquetas y nombres de payload. La vista queda
en cero campos estrictos; el módulo baja 374 → 328. Smoke visual autenticado
pendiente.

Siguiente paso exacto: inspeccionar `modules/google_bussines/views/listings.php`
(9 campos y 7 acciones estrictas en el censo actual; módulo 818 hallazgos),
verificar su README, callers, acciones, permisos y HTMX, y normalizar la vista
completa si el contrato lo permite. El archivo está limpio en el worktree.
Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — `google_bussines/views/listings.php`

La vista adopta las variantes correctas de CoreField en sus ocho campos de alta,
labels asociados, `data-core-select` en los siete selects y CoreButton en las
once acciones. Ambos overlays usan raíces CorePines; el wizard porta su estado
Alpine dentro de la raíz y se eliminan los booleanos de visibilidad del ancestro.
CoreFilePond remonta después del portal con un único CSV de máximo 5 MB y
`storeAsFile`; se mantiene la lectura `input.files[0]`, `FormData` como
`$_FILES['fichero']`, preview, commit, reset visual y cierre por Escape/botones
(el backdrop no descarta). Se preservan permisos, URLs, campos/payloads, errores,
filtros, `partial=table` y semántica HTMX.

Prueba contractual PHP y runtime JSDOM propio cubren markup, foco/restauración,
Escape/backdrop, portal, remount del pond, multipart y preview/commit; también
pasan los runtimes CorePines/CoreFilePond, PHP/JS lint y `git diff --check`.
Auditoría Google Business 818 → 777 sin rebaseline; la vista queda en cero
hallazgos estrictos de campo/botón. Smoke visual autenticado pendiente.

Siguiente paso exacto: revisar contrato, callers, acciones/permisos y pruebas de
`modules/recursos_humanos/views/evaluaciones.php` (22 campos y 7 botones
estrictos, vista limpia), el siguiente corte del ranking global. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — pedidos de compra UIX/CorePines

`crm_gestion_obras/views/pedidos.php` adopta CorePines Modal, CoreButton y
Theme V2; refleja los guards actuales de alta, borrado, PDF y exportación. El
número se serializa con `JSON_HEX_*` y el buscador deja la composición de campo
a la primitive. Render SQLite contractual, UI field, vista de detalle,
CorePines y guard JS/Alpine pasan. Vista 25 → 0; paquete 363 → 338 sin
rebaseline. Se preservan el flujo de estados/costes al recibir, rutas,
filtros y HTMX. `ped_save` usa `editar` también al crear aunque el manifest
declare `crear`; no se cambió. `graphify update .` deja 159631 nodos,
181160 aristas y 14319 comunidades; `graph.html` no se genera por el límite de
5000. Smoke visual autenticado pendiente.

Siguiente: `crm_gestion_obras/views/fichajes.php` (23 hallazgos), inspeccionar
acciones, permisos y HTMX antes de editar. Excluir `docker/` y
`modules_lab/`.

## Continuación 2026-09-24 — partes diarios UIX/CorePines

`crm_gestion_obras/views/partes.php` migra su overlay a CorePines Modal, las
acciones a CoreButton y sus superficies a Theme V2; refleja `editar`,
`eliminar` y `exportar` según los guards ya declarados. El objeto de edición
queda limitado a campos del formulario y usa `JSON_HEX_*`. La prueba
`partes_uix_render_contract_test.php`, PHP lint, UI field, CorePines contract/
runtime y guard JS/Alpine pasan. La vista baja 26 → 0 y la auditoría del paquete
389 → 363 sin rebaseline. `graphify update .` deja 159619 nodos, 181149 aristas
y 14273 comunidades; no genera `graph.html` por el límite de 5000. Se conservan
contrato funcional/HTMX y se documenta que `parte_save` usa `editar` también al
crear. Smoke visual autenticado queda pendiente.

Siguiente: `crm_gestion_obras/views/pedidos.php` (25 hallazgos), revisar
acciones, permisos y HTMX antes de modificar. Excluir `docker/` y
`modules_lab/`.

## Continuación 2026-09-24 — catálogo UIX/CorePines

`crm_gestion_obras/views/catalogo.php` migra tabla, callout informativo y
acciones a Theme V2/CoreButton, y los tres overlays a CorePines Modal. Los
estados Alpine de partida/categoría viven en sus propias raíces portalizadas;
la importación CSV no necesita estado local. La visibilidad respeta los guards
`editar`, `eliminar`, `importar`, `exportar`. Códigos y etiquetas que llegan a
handlers/confirms usan serialización segura; se conservan colores de categoría
como dato de dominio, `go_badge()`, la precedencia de precios prioridad 2,
importación idempotente, acciones y HTMX.

`catalogo_uix_render_contract_test.php` cubre overlays, HTML hostil, datos,
read-only/permisos parciales, filtros y manifest. Vista 26 → 0; paquete 415 →
389 sin rebaseline. Render de trabajadores/UI field, CorePines y guard JS/Alpine
también pasan. `graphify update .` deja 159588 nodos, 181100 aristas y 14256
comunidades; `graph.html` no se genera por el límite de 5000. Discrepancia de
manifest sin cambio: `cat_save` usa `editar` también para alta, aunque la vista
declare `crear`; el UI sigue la autoridad del guard.

Siguiente paso exacto: inspeccionar `views/partes.php` (26 hallazgos), sus
actions/contratos y preservar HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — trabajadores UIX/CorePines

`crm_gestion_obras/views/trabajadores.php` adopta modal CorePines, CoreButton y
Theme V2. Alta/edición, borrado, exportación y selección múltiple sólo se
muestran según sus permisos efectivos (`editar`, `eliminar`, `exportar`,
`bulk`). Se reduce el objeto serializado para edición a los campos que el
formulario consume; nombre/objeto pasan con `JSON_HEX_*`, y el nombre se escapa
antes de insertarlo en la confirmación. Filtros, campos, operaciones, rutas y
semántica HTMX no cambian.

`trabajadores_uix_render_contract_test.php` cubre nombre hostil, modal,
permisos, filtro parcial y manifest. Vista 27 → 0; módulo 442 → 415, sin
rebaseline. Smoke visual autenticado pendiente. Discrepancia documentada: la
acción `trab_save` exige `editar` también para crear aunque la vista declare
`crear`; la UI sigue la autoridad del guard sin modificar contrato.

Siguiente paso exacto: escoger la siguiente vista con más hallazgos estrictos
del paquete y revisar sus acciones/callers antes de editar. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — facturación UIX/CoreButton

`crm_gestion_obras/views/facturas.php` adopta Theme V2 y CoreButton para la
tabla y sus acciones. Pago/edición/rectificación se ocultan sin `editar`, borrar
sin `eliminar` y PDF/exportación sin `exportar`. Los números de factura se
serializan como literales JSON y se escapan antes de interpolarse en las
confirmaciones HTML. Se preservan tabs, filtros, datos, estados financieros,
acciones, rutas y semántica HTMX.

`facturas_uix_render_contract_test.php` cubre emitidas/recibidas, pagada,
rectificada y rectificativa, dato hostil, visibilidad por permiso, parcial,
confirmaciones y manifest. Vista 27 → 0; módulo 469 → 442, sin rebaseline.
`graphify update .` deja 159573 nodos, 181082 aristas y 14287 comunidades;
`graph.html` no se genera por superar el límite de 5000. Smoke visual
autenticado pendiente.

Discrepancia sin cambio de contrato: `fac_save` se declara para ambas vistas,
pero sus guards de manifest exigen `editar` tanto para alta como para cambios;
por eso la UI condiciona «Nueva factura» a ese permiso. No se crean acciones ni
se retoca el manifest en este lote.

Siguiente paso exacto: inspeccionar `crm_gestion_obras/views/trabajadores.php`
(27 hallazgos), sus acciones/permisos y preservar rutas, datos y HTMX. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — facturas de proveedor UIX/CorePines

`crm_gestion_obras/views/facturas_proveedor.php` adopta el modal CorePines,
CoreButton y Theme V2. La UI refleja los permisos declarados de alta,
edición/pago, borrado y exportación; los guards de servidor no cambian. Los
números de factura se serializan con `JSON_HEX_*` para handlers inline seguros.
Se mantienen campos, filtros, datos, confirmación del efecto financiero y
semántica HTMX; las acciones y el esquema no cambian.

La prueba SQLite cubre registros emitido/pagado, factura enlazada, modal,
acciones, filtros, navegación y permisos, incluido modo sólo lectura. Pasan UI field contract, CorePines
contract/runtime, guard JS/Alpine y PHP lint. Vista 30 → 0; paquete 527 → 497,
sin rebaseline. El validador global sigue fallando porque el paquete no tiene
baseline; no se regenera. Smoke visual autenticado pendiente.

Siguiente paso completado en la continuación superior: `clientes.php` adopta
CorePines/CoreButton/Theme V2; 28 → 0. El siguiente objetivo es
`views/facturas.php` (27 hallazgos). Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — listado de proveedores UIX/CorePines

`crm_gestion_obras/views/proveedores.php` migra sus cuatro métricas a
CoreKpiCard, estrellas de puntualidad/calidad a CorePines Rating 0–5 y el
formulario alta/edición a modal CorePines con foco y cierre contractual. Tabla y
acciones usan CoreButton/Theme V2; filtros, campos, puntuaciones, acciones
`prov_*` y semántica HTMX se mantienen. Se corrige además el literal JS inseguro
del nombre para borrar mediante serialización JSON `JSON_HEX_*`.

Render SQLite, UI field/CoreKpiCard, ficha de proveedor, CorePines runtime,
guard JS/Alpine y auditoría focal pasan. Vista 32 → 0; módulo 559 → 527, sin
rebaseline. Smoke visual autenticado pendiente.

Siguiente paso completado en la continuación superior: `facturas_proveedor.php`
adopta CorePines/CoreButton/Theme V2; 30 → 0 hallazgos. El siguiente objetivo
es `views/clientes.php` (28 hallazgos). Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — helper compartido `crm_gestion_obras`

`includes/ui.php` normaliza los 22 consumidores de `go_kpis()` hacia el partial
CoreKpiCard, conserva valores/hints y el contrato href + HTMX/target/swap/push,
y mantiene `color`/`icon` como parámetros de compatibilidad sin efecto visual.
La paleta de `go_color_classes()` continúa como dato de dominio. Tabs,
paginación, chips, paneles y errores usan primitives/tokens del core.
`goConfirm()` crea DOM seguro y CorePines Modal, con `<strong>` como único
formato permitido; `goIcons()` delega en CoreIcons y se elimina el listener
duplicado de `htmx:responseError`.

Contrato PHP y runtime JSDOM focales, CoreKpiCard, UI fields, Pipeline, IA,
Tesorería, CorePines Modal, guard JS/Alpine y `git diff --check` pasan. El
auditor del paquete baja 592 → 559 sin rebaseline; los 33 hallazgos de piel del
helper desaparecen. Smoke visual autenticado pendiente.

Siguiente paso exacto: escoger la vista con más hallazgos estrictos restante de
`crm_gestion_obras`, leer contratos/callers y separar presentación de estados o
colores de dominio antes de normalizar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — configuración UIX y permiso gestionar

`modules/crm_gestion_obras/views/config.php` adopta Theme V2 y `CoreButton`;
además, alinea sus controles con el permiso existente `obras_config.gestionar`.
El acceso `ver` sigue mostrando datos, navegación y preview, pero no permite
editar ni muestra botones submit. Se conservan tabs con URL push, rutas POST,
campos, claves de ajuste, payload del checkbox y semántica HTMX. La paleta inline
del PDF es salida documental intencional y no se tematiza.

`tools/config_uix_render_contract_test.php`, PHP lint y auditoría focal pasan;
UI field contract y guard JS/Alpine pasan; el validador focal del manifest
termina OK con advertencias conocidas sobre árbol externo sin baseline. 33
detecciones en la vista quedan en cero y el módulo baja 625 → 592, sin
rebaseline. `graphify update .` deja 159533 nodos, 181022 aristas y 14274
comunidades; no genera `graph.html` porque excede el límite de 5000. Smoke
visual autenticado sigue pendiente.

Siguiente paso exacto: leer callers de `modules/crm_gestion_obras/includes/ui.php`
(33 detecciones) para separar piel de tonos/paletas de dominio antes de editar.
Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — ausencias UIX y permisos granulares

`modules/crm_gestion_obras/views/ausencias.php` adopta CoreKpiCard, CoreButton,
Theme V2 y CorePines Modal. Los controles se filtran por sus permisos. Se
corrige el desacople entre el permiso de vista `crear` y la acción `aus_save`:
la nueva acción `aus_create` valida alta con ID cero y permiso `crear`; `aus_save`
queda restringida a actualización con ID existente y permiso `editar`. La
persistencia se comparte sin cambiar validación ni payload.

El test SQLite cubre render, calendario, roles de permisos, modalidades,
acciones y persistencia. Pasan PHP lint, UI field contract, CorePines runtime y
contract, guarda JS/Alpine y diff-check. Vista 33 → 0; módulo 658 → 625, sin
rebaseline. El validador global de manifests sólo falla por la ausencia
preexistente de una línea base para `crm_gestion_obras`; la base no se regenera.
Smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contrato, acciones y pruebas de
`modules/crm_gestion_obras/views/config.php` (33 detecciones, nueva mayor deuda
del módulo), manteniendo las subpestañas y mutaciones existentes. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — ficha de proveedor UIX/CorePines

`modules/crm_gestion_obras/views/proveedor_detalle.php` adopta CoreKpiCard para
los agregados, CorePines Tabs para navegación, CorePines Rating con estrellas
marcadas en servidor y CorePines Modal para edición. Theme V2 normaliza
superficies/errores y asigna tonos semánticos a variaciones de tarifa. Se
preservan `prov_save`, payload, permisos, rutas y target/swap/push HTMX.

El test SQLite contractual cubre las cuatro pestañas, datos, importes,
valoraciones, variaciones, modal/campos, navegación y manifest. Pasan PHP lint,
test focal, UI field contract, Rating/CoreKpiCard/CorePines y guard JS/Alpine.
Vista 34 → 0; módulo 692 → 658, sin rebaseline. `git diff --check` pasa;
smoke visual autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contrato, acciones y pruebas de
`modules/crm_gestion_obras/views/ausencias.php` (33 detecciones, empatada con
`views/config.php`); priorizar la vista de ausencias y distinguir tonos de
estado PRL de piel antes de editar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — PRL UIX/CorePines

`modules/crm_gestion_obras/views/prl.php` adopta CoreKpiCard (tonos semánticos
de vigencia/caducidad), CoreButton, Theme V2 y CorePines Modal para ambos
formularios. Se corrige un uso indebido de `ui_field_classes('select')` como
piel de botón. Se mantienen filtros, reglas/estados, fechas/campos, endpoints,
permisos y transporte HTMX.

`tools/prl_uix_render_contract_test.php` cubre listas, filtros, KPI, payload,
modal DOM/lifecycle y manifest en SQLite. También pasan UI field contract,
render de trabajador, CorePines runtime, guarda JS/Alpine, PHP lint y
diff-check. Vista 35 → 0 y módulo 727 → 692; sin rebaseline. Smoke visual
autenticado pendiente.

Siguiente paso exacto: revisar callers, acciones y tonos de
`modules/crm_gestion_obras/views/proveedor_detalle.php` (34 hallazgos),
separando superficie de datos del proveedor y estados de dominio. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — certificaciones UIX/CorePines

`modules/crm_gestion_obras/views/certificaciones.php` adopta CoreKpiCard,
CoreButton, Theme V2 y CorePines Modal. El progreso presenta `progressbar` con
ARIA y ancho limitado a 0–100, sin mutar el dato de negocio. Se preservan
estados, campos, PDF, rutas/acciones, permisos, filtros y semántica HTMX; las
certificaciones facturadas continúan sin edición ni borrado.

`tools/certificaciones_uix_render_contract_test.php` prueba con SQLite ambas
ramas, KPI, filtros, datos, progreso, acciones, factura/PDF, parcial y manifest.
También pasan UI field contract, pipeline y presupuesto detalle render,
CorePines runtime, guard JS/Alpine, PHP lint y diff-check. Vista 35 → 0 y módulo
762 → 727; sin rebaseline. Falta smoke visual autenticado.

Siguiente paso exacto: inspeccionar callers, contratos y pruebas de
`modules/crm_gestion_obras/views/prl.php` (35 hallazgos, mayor deuda restante),
separando piel de los estados/datos de seguridad laboral. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — tarifas de Energía

- `modules/energia/views/tarifas.php` migra controles visibles a CoreForm,
  CoreSelect y CoreChoice; CoreSelect PineUI buscable sigue en el catálogo
  extenso y los filtros de listado usan variante compacta. Se conservan
  nombres/multiplicidad POST, IDs, ruta/target HTMX, cuatro tabs y lógica de
  campos por suministro.
- El test render SQLite in-memory protege Crear/Editar, clases/labels,
  catálogo, filtros y los ocho triggers CorePines. PHP lint, test focal,
  contrato CorePines y guard JS/Alpine pasan; auditoría del módulo 557 → 524,
  sin rebaseline. Smoke visual autenticado pendiente.
- Siguiente paso exacto: revisar `modules/proveedores/views/perfil.php`, la vista
  limpia con más botones sin primitive (25; además 6 campos), con sus acciones,
  callers, Alpine, permisos y pruebas; establecer contrato de render y luego
  normalizar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — overlays CorePines del banco de precios

- Los tres overlays de `modules/gob_presupuestos/views/banco_precios.php` se migran a CorePines con estado portalizable, diálogo accesible, foco, Escape y cierre explícito; backdrop no descartable.
- Se preservan endpoints/handlers, campos, payloads y semántica HTMX. El runtime JSDOM con Alpine/CorePines real verificó el estado reactivo después del portal; también pasan contratos SQLite, pruebas PHP del módulo, preview runtime, guard JS/Alpine, lint y diff-check. Auditor focal 297 → 291 sin rebaseline, cero hallazgos estrictos en esta vista; smoke autenticado/visual pendiente.
- Siguiente paso exacto: consultar la auditoría vigente y elegir el módulo externo con mayor deuda estricta; leer sus contratos, callers y pruebas antes de modificarlo. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — permisos exactos en asistente `gob_presupuestos`

- Se separan `gobp_pre_create` (`gobp_presupuestos.crear`) y `gobp_pre_save` (`gobp_presupuestos.editar`), conservando escritura compartida transaccional. Cada wrapper rechaza IDs del tipo contrario. El formulario mantiene target/swap y `HX-Redirect`, elige acción en servidor según el registro.
- El CTA de listado valida el permiso de acción y el permiso de vista correspondiente. Prueba SQLite de persistencia y contratos de permisos create-only/edit-only pasan junto con todas las pruebas PHP del módulo, lint y parseo JSON. El validador global sólo falla por `crm_gestion_obras` nuevo sin baseline UI (1004 avisos), sin errores del módulo.
- Siguiente paso completado en el relevo superior: migrar los tres overlays a CorePines y proteger su estado portalizado con runtime Alpine real. Continúa con el módulo externo de mayor deuda estricta.

## Continuación 2026-09-24 — banco de precios `gob_presupuestos`

- `modules/gob_presupuestos/views/banco_precios.php` normaliza filtros, CRUD e importación con CoreForm/CoreSelect y labels/nombres accesibles. Se mantienen payload, filtros, rutas, métodos y semántica HTMX.
- Test contractual SQLite, PHP lint y auditor focal pasan: resueltos los ocho avisos de campos; módulo 302 → 297, sin rebaseline. Smoke autenticado/visual pendiente.
- La traza de `router.php` confirma que el dispatcher valida el permiso declarado por cada acción antes del guard. `gobp_pre_save` exige `editar` también para altas con `id=0`; no basta con dividir el guard.
- Siguiente paso exacto: diseñar e implementar acciones separadas de alta/actualización y probar permisos exclusivos `crear`/`editar`, preservando payload y `HX-Redirect`. Luego revisar overlays legacy restantes de banco antes de elegir el próximo módulo. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — listado de `gob_presupuestos` UIX/permisos

- `modules/gob_presupuestos/views/presupuestos.php` adopta CoreForm/CoreChoice/CoreSelect/CoreDatepicker y CorePines en el preview de envío. Las affordances distinguen `crear`, `editar`, `eliminar`, `duplicar`, `enviar`, `aprobar`, `bulk` y `exportar`; preview PDF requiere `enviar` + `exportar`, y el envío confirmado directo se mantiene si solo existe `enviar`.
- Se preservan query params, filtros, ordenación, payloads de bulk/export, endpoints, métodos, navegación HTMX/push URL. El test SQLite de roles y manifest, runtime JSDOM de Alpine/CorePines, lint y auditor pasan. Vista en cero hallazgos estrictos; módulo 330 → 302, sin rebaseline.
- Pendiente descubierto: la vista del formulario declara `crear`, pero el único `gobp_pre_save`/guard exige `editar` también para altas. El UI evita ofrecer ese camino si falta alguno, sin rebajar autorización server-side.
- Siguiente paso exacto: inspeccionar el caller de guardado en `views/presupuesto_form.php`, dispatch de `router.php`, manifest y handler; definir rutas/handlers separados de creación y edición con permisos exactos y pruebas de alta/actualización. Luego `views/banco_precios.php` (8 campos estrictos). Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — catálogo Core UI/CorePines de `gob_presupuestos`

- `modules/gob_presupuestos/views/catalogo.php` normaliza controles y filtros con CoreForm/CoreSelect; cuatro diálogos aplican CorePines con `Object.create($data)`. Acciones de interfaz respetan permisos granulares y gestión de categorías comprueba la dependencia opcional `gob_compras`.
- Se mantienen nombres/payloads, endpoints/métodos, rutas, filtros y semántica HTMX, sin tocar la cascada de precios. Test SQLite contractual, runtime JSDOM Alpine/CorePines, lint y auditoría focal pasan. Catálogo queda en cero hallazgos estrictos; auditor global del módulo: 368 → 330, sin rebaseline. Falta smoke autenticado/visual.
- Siguiente paso exacto: inspeccionar `modules/gob_presupuestos/views/presupuestos.php` (9 campos estrictos), callers, acciones/permisos y contrato HTMX antes de editar; preservar filtros y operaciones. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — plantillas Core UI/CorePines de `gob_presupuestos`

- `modules/gob_presupuestos/views/plantillas.php` adopta CoreForm/CoreSelect en quince controles visibles con labels asociados; CoreButton/CoreBadge y `aria-pressed` normalizan acciones, conteo y favorito.
- Los tres diálogos pasan al ciclo CorePines (`Object.create($data)`, foco inicial, Escape y cierre explícito). Rutas, métodos/permisos del manifest, nombres de payload, valores y target/swap HTMX permanecen iguales.
- `tools/plantillas_uix_contract_test.php` renderiza desde SQLite `:memory:` y valida fixture, 15 controles/labels, 5 selects nativos, 3 diálogos y contrato HTMX. Vista con cero hallazgos estrictos; módulo 404 → 368, sin rebaseline. Lint y test focal pasan; falta smoke autenticado/visual.
- Graphify actualizado: 159.291 nodos y 180.738 relaciones. HTML no se regenera por el límite configurado de visualización (14.322 nodos); el reporte JSON y `GRAPH_REPORT.md` sí quedaron actualizados.
- Siguiente paso exacto: revisar callers, acciones y permisos de `gob_presupuestos/views/catalogo.php` (14 campos estrictos en el censo actual), separando selects/enums de cualquier comportamiento de precio antes de normalizar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — detalle CorePines de `gob_presupuestos`

- `modules/gob_presupuestos/views/presupuesto_detalle.php` migra campos, acciones y versión seleccionada a CoreForm/CoreSelect/CoreButton/CoreSelectable. Siete overlays pasan al contrato CorePines, sin backdrop-dismiss; cada form conserva acción, payload, permiso y swap HTMX.
- Runtime JSDOM con Alpine real confirma que `x-data="Object.create($data)"` retiene el estado reactivo después de que CorePines portaliza el modal. Render SQLite contractual, runtime modal, guardas JS/Alpine, PHP lint y auditor focal pasan: vista estricta 19 → 0; módulo 448 → 404, sin rebaseline.
- Siguiente paso resuelto en la continuación superior: `plantillas.php` ya adopta CoreForm/CoreSelect/CoreButton/CoreBadge y tres modales CorePines.

## Continuación 2026-09-24 — formulario de `gob_presupuestos`

- `modules/gob_presupuestos/views/presupuesto_form.php` adopta CoreForm/CoreSelect, CoreButton y CoreSelectable. Cliente usa búsqueda PineUI; enums y unidad mantienen select nativo. Payload hidden, acción `gobp_pre_save`, permisos y `#main-content`/`innerHTML` no cambian.
- El test de contrato protege clases, nombres de payload y semántica HTMX; lint, guardas JS/Alpine y auditor focal pasan. Vista: cero hallazgos estrictos de campo/botón/selección; módulo 521 → 448, sin rebaseline.
- Los dos overlays propios no se migran todavía: el portal CorePines separa su raíz del estado Alpine padre. Hace falta resolver ownership/teleport del estado para mantener bindings antes de adoptar el modal.
- Siguiente paso exacto: revisar `gob_presupuestos/views/presupuesto_detalle.php` (19 hallazgos estrictos) con sus callers, acciones y contrato modal; preservar permisos, payloads, rutas, targets y swaps. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — panel de captacion_vehiculos

- views/panel.php reemplaza los pickers adhoc de estado/prioridad/rechazo/traspaso por un modal CorePines, texto seguro y CoreSelect nativo; mantiene cvPanelPick/cvPanelPedirTexto, callbacks, filtros GET y payloads. El modal no se descarta por backdrop; Escape y acciones explícitas siguen el contrato CorePines.
- Fechas/precios adoptan CoreForm, casillas de selección CoreChoice, modo kanban/tabla CoreSelectable (aria-pressed) y acciones masivas CoreButton. No se cambian nombres de filtros, target/swap HTMX, preferencia cvVista, permisos, reglas ni colores configurables de estados del negocio.
- tools/panel_picker_runtime_test.js prueba foco/retorno, Escape, cancelación, texto hostil como texto, CoreSelect y las invariantes GET/HTMX. PHP lint, prueba CorePines modal, guard JS/Alpine y diff-check pasan. Auditoría estricta de panel.php: cero campos, botones y seleccionados; Captación 675 → 640, sin rebaseline.
- Smoke autenticado/visual pendiente. El censo 640 se concentra en deuda distribuida por otras vistas/helpers y paletas (521); no se toma cada color de estado como error sin clasificar su origen. Siguiente paso exacto: revisar el diff preexistente y estado de modules/energia/views/panel.php, sus callers y contrato antes de editar; preservar cambios no atribuibles y excluir modules_lab/ y docker/.

## Continuación 2026-09-24 — controles y acciones de `captacion_vehiculos`

- `modules/captacion_vehiculos/views/form.php` migra a CoreForm el teléfono del preflight y su label asociado, y el consentimiento de duplicado a CoreChoice. Los botones estáticos y generados en runtime usan CoreButton; las clases oficiales llegan por la configuración ya montada en `data-cv-cfg`.
- Se preservan rutas, permisos/métodos del manifiesto, IDs y payloads `dup_check`, `dup_confirmar`, `dup_forzar`, `captacion_save` y `borrador_guardar`, el formulario oculto por servidor, la barrera de guardado y el ciclo HTMX. Test SQLite `:memory:` y JSDOM verifican el alta y ramas de bloqueo/forzado; lint y guard JS pasan. Auditoría de Captación: 833 → 766, sin rebaseline; los 18 campos del generador `cv_input_cls()` siguen siendo falsos positivos del auditor porque su salida real ya procede de `ui_field_classes()`.
- Los paneles de duplicado pasan sus tonos semánticos a Theme V2: bloqueo `danger`, aviso `warning`, archivo `info`, liberada `neutral`, cliente/borrador `special` y libre `success`. La vista queda sin detecciones de paleta; el runtime JSDOM comprueba que ramas bloqueo/aviso/archivo/libre conservan tono y barrera de guardado.
- El censo de Captación queda en 675 detecciones (desde 833 al comenzar este formulario), sin rebaseline; la vista `form.php` no registra ya paleta.
- `views/panel.php` está limpio en el worktree. La inspección confirma filtros GET conservados fuera de `#cv-panel-region`, con nombres `q/estado/com/plat/tipo/prov/marca/prio/doc/fd/fh/pmin/pmax/arch/sc/pa`, CoreHero delegado al helper y tablero kanban de dominio. Antes de migrar los 9 campos/2 botones/2 estados/89 tonos, resolver el picker: `pedirOpcion()` y `pedirTexto()` crean overlays en `body` mediante `innerHTML`, con selectores/botones inline y sin CorePines/CoreSelect. La adopción debe conservar callbacks y payloads de estado/prioridad/rechazo/traspaso, reemplazar las interacciones por contrato CorePines y montar CoreSelect sólo donde aplique; añadir prueba runtime focal. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — forecast y barrido global

- `sistema_seguimientos/views/forecast.php` migra sus cuatro métricas a CoreKpiCard con acento neutral, el botón snapshot a CoreButton y el total weighted a tinta de contenido. Se conservan los cálculos/formato, `gpc_forecast.ver`, POST `pipeline_snapshot` y target/swap HTMX.
- `tools/forecast_uix_contract_test.php` renderiza un prospecto SQLite `:memory:` y protege importes, conversión, permiso/manifiesto y HTMX. PHP lint y prueba focal pasan; los siete desvíos de la vista quedan resueltos y el módulo baja 36 → 29, sin rebaseline. La auditoría global actual cuenta 14.831 detecciones; no se modifica el trinquete.
- Censo restante de `sistema_seguimientos`: 19 pieles detectadas en shims de preview; 5 paletas reales (tres overlays en `_helpers.php`, un error de `ai_summary.php` y un texto en `prospects.php`); dos estados seleccionables del mapa; dos insignias de Dashboard a validar por semántica de lead; un avatar en `prospects.php` detectado como botón. El total de 29 no se trata como 29 errores sin revisar esas excepciones.
- Siguiente paso exacto: iniciar `captacion_vehiculos` por `views/form.php` (10 botones, 2 campos y 146 tokens de paleta en la auditoría vigente). Leer callers, `BUILD_SPEC.md`, CoreForm/CoreAction, manifiesto y contratos del flujo de alta/edición; separar piel de reglas de duplicados antes de editar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — `sistema_seguimientos/views/followup.php`

- La vista adopta CoreButton/CoreSelectable/CoreBadge y acentos/tokens Theme V2; `gpc_color_palette()` permanece dato de dominio para etapas configurables.
- Las acciones convertir/reactivar se muestran sólo con `gpc_prospects.editar`, el permiso del handler `prospect_move`. Drag/drop conserva `followup_move`, `id`, `followup_stage_id`, `#main-content` y `innerHTML` mediante formulario HTMX; listeners locales/idempotentes reemplazan los globales y se elimina la mutación DOM manual.
- Verificación: `tools/followup_uix_contract_test.php`, `tests/sistema_seguimientos_followup_runtime_test.js` (dos montajes), PHP lint, `tests/module_fragment_javascript_guard_test.js`, auditoría estricta de la vista en cero y `git diff --check`. Sin rebaseline; smoke autenticado/visual pendiente.
- El censo vigente deja 53 detecciones: 19 se originan en shims/helpers compartidos, dos en dashboard, quince en equipo, seis en forecast, dos estados del mapa, y el resto en varias pieles heredadas. Se corrigió aparte un falso positivo del auditor: un comentario JS de `_prospect_import_review.php` contenía `<select>` literal, interpretado como markup; ahora el comentario dice “selector” y `prospect_import_review_uix_contract_test.php` protege que no reaparezca. Import-review queda en cero campos estrictos.
- Siguiente paso exacto: abrir `views/_helpers.php`, sus callers y `tools/shared_helpers_uix_contract_test.php`; distinguir shim de preview, HTML emitido y tonos/datos de dominio. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — dashboard, notas rápidas

- Los dos textareas del popup de respuesta/servicios adoptan CoreForm y labels asociados; ya no reciben una piel inline que anulaba el control del core.
- Se conservan IDs leídos por JS, valores/payloads (`id`/`note`, `id`/`services`), acciones, permisos y lifecycle existente.
- Test de contrato y render en SQLite sin warnings, PHP lint, guard JS/Alpine y diff-check pasan. Dashboard en cero campos estrictos; módulo 100 → 98, sin rebaseline.
- Siguiente paso exacto: inspeccionar callers, respuesta HTML fragmentaria y contrato de `modules/sistema_seguimientos/actions/prospect_history.php`; migrar sólo sus campos/acciones/badges/piel sin alterar payloads, cierre del fragmento o destino HTMX.

## Continuación 2026-09-24 — historial remoto y lifecycle pendiente

- `actions/prospect_history.php` migra campos, botón e insignias a primitives Core/Theme V2. Conserva respuesta HTML/JSON, payloads, IDs, permisos del manifiesto y estructura de respuesta.
- Hallazgo de integración: el drawer caller asigna la respuesta a `target.innerHTML` y no la procesa como fragmento HTMX. La respuesta incluye un formulario `hx-post` a `#main-content`, pero activarlo sin rediseñar su URL/retorno puede terminar mostrando la lista por fallback porque no aporta `mode`/`id`. Se mantiene el montaje actual hasta definir el contrato correcto; no se añade `htmx.process()` como arreglo local.
- `tools/prospect_history_uix_contract_test.php` protege markup, permisos y caller. Falta una decisión de navegación/respuesta y smoke autenticado.

## Continuación 2026-09-24 — importador CSV/Sheets

- `_prospect_import.php` sustituye la capa propia de dropzone/DataTransfer por CoreFilePond; `storeAsFile` preserva `csv_file` multipart. El límite UI coincide con el menor entre `upload_max_filesize` y `post_max_size`, sin un nuevo tope fijo.
- URL única/múltiple, `progress_token`, endpoint de progreso, acción declarada, POST y swap no cambian. `prospects.php` comprueba `gpc_prospects.importar` tanto para enlace como para modo directo.
- Test de render SQLite y manifest/payload, suites vecinas, PHP lint, runtime CoreFilePond, guard JS y auditor/diff-check pasan. La superficie queda en cero; módulo 106 → 100, sin rebaseline. Smoke visual autenticado pendiente.
- Siguiente paso exacto: leer callers/contrato y cubrir con render SQLite los dos controles reportados en `modules/sistema_seguimientos/views/dashboard.php`; mantener filtros, acciones, permisos y swaps.

## Continuación 2026-09-24 — cartera UIX/permisos

- `modules/sistema_seguimientos/views/clients.php` adopta CoreForm/CoreSelect/CoreBadge y CoreButton/CoreSelectable; seis controles de edición tienen label asociado y la vista queda sin desviaciones estrictas.
- Alta/edición/borrado/exportación sólo aparecen con su permiso de acción del manifiesto. Una URL de formulario directa sin permiso no muestra mutaciones. Se mantienen handlers, nombres, payloads, filtros, `#main-content`/`innerHTML` y navegación/push URL.
- El test SQLite `:memory:` renderiza lista, alta, edición y lectura restringida, y contrasta acciones/permisos del manifiesto. PHP lint, auditoría focal y diff-check pasan; módulo 114 → 106, sin rebaseline. Smoke visual autenticado pendiente.
- Siguiente paso exacto: leer callers y contratos de `modules/sistema_seguimientos/views/_prospect_import.php`; preservar CoreFilePond, upload multipart y el flujo HTMX al normalizar sus tres campos, acción, avisos y colores.

## Continuación 2026-09-24 — campañas UIX/permisos

- `modules/sistema_seguimientos/views/campaigns.php` adopta CoreForm/CoreSelect/CoreButton, CoreBadge/Theme V2, CoreKpiCard y la rampa oficial de ECharts; la vista queda en cero desvíos UIX estrictos. Dos campos usan variante Core `text` conforme al contrato de inputs numéricos.
- Se conserva el contrato de las seis acciones de manifiesto (permiso/método), nombres y payloads, rutas y HTMX. Alta, edición, borrado y despacho sólo se ofrecen con su permiso respectivo; un test SQLite `:memory:` renderiza lista/ficha y perfil de sólo lectura.
- PHP lint, test focal y pruebas vecinas, guard JS/Alpine y diff-check pasan. Auditoría del módulo 119 → 114; sin rebaseline. Smoke visual autenticado pendiente.
- Siguiente paso exacto: inspeccionar callers, contrato UIX y render posible de `modules/sistema_seguimientos/views/clients.php` (5 campos, 2 botones y 1 insignia); conservar contratos de cartera y dejar fuera `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Kanban UIX/lifecycle

- `modules/sistema_seguimientos/views/kanban.php` normaliza controles, acciones, selector de modo, badges/estados, modal y toast; se conserva la tabla agrupada por etapa y CoreList queda compatible.
- Drag/drop usa listeners locales/idempotentes y formulario HTMX a `kanban_move`, preservando `id`, `kanban_stage_id` y `#main-content`/`innerHTML`. No quedan `fetch` ni asignaciones manuales a `main-content.innerHTML` en la vista.
- Test SQLite `:memory:`, PHP lint, guarda JS/Alpine, runtime/modal CorePines, test HTMX y diff-check pasan. Auditoría global del módulo 188 → 143; Kanban 43 → 0, sin rebaseline.
- Corregido: `delete_stageless` ya no muta desde POST a la vista. El dispatcher declara `kanban_delete_stageless` con `gpc_kanban.eliminar`; el guard común valida POST y la operación borra relaciones/prospectos dentro de transacción por lotes. Se preservan payload, confirmación y swap HTMX.
- El test/lint focal y el manifiesto pasan. El validador global sigue fallando por `crm_gestion_obras` sin baseline (1004 desvíos); baseline intacta. Falta smoke autenticado con grupo no administrador.
- Siguiente paso exacto: inspeccionar callers, acciones y contrato/render de `modules/sistema_seguimientos/views/campaigns.php`; normalizar sus 6 campos, 4 acciones, insignias y tonos sin alterar nombres, payloads, rutas ni swaps. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — listado de prospectos UIX/lifecycle

- `modules/sistema_seguimientos/views/prospects.php` migra filtros a CoreForm/CoreSelect, selección/acciones a CoreChoice/CoreButton y estados de lead/SLA/status a tonos Theme V2. La colección agrupada por sector/subsector se conserva como layout de dominio (CoreList queda `compatible`, no se fuerza una tabla que alteraría agrupación/filtros).
- El popup de respuesta usa CorePines Modal y Toast; desaparece el Escape global por render HTMX. Feedback de asignación usa CorePines Toast. El borrado masivo envía `op=delete` e `ids[]` por formulario HTMX y respeta `#main-content`/`innerHTML`, ya no recompone el shell con `innerHTML` manual.
- Se preservan filtros `q/section/sector/sub/score/tag`, rutas, permisos y los payloads `id/note` y `op/ids[]`. Contrato de render SQLite `:memory:`, tests vecinos, PHP lint, guard JS/Alpine, runtime/modal contractual y diff-check pasan. Auditoría módulo: 217 → 188, sin rebaseline; falta smoke autenticado/visual.
- Siguiente paso exacto: revisar callers, contratos y tests de `modules/sistema_seguimientos/views/kanban.php` (máxima deuda visible restante del módulo: 32 paletas, 5 botones, 4 insignias y 2 estados seleccionados), con atención al drag/drop y sus eventos; excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — formulario de prospecto UIX

- `modules/sistema_seguimientos/views/_prospect_form.php` adopta CoreForm/CoreChoice/CoreSelect/CoreButton y CorePines Modal. La raíz del modal de etiquetas mantiene su estado Alpine al portarse a `body`; los chips y el `FormData` reflejan `tag_ids[]` con actualizaciones de DOM seguras. Subsector usa `CoreSelect.setOptions()` con fallback `textContent`; se preservan actions, payloads, permisos y HTMX.
- Contrato de render crear/editar SQLite `:memory:`, pruebas de helpers/detalle/config/importación, runtime CoreSelect/CorePines/HTMX, guarda JS/Alpine, auditor focal y `git diff --check` pasan. Vista en cero hallazgos; módulo 232, sin rebaseline. Falta smoke autenticado/visual.
- Siguiente paso exacto: leer callers, contrato y test de `modules/sistema_seguimientos/views/prospects.php` (8 campos, 5 botones y 2 insignias), clasificar filtros/listado y navegación antes de modificar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — importación de prospectos UIX

- `sistema_seguimientos/views/_prospect_import_review.php` adopta CoreSelect, CoreChoice, CoreForm, CoreButton y acentos Theme V2. `CoreSelect.setOptions()` actualiza catálogos dependientes; los cambios programáticos sincronizan wrappers y el handler local de filas evita listeners globales repetidos en HTMX.
- Se preservan nombres de campos, acciones, permisos, confirmación y target/swap. El test de render SQLite `:memory:`, las pruebas cercanas, PHP lint, guard JS y diff-check pasan; auditoría focal 51 → 1 falso positivo de comentario y módulo 318 → 268, sin rebaseline.
- Siguiente paso exacto: leer callers, contrato y prueba de `sistema_seguimientos/views/_prospect_form.php` (14 campos, 6 botones), clasificar binds Alpine/HTMX y piel cromática antes de modificar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — clases de score en salidas standalone

- Las acciones HTML standalone `prospect_present` y `prospects_pdf` usan `gpc_lead_score_output_class()` para emitir las clases CSS literales hot/warm/cold; se preservan CSS y markup visible, incluido fallback cold.
- El contrato shared helpers valida los cuatro casos de mapeo, los selectores CSS de ambas salidas y las acciones del manifiesto. Lint focal pasa; auditoría de `sistema_seguimientos`: 320 → 318, interpolación 2 → 0; no se rebaselinea.
- Siguiente paso exacto: leer contratos, callers y estado de `modules/sistema_seguimientos/views/_prospect_import_review.php` (51 hallazgos) y estandarizar allí campos/acciones sin alterar nombres, payloads ni HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — helpers compartidos de sistema_seguimientos

- `views/_helpers.php` migra header, asignación, campana, búsqueda y plantillas a primitivas core; conserva piel local de geometría ya existente vía `ui_badge_skin_classes()` y deja `gpc_color_palette()` como dato de dominio.
- Los listeners de búsqueda, timeline y plantillas usan eventos Alpine `.window`; CoreSelect refresca opciones dinámicas. Contratos de ruta/evento y navegación HTMX se conservan.
- Test shared helpers, detalle y configuración en SQLite `:memory:`, PHP lint, guard JS/Alpine y diff-check pasan. Auditoría del módulo: 350 → 320; no se rebaselinea.
- El trinquete global confirma la mejora, pero falla por el paquete ajeno `crm_gestion_obras` (nuevo, 1004 hallazgos, sin fila en baseline); no se tocó el baseline.
- Siguiente paso exacto: estandarizar `views/_prospect_import_review.php` (51 hallazgos) tras leer sus contratos/callers, sin alterar nombres, payloads ni HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — rutas de recuperación de sistema_seguimientos

- Corregidas las acciones de recuperación para coincidir con los pares vista/acción que despacha el core: aliases propios para General con permiso `gpc_config.gestionar`; dashboard conserva `gpc_dashboard.ver`.
- Declaradas también `prospect_reply` y `prospect_services` usadas por el popup dashboard bajo `gpc_prospects.editar`; el test ahora contrasta todos los pares vista/acción de ambos callers.
- El guard local de recuperación de archivo admite ambos permisos por contexto; el dispatcher y el guard común continúan aplicando método, origen y permiso exacto del manifiesto.
- Test focal y lint PHP/JSON pasan; 17 tabs renderizados con SQLite `:memory:`. La validación global de manifiestos sigue teniendo un fallo previo ajeno a este módulo (`crm_gestion_obras`, paquete sin baseline UI), sin regrabar baselines.
- Siguiente paso exacto: normalizar UIX de `modules/sistema_seguimientos/views/config.php`, empezando por los campos visibles y manteniendo nombres, payloads, permisos y semántica HTMX. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Proyectos detalle UIX

- `modules/proyectos/views/detalle.php` pasa de 264 marcas estrictas (43
  campos, 8 botones, 4 badges, 209 clases cromáticas) a cero. Se migraron
  variantes por elemento, labels asociados, pieles de acciones y roles/tokens
  Theme V2. `pj_input_cls()` añade variantes Core con default `text`, y
  `pj_label()` un `for` opcional escapado; ambas extensiones mantienen
  compatibilidad con llamadas anteriores.
- Se conservaron rutas, permisos, payloads, acciones, tabs, semántica HTMX,
  controles y comportamiento Alpine. No se cambió baseline. Auditoría del módulo
  Proyectos: 880 → 601.
- Test focal, PHP lint, guard JS y diff-check pasan. El harness de render falla
  antes de ejecutar la vista (`no such table: groups`) y no se reintentó para no
  modificar la base preview compartida; smoke visual autenticado pendiente.
- Fuera del corte quedan otros archivos del módulo, los renderers compartidos
  `pj_progress_bar()`/`pj_semaforo()` y el ciclo de vida local del modal IA.
- Siguiente paso exacto: priorizar la deuda estricta posterior al barrido,
  leer documentación/contratos/callers de `sistema_seguimientos` y escoger su
  superficie con mayor número de campos/acciones/badges que no sean solo pieles.
  Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Expediente contractual de Energía

- `modules/energia/views/contract_detail.php` normaliza 12 campos visibles, 22
  acciones, 18 badges y pieles de estados/incidencias/etiquetas con primitives
  Core y tonos Theme V2; conserva colores configurables validados, permisos,
  rutas, payloads, CorePines, tabs Alpine y contratos HTMX.
- Contrato UIX, PHP lint, guardia JS, auditoría focal y diff-check pasan. Vista
  en cero hallazgos; Energía 641 → 557, baseline intacta. El test de catálogo
  continúa con error interno no controlado (`74a24ac8b8ac279d`), ya fallaba
  antes de este corte; smoke autenticado/visual pendiente.
- Siguiente paso exacto: leer documentación local, contrato, callers y pruebas
  de `modules/proyectos/views/detalle.php` (55 hallazgos estrictos) y clasificar
  bindings antes de editar. Excluir `modules_lab/` y `docker/`.
- `graphify update .` completado: 159150 nodos, 180514 aristas y 14249
  comunidades; el HTML no se regenera por superar el límite visual de 5000.

## Continuación 2026-09-24 — Energía formulario contractual

- `modules/energia/views/form.php` normaliza 41 controles, 14 declaraciones
  fuente de acciones/enlaces y una insignia a primitives Core. Se conservan
  rutas, permisos, campos, payload, navegación de fases, CoreSelect,
  CoreDatepicker, CoreFilePond, HTMX multipart y estados dinámicos de alcance.
- Contrato UIX, PHP lint, auditoría y diff-check pasan. La vista queda sin
  hallazgos estrictos de campo/botón/insignia; auditoría de Energía 757 → 699,
  sin rebaseline. Restan paletas de avisos y colores dinámicos semánticos;
  smoke autenticado/visual pendiente.
- Siguiente paso exacto: inspeccionar callers/contrato de
  `modules/energia/views/panel.php` (45 hallazgos estrictos) y fijar sus
  invariantes antes de editar. Preservar cambios existentes; excluir
  `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Google Business SEO local

- `modules/google_bussines/views/seo.php` adopta variantes CoreForm/CoreChoice, CoreSelect nativo, botones, badges semánticos, progreso CoreStates accesible y CorePines Modal. Se enlazaron labels/IDs; apertura, foco y cierre delegan en el core. Sin cambios a rutas, permisos, acciones, payloads, `FormData`, exportación, partial HTMX ni ECharts.
- Prueba focal `tests/google_bussines_seo_ui_contract_test.php`, PHP lint y diff-check pasan. El censo UIX del módulo baja 899 → 818; la vista SEO queda sin hallazgos estrictos de campo/botón/insignia y conserva 53 colores por clasificar. Baseline intacta; falta smoke autenticado/visual.
- El backdrop ya no cierra para respetar el contrato CorePines; Escape lo gestiona el runtime y los cierres explícitos usan `data-core-pines-modal-close`.
- Censo global: `energia` suma 757 hallazgos / 451 no cromáticos; sigue como candidato accionable principal. `crm_gestion_obras` suma 1004, pero 966 son paletas y 38 badges; no priorizarlo por encima de deuda estricta.
- Siguiente paso exacto: reauditar `energia` por vista y leer callers/contrato para elegir su mayor superficie estricta; preservar cambios existentes y excluir `modules_lab/` y `docker/`.

Estado: en ejecución. Alcance: módulos externos staff y sus integraciones con
shell, HTMX, Alpine, mounts y manifiestos. Excluye `docker/`, Labs y la
reescritura visual masiva de deuda histórica sin corte verificable.

Continuación 2026-09-24 — `energia/views/panel.php` normaliza 22 controles
visibles, acciones, badges, estados de modo y filtros KPI con CoreForm,
CoreButton, CoreBadge/UISelectable; seis métricas usan CoreKpiCard con tonos
Theme V2. Cuatro avisos/filtros cromáticos migran a pieles semánticas Core. Se
preservan filtros, rutas/targets HTMX, CoreSelect/Datepicker, CoreList v1 y
fragmentos lazy. Test UIX, PHP lint, guardia JS, auditoría focal y diff-check
pasan; panel sin hallazgos, módulo 699 → 641, sin rebaseline. El test de
catálogo vuelve a fallar con error interno no controlado
(`446608c3bff3561d`); smoke autenticado/visual pendiente. Siguiente paso exacto:
inspeccionar contrato, callers y pruebas de `energia/views/contract_detail.php`
(84 hallazgos) antes de editar. Excluir `modules_lab/` y `docker/`.

## Decisión

Cada responsabilidad global pertenece al core. Los módulos sólo consumen
`crmOpenView`/`crmReloadMainContent`, las fábricas Alpine y los mounts públicos.
Una vista de menú o un mount `sidebar.main` es la única fuente primaria de una
entrada de rail, nunca ambas.

## Cortes

1. Retirar configuración HTMX y teardown Alpine propios; sustituir recargas de
   shell por navegación fragmentaria oficial.
2. Resolver todos los duplicados `views[].menu`/`sidebar.main` y añadir una
   guarda que no admita regresiones.
3. Completado: migrar las reparaciones Alpine locales a `crmAlpineFactory`;
   la guarda prohíbe `Alpine.initTree()` dentro de módulos.
4. Completado: Peluquería Canina no ejecuta DDL ni abre conexiones desde
   vistas/mounts/acciones. Su esquema de instalación y la migración versionada
   `20260922_000001_add_public_tokens_and_indexes.sql` convergen instalaciones
   nuevas y heredadas antes de servir el módulo.
5. En curso: migrar UI legacy por módulos, empezando por los que aumentaron su
   baseline; no regrabar la línea base para ocultar deuda. Peluquería Canina
   queda en 0 desvíos (57 -> 0) mediante `ui_field_classes`,
   `ui_button_classes` y `ui_badge_classes`, sin alterar su baseline. OFTA
   Urología ya retiró sus shims locales de primitivas (33 -> 1), incluidos
   campos con geometría clínica y estados semánticos. El único hallazgo restante
   es una limitación conocida del parser de campos ante un `?>` anterior al
   atributo `class`, que se tratará con la guarda core en un corte dedicado.
   `ofta_estadisticas` migró opciones, insignias y alertas a primitivas del core
   (64 -> 16); los 16 hallazgos restantes son opciones con llamadas oficiales
   que el parser no interpreta por comillas PHP anidadas.
   `ofta_agenda` retiró shims, normalizó alertas/insignias/paletas y migró los
   botones y estados seleccionados reales (152 -> 103). El triage estricto
   posterior detecta variantes incorrectas en campos de opción/select; no
   atribuir estos hallazgos a una limitación de alias. Baseline intacto.
   `ofta_refractiva` retiró shims de primitivas y migró la insignia de
   navegación y tonos fijos de avisos (80 -> 65). La auditoría estricta por
   variante normalizó radios, selects y áreas de texto: 0 desvíos, baseline
   intacto.
   `ofta_exploraciones` retiró shims y migró avisos/paleta de vistas,
   selección de exploración y un botón (259 -> 213); baja de 10 por debajo de
   su baseline sin regrabarlo. Después consolidó `nxConfirm` en una sola
   implementación CorePines con botones oficiales (213 -> 195); no quedan
   botones ni colores fijos en el auditor. Los campos pasan ahora por triage
   estricto de variante; los 15 ternarios restantes describen registros
   anulados.
   `ofta_core` retiró los shims del kit, migró avisos y paletas a tokens/roles,
   montó `nxConfirm` sobre CorePines y normalizó botones/estados seleccionados
   de vistas y fragmentos (189 -> 130). Queda por debajo de su baseline 157,
   intacto; quedan 46 desvíos tras el triage estricto de variantes (2026-09-23).
   `ofta_informes` completó su migración UI (67 -> 0): sin shims locales,
   variantes de campo según tipo y tonos semánticos; baseline intacto.
   `ofta_ingresos` retiró sus shims, adoptó primitivas para selección de
   sociedades/baremos/gastos, navegación actual, badges y avisos semánticos
   (156 -> 115), por debajo del baseline intacto 150. Tras activar la
   validación estricta de variantes quedan 39 desvíos por revisar.
   `ofta_tratamientos` retiró shims y normalizó tanto selección estática como
   selección dinámica de diagnósticos, consentimientos, láser, intervenciones
   y tratamientos; feedback, avisos y navegación adoptan semántica del core
   (194 -> 166), por debajo del baseline intacto 184. Tras validar variantes
   estrictamente quedan 71 desvíos por revisar.
   `ofta_stock` retiró shims y normalizó las 18 cascadas/filas seleccionadas,
   navegación, badge, aviso accionable y colores de error (169 -> 127), bajo
   el baseline intacto 158; tras validar variantes estrictamente quedan 26
   desvíos por revisar.

   Continuación `crm_gestion_obras`: Postventa, detalle de obra y detalle de
   Postventa consumen las primitivas correctas. Los 48 controles de
   `proyecto_detalle.php` son 45 variantes `ui_field_classes()` y tres montajes
   `CoreFilePond`; los 7 de `postventa_detalle.php` ya migraron a selects,
   fecha, textareas y FilePond. También se normalizaron selección, búsqueda y
   estado bulk en `proyectos.php` (5), `trabajadores.php` (4) y
   `proveedores.php` (3), además de filtros, umbral IA y formulario de garantía
   (6) y filtros/formulario de clientes/facturas (4), conservando bindings,
   valores iniciales, permisos, selección y acciones. El auditor del módulo
   baja de 105 a 17 campos y de 1576 a 1446 desvíos totales;
   baseline histórica intacta. El auditor
   común clasifica `data-core-filepond` como primitiva especializada, no como
   estilos aplicados al input fuente.

   Los campos del módulo ya están en cero hallazgos estrictos. La primera
   normalización localizada de paleta corrigió aliases de botones compactos y
   tonos estructurales de resumen, cronograma y tareas (1387 → 1367; 0 campos,
   botones y seleccionados; 48 insignias; 1319 paletas). En
   `proyecto_detalle.php` quedan 101 detecciones, que se revisarán por
   significado antes de cada migración; se preservan hitos y severidades de
   dominio. No trasladar ni regrabar la línea base.

   CRM Gestión Obras: detalle de proyecto ya migró los dos overlays vanilla a
   CorePines (portal, ARIA, foco, Escape, cancelación, swaps HTMX y tokens de
   botón), conservando sus acciones/campos. Iconos y enlaces decorativos usan
   Theme V2. Auditoría estricta: 1299 → 1281; `proyecto_detalle.php` 33 → 15
   marcas. Las 15 restantes son tonos funcionales demostrados de Gantt/hitos,
   vencimientos/progreso, pagos, evaluación y advertencias; no se rebaselina.
   Siguiente: escoger el módulo externo con mayor deuda UI estricta y abordar
   una superficie acotada con triage de primitivas y bindings. Mantener Labs y
   `docker/` excluidos.

   Correduría de Seguros es el siguiente módulo por volumen de auditoría
   (1794 antes del corte). En `views/comisiones.php` se normalizaron 16 campos
   y cinco acciones; filtros, handlers, permisos, valores, anchos de edición y
   HTMX se conservan. La vista queda en 0 campos/botones; el módulo pasa 1794 →
   1760 sin rebaseline. El control mensual deja de usar clases de label y el
   enlace Editar deja de consumir clases `select`. En `views/comunicaciones.php`
   se normalizaron 28 cajas entre filtros y formularios, con variantes según
   elemento y geometría, y el enlace Editar adopta `ui_button_classes()`. Se
   conservan rutas, bindings, permisos, valores y swaps; el checkbox `sr-only`
   del switch permanece como excepción justificada. Auditoría 1760 → 1728, sin
   rebaseline. Las cinco acciones de esa vista también adoptan `primary`/
   `secondary` `sm`; la auditoría termina en 1713 (201 campos, 56 botones, 42
   insignias, 7 seleccionados, 1407 paletas), sin rebaseline. El input del
   combobox compartido también adopta `text/sm` manteniendo `pl-8 pr-3`, hidden
   `client_id`, búsqueda delegada y selección. Auditoría acumulada 1760 → 1709
   (200 campos, 56 botones, 42 insignias, 7 seleccionados, 1404 paletas), sin
   rebaseline. En `views/poliza_form.php` se normalizaron sus 23 campos y dos
   botones; en `views/cliente_form.php`, 20 controles visibles y dos botones,
   conservando `cs-invalid`, repoblado, Alpine, navegación HTMX y bindings. El
   radio `client_type` permanece como excepción documentada por ser `sr-only`
   y delegar su superficie al hermano `peer-checked`; la fecha opcional pide
   ancho `auto`, y los botones componen `inline-flex` fuera de la primitive.
   Auditoría acumulada 1676 → 1646 (157 campos, 52 botones, 42 insignias,
   7 seleccionados, 1388 paletas), sin rebaseline. En `views/campana_form.php`
   se migraron 10 cajas y cuatro botones, manteniendo cuatro inputs
   `sr-only` como estado documentado. Se conservaron segmentación, bindings,
   callbacks y HTMX. Auditoría acumulada 1646 → 1617 (147 campos, 48 botones,
   42 insignias, 7 seleccionados, 1373 paletas), sin rebaseline. En
   `views/factura_form.php` se normalizaron once cajas y dos botones; los
   importes readonly usan campos oficiales y desaparece una clase de etiqueta
   mal aplicada. Se retienen formato decimal, selección cliente-póliza, cálculo
   y HTMX; `invoice_type` queda como excepción `sr-only` documentada. Auditoría
   acumulada 1617 → 1597 (136 campos, 46 botones, 42 insignias, 7 seleccionados,
   1366 paletas), sin rebaseline. En `views/siniestro_detalle.php` se migraron
   doce cajas, las tres acciones detectadas y dos botones de encabezado que el
   auditor omitía; se conservaron errores, Alpine, permisos y contratos HTMX.
   Auditoría acumulada 1597 → 1574 (124 campos, 43 botones, 42 insignias, 7
   seleccionados, 1358 paletas), sin rebaseline. En `views/cotizacion_form.php`
   se normalizaron diez cajas, el campo mensual readonly, las cuatro acciones
   auditadas y dos acciones más del repetidor/selector. Queda el radio `sr-only`
   justificado. Auditoría acumulada 1574 → 1540 (114 campos, 39 botones, 42
   insignias, 7 seleccionados y 1338 paletas), sin rebaseline. El buscador
   remoto adoptó después el select fuente CoreSelect/PineUI: `cli_search` se
   adapta mediante `setOptions()`, con `client_id` único, opción seleccionada
   estable, debounce de 300 ms, búsqueda local de resultados visibles, teclado
   del core y carreras de red descartadas. En `includes/mod_tareas.php` se migraron diez controles
   a variantes oficiales y sus seis selects montan CoreSelect; la edición y los
   errores sincronizan también el trigger PineUI. En `views/tareas.php`, los
   tres selects de acciones masivas usan CoreSelect, con reset visual tras
   `task_bulk`; fecha y checkbox de selección adoptan primitivas. El checkbox
   circular de completar retiene su expresión semántica. Auditoría acumulada
   1540 → 1502 (99 campos, 39 botones, 42 insignias, 7 seleccionados y 1315
   paletas), sin rebaseline. Pasan contratos focales estáticos, JSDOM y sintaxis;
   falta smoke autenticado. En `views/documentos.php` CoreSelect cubre filtros,
   bulk, tipo y seis vínculos; CoreFilePond cubre ambas cargas con el mismo
   tamaño/allowlist y sin listeners drag/drop paralelos. La edición hidrata
   selects después del reset diferido, y los contratos HTMX y de acciones se
   mantienen. La auditoría acumulada baja 1502 → 1468 (89 campos, 39 botones,
   42 insignias, 7 seleccionados, 1291 paletas), baseline intacta. Pasa contrato
   estático, runtime JSDOM y PHP lint; smoke autenticado pendiente. También se
   cubrió la carrera de reset CoreSelect en `csTaskOpen()`.
   En `views/cumplimiento.php` se normalizan los nueve campos, todos los
   selects visibles (PineUI para cliente/póliza) y las acciones manuales de
   cabecera, fila, bulk y submit. El adjunto adopta CoreFilePond con el mismo límite y
   allowlist server-side; CoreSelect conserva valores de edición tras el reset
   diferido. Se preservan rutas, permisos, payloads y HTMX. Auditoría acumulada
   1468 → 1421 (80 campos, 36 botones, 42 insignias, 7 seleccionados, 1256
   paletas), sin rebaseline; vista sin findings estrictos de campo/botón. Pasan
   contrato estático, JSDOM y lint; smoke autenticado pendiente.
   En `views/siniestro_form.php` se normalizaron siete controles a variantes
   correctas y CoreSelect/PineUI buscable para pólizas, además de sus dos
   botones. Se preservan `cs-invalid`, valores `old`, validaciones de póliza,
   payload y navegación HTMX. Auditoría acumulada 1421 → 1407 (73 campos, 34
   botones, 42 insignias, 7 seleccionados, 1251 paletas), sin rebaseline; la
   vista queda sin hallazgos estrictos de campo/botón. Pasan contrato estático,
   PHP lint y `git diff --check`; smoke autenticado pendiente.
   `views/polizas.php` normaliza los seis campos detectados y adopta CoreSelect
   en los siete selects: PineUI buscable para agentes/compañías y acciones bulk
   sincronizadas por `setValue()`. Mantiene filtros, FormData, permisos y
   operaciones `pol_bulk`. Auditoría acumulada 1407 → 1393 (67 campos, 34
   botones, 42 insignias, 7 seleccionados, 1243 paletas), sin rebaseline; cero
   campos estrictos en la vista. Pasan contrato estático, runtime JSDOM, lint y
   `git diff --check`; smoke autenticado pendiente.
   `views/ticket_detalle.php` normaliza sus seis controles, adopta CoreSelect
   para estado, agente y vínculos de entidad, y migra cinco botones manuales a
   variantes oficiales. Preserva Alpine, errores, old, permisos, validación de
   cliente y acciones `tik_*`. Auditoría acumulada 1393 → 1371 (61 campos, 29
   botones, 42 insignias, 7 seleccionados, 1232 paletas), sin rebaseline; cero
   campos/botones estrictos en la vista. Pasan contrato estático, runtime
   JSDOM, lint, primitivas y diff-check; smoke autenticado pendiente.
   `views/tickets.php` normaliza seis hallazgos y adopta CoreSelect en todos
   sus selects; el modal filtra los catálogos de vínculos por asegurado con la
   API pública `setOptions()` y resetea con `reset()`. Se preservan filtros,
   payloads `tik_save`/`tik_bulk`, permisos y navegación. Auditoría acumulada
   1371 → 1351 (55 campos, 28 botones, 42 insignias, 7 seleccionados, 1219
   paletas), sin rebaseline; vista en cero campos/botones estrictos. Pasan
   pruebas estática/JSDOM, lint, primitivas y diff-check; smoke autenticado
   pendiente.
   `views/informes.php` normaliza cinco controles y monta CoreSelect en el
   modal dinámico; exportación/programación/periodo adoptan botones oficiales
   con estado accesible. Conserva payload, permisos y HTMX. Auditoría acumulada
   1351 → 1336 (50 campos, 27 botones, 42 insignias, 7 seleccionados, 1210
   paletas), sin rebaseline; cero campo/botón estricto en la vista. Pasan
   contrato, runtime JSDOM, lint, primitivas y diff-check; smoke autenticado
   pendiente.
   `views/siniestros.php` normaliza cuatro controles y adopta CoreSelect para
   sus seis selects, con PineUI buscable para agente y reset oficial de acciones
   masivas. Filtros, pseudoestado, selección, permisos y exportación permanecen.
   Auditoría acumulada 1336 → 1323 (46 campos, 27 botones, 42 insignias, 7
   seleccionados, 1201 paletas), sin rebaseline; vista sin campos/botones
   estrictos. Pasan contrato, runtime, lint, primitivas y diff-check; smoke
   autenticado pendiente.
   `includes/export.php::cs_export_menu()` normaliza cinco controles y cuatro
   botones, con CoreSelect nativo en periodo. Conserva payload, arrays de
   filtros, defaults, `onchange`, formatos y POST/target. Auditoría acumulada
   1323 → 1302 (41 campos, 26 botones, 42 insignias, 7 seleccionados, 1186
   paletas), sin rebaseline; helper a cero campos/botones estrictos. Pasa
   prueba contractual aislada.
   Se detecta, sin corregir aquí, que `cia_export` y `age_export` no consumen
   el periodo ofrecido por el helper (14 vistas). Requiere decisión funcional
   aparte para definir fechas de Compañías/Agentes o retirarles periodo.
   `views/facturacion.php` normaliza cuatro hallazgos y sus filtros/método de
   cobro montan CoreSelect. `views/factura_detalle.php` normaliza cuatro
   campos y seis botones, con CoreSelect para método y plazos. Se preservan
   payloads y validaciones `fac_*`, permisos, filtros y HTMX. Auditoría
   acumulada 1302 → 1265 (33 campos, 23 botones, 42 insignias, 7 seleccionados,
   1160 paletas); ambas vistas en cero campo/botón estricto, baseline intacta.
   Pasan pruebas estáticas y runtime JSDOM, lint y diff-check; smoke autenticado
   pendiente. El ratchet global reporta `crm_gestion_obras` sin baseline
   (1281 desvíos), fuera de este corte.
   `views/clientes.php` normaliza dos selects bulk con CoreSelect nativo,
   check-all/fila con `choice` y exportación de selección con `secondary/sm`.
   Preserva `cli_bulk`, IDs, permisos y swaps. Auditoría acumulada 1265 → 1252
   (29 campos, 23 botones, 42 insignias, 7 seleccionados, 1151 paletas), sin
   rebaseline; la vista queda a cero campo/botón estricto. Pasan contrato,
   runtime JSDOM, lint y diff-check. Los cuatro radios/checkboxes `sr-only` de
   `campana_form.php` quedan como excepciones `peer-checked` según contrato.
   `views/companias.php` normaliza búsqueda/CIF, checkbox activo, alta/guardado
   y vistas tarjetas/tabla con primitivas; CoreSelect usa native para estado y
   PineUI buscable para sus 15 productos. Los chips delegan estado en
   `ui-selectable`/`data-selected`, preservando checkbox `sr-only`, filtros,
   payload `cia_save`, rutas y permisos. Auditoría 1252 → 1235 (26 campos, 22
   botones, 41 insignias, 5 seleccionados, 1141 paletas), sin rebaseline; queda
   un hallazgo residual intencional `sr-only`. La guarda de insignias ahora
   excluye correctamente `ui-selectable` con `data-selected`. Pasan contrato,
   guarda, JSDOM, lint y diff-check.
   `views/portal_gestion.php` migra las dos URL copiables y el campo de enlace
   dinámico del modal a `ui_field_classes()` monoespaciado, preservando readonly,
   copia, filtros HTMX, acciones y permisos; el estado monta CoreSelect nativo
   y cerrar usa botón secundario oficial. Auditoría 1235 → 1222 (23 campos,
   21 botones, 41 insignias, 5 seleccionados, 1132 paletas), sin rebaseline;
   pasa contrato estático, lint y cero hallazgos estrictos de campo/botón.
   `views/renovaciones.php` migra los tres controles a CoreChoice, todos sus seis
   selects a CoreSelect (PineUI buscable en tipos/agentes), y tres acciones a
   botones oficiales. Preserva filtros/HTMX, FormData de `ren_*` y permisos.
   Auditoría 1222 → 1201 (20 campos, 18 botones, 41 insignias, 5 seleccionados,
   1117 paletas), sin rebaseline; vista sin hallazgos estrictos de campo/botón.
   Pasan contrato, runtime JSDOM, CoreForm/CoreChoice, guarda de fragmentos JS,
   auditorías y diff-check. Smoke autenticado pendiente.
   Siguiente: clasificar los dos campos y cinco botones de `views/importacion.php`
   por control, binding, acción, permiso y ciclo de CoreFilePond antes de editar.
   Mantener `modules_lab/` y `docker/` excluidos.

   Continuación de UI externa: `gob_rrhh` migró los 18 campos y 9 botones
   detectados a variantes oficiales, incluidos los botones de su guía
   contextual. Auditoría estricta 423 → 270; campos, botones y seleccionados
   en cero; 4 insignias y 266 paletas pendientes de triage. Baseline intacto;
   nombres, valores, acciones, Alpine, FormData y uploads preservados. Smoke
   visual autenticado pendiente.

   Siguiente bloque UI externa: `energia` quedó seleccionada por liderar el
   inventario global (307 campos + 147 botones al inicio de la pasada). En
   `views/operaciones.php` ya se adoptaron cinco filtros y trece acciones con
   chrome. El modal «Crear cliente» normaliza además sus 18 controles visibles
   en `views/form.php`; auditoría del módulo 844 → 814 (campos 302 → 284),
   baseline intacta. Cuatro botones
   HTMX de títulos multilínea se dejan en triage porque CoreAction no admite
   contenido interno personalizado. La hipótesis Graphify de una fábrica
   `campo()` fue refutada por la búsqueda en todo el módulo: `views/form.php`
   tiene marcado estático condicionado por servicio/titular. Clasificar esos
   controles por tipo, binding, consumidor y geometría antes de migrar; no
   forzar piel sobre contenido que no es caja de formulario ni acción simple.
   Cuatro botones HTMX de títulos multilínea quedan en triage: CoreAction no
   admite markup interno rico. En `crm_gestion_obras/views/proyecto_detalle.php`
   se migraron superficies neutras de Subcontratas, Documentos, Incidencias y
   Costes a Theme V2, y cinco eliminaciones + dos acciones a
   `ui_button_classes()`. Auditoría de la vista: paleta 101 → 33; módulo:
   1367 → 1299 (0 campos/botones/seleccionados; 48 insignias, 1251 paletas),
   sin cambiar baseline. Permanecen tonos de hitos/progreso/vencimientos y
   finanzas, iconos fijos y dos overlays vanilla. Siguiente paso: leer el
   contrato CorePines y mapear aperturas Alpine, campos, cierres, acciones HTMX
   y foco de esos dos overlays antes de migrarlos con prueba focal. Excluir
   `modules_lab/` y `docker/`.

Adopción adicional: los manifiestos ya no declaran tamaños de widget que el
runtime degrada, iconos de vista con formato descartable, rutas de hooks con
prefijo duplicado ni `clickup_show`, que no existe en el runtime externo.

Continuación Correduría — `views/importacion.php` adopta CoreFilePond en la
subida CSV/TXT, `choice` en entidad y primitivas oficiales en las acciones
auditadas. Se mantiene el ciclo `FormData → imp_preview → token → imp_commit`,
permisos y navegación; módulo 1201 → 1180 sin rebaseline. Pruebas estática,
runtime y lint pasan; smoke autenticado pendiente.

Continuación Correduría — `views/ajustes.php` asocia etiquetas/campos, monta
CoreSelect native para booleanos y rol y PineUI para agentes desde 12 opciones;
cuatro acciones adoptan botones oficiales y el toggle de módulos usa
`ui-selectable--toggle`/`aria-pressed`. Rutas, acciones, payloads, permisos,
confirmaciones y HTMX se conservan. Auditoría 1180 → 1160, sin rebaseline.
Pruebas estática/runtime, CoreForm, guardas JS/Alpine y primitivas pasan; smoke
autenticado pendiente.

Continuación Correduría — `views/agentes.php` monta CoreSelect en cinco
selects cortos, normaliza periodo/NIF, usa selectable segment/`aria-current`
para tarjetas/tabla y botones oficiales en alta, fila, impresión y guardado.
`CoreSelect.sync()` tras `$nextTick` mantiene coherentes selects ligados con
`x-model`. Se preservan acciones, permisos, filtros y HTMX. Auditoría 1160 →
1147, sin rebaseline; vista sin hallazgos estrictos. Pruebas estática/runtime,
CoreForm y guardas pasan; smoke autenticado pendiente.

Continuación Correduría — los filtros de creación `fd`/`fh` de
`views/cotizaciones.php` adoptan `text/sm/auto` y CoreDatepicker automático,
conservando ISO, HTMX, filtros/chips y exportación. Auditoría 1147 → 1143 sin
rebaseline; vista sin hallazgos estrictos de campo. Prueba estática, runtime,
CoreForm, guardas UI/JS y diff-check pasan; smoke autenticado pendiente.

Continuación Correduría — `views/campana_detalle.php` adopta el contrato
selectable chip/`aria-current` en `rst`, manteniendo estado, GET, paginación,
permisos y HTMX. `views/documentos.php` normaliza sus tres submits con
`ui_button_classes('primary', 'sm')`; los flujos de carga/versionado/edición,
CoreFilePond y CoreSelect siguen intactos. Auditoría 1141 → 1133, baseline
intacta; estáticos, runtime, lint y diff-check pasan. Siguiente paso exacto:
clasificar los tres enlaces de `views/calendario.php` por elemento, tamaño,
parámetros y navegación antes de normalizarlos. Excluir `modules_lab/` y
`docker/`.

Continuación Correduría — `views/calendario.php` normaliza anterior/Hoy/siguiente
con botones secundarios `sm` (chevrons icon-only); `y/m/partial=cal`, target y
swap HTMX no cambian. Test contractual, PHP lint y diff-check pasan. Auditoría
1133 → 1124, baseline intacta. Siguiente paso exacto: clasificar los tres
botones en el modal compartido de `includes/mod_tareas.php` por callers,
acciones y bindings, sin romper Calendario ni Tareas. Excluir `modules_lab/` y
`docker/`.

Continuación Correduría — `includes/mod_tareas.php` normaliza Eliminar,
Cancelar y Guardar a `danger/sm`, `secondary/sm` y `primary/sm`; mantiene
visibilidad `hidden`, permisos, confirmación, `task_delete`, `task_save` y las
regiones de recarga de Calendario/Tareas. Auditoría 1124 → 1113, baseline
intacta; contrato, lint y diff-check pasan. Siguiente paso: inspeccionar los
callers y la rama `danger` de `csConfirm()` en `includes/ui.php` antes de
normalizar botones dinámicos, preservando callback y cierre por backdrop.
Excluir `modules_lab/` y `docker/`.

Continuación Correduría — `csConfirm()` de `includes/ui.php` serializa las
variantes `secondary/sm`, `primary/sm` y `danger/sm` al fragmento JavaScript
desde las primitivas PHP, preservando `danger`, `okLabel`, callbacks y cierre.
Contrato PHP, JSDOM, lint y diff-check pasan. Auditoría 1113 → 1105, baseline
intacta; botones estrictos en cero. Diez de los doce campos eran excepciones
deliberadas `sr-only`/`peer-checked`, selectable, toggle o elección circular;
no imponerles primitiva de campo. `cotizacion_detalle.php` migró su radio
`convert_option` a `choice` y normalizó sus seis acciones manuales. Contrato
estático/runtime, lint y diff-check pasan; auditoría 1105 → 1101, baseline
intacta. Siguiente paso: inspeccionar el select dinámico en
`poliza_detalle.php:303` (`csPolStatus`), su evento y lifecycle CoreSelect
antes de modificarlo. Excluir `modules_lab/` y `docker/`.

Continuación Correduría — el motivo de cancelación dinámico en `poliza_detalle`
compone `data-core-select` + `select/sm`, y `csConfirm()` monta los selects que
el diálogo inserta. Catálogo, default, change, fallback, payload/permisos
conservados. Pruebas contractuales y JSDOM CoreSelect, lint/guard/diff-check
pasan; 1101 → 1099 sin rebaseline. El auditor no contabiliza la caja emitida
desde JS. Siguiente paso: inspeccionar `includes/mod_cumplimiento.php:92`,
catálogo/caller del badge, antes de usar `ui_badge_classes()`. Excluir
`modules_lab/` y `docker/`.

## Verificación

- `php scripts/validate_module_manifests.php`
- Guardas de sidebar, hooks globales y JavaScript Alpine.
- `php -l` de PHP afectado, `git diff --check` y smoke autenticado de rutas
  staff con F5/atrás/adelante.

`blog` inspeccionado y normalizado: shims UI locales retirados, cinco copias de
`nxConfirm` consolidadas en una confirmación CorePines, mounts semánticos y
visibilidad del rango con `hidden`. Auditoría: 157 -> 95, bajo baseline intacto
106; botones, insignias, seleccionados y paleta en cero. README y changelog
actualizados. Manifest, `mounts/sidebar_link.php` y los cambios previos de
`views/post_form.php` preservados.

`crm_gestion_obras` inspeccionado: el único commit del módulo documenta su
restauración desde `gestion_obras`; la línea base histórica permanece bajo ese
slug (2666) y el ratchet trata el slug actual como nuevo, por lo que no se
copió la deuda. Preservados cinco archivos que ya estaban modificados. Un corte
en cinco vistas limpias migró los estados seleccionados (1882 -> 1873; 6 -> 0)
con `ui_selectable_classes()`, atributos ARIA correctos y un botón de acción
que el auditor confundía con selección. Las 238 detecciones de campo, 30 de
botón, 59 de insignia y 1546 de paleta quedan sin rebaselinar.

Continuación 2026-09-23: los 30 botones detectados en vistas, helper y mount ya
delegan en `ui_button_classes()`; botones 30 -> 0 y auditoría total 1873 ->
1770. Las insignias escritas a mano se redujeron 59 -> 48 (total 1770 -> 1745)
usando `ui_badge_classes()` en chips de tipo/contador, antigüedad de etapa,
desviación, versión documental, fuente de precio y etiqueta de jefe de obra.
Los 48 hallazgos de insignia que quedan son las paletas dinámicas de catálogos,
etapas, fuentes de precio y estados de pedido/plantilla; se conservan como datos
de dominio según `CONTRATO_CORE_STATES.md`, no se reescriben por conteo.

Estado previo de `crm_gestion_obras`: 132 campos, 0 botones, 48 insignias, 0
seleccionados y 1458 paletas (1638 total). El auditor compartido reconoce 105
llamadas a `go_input_cls()` como alias sólo porque el helper tiene la anotación
`@ui-field-adapter` y un retorno comprobable a `ui_field_classes()`; la prueba
sintética confirma que la anotación falsa y el alias sin anotación siguen
contando como manuales. Se migró también el campo fecha del alta de partes;
conserva nombre, valor inicial, columna y validación AJAX. No se trasladó ni
elevó la línea base. El ratchet global continúa rojo
porque el slug actual carece de baseline propio; el smoke autenticado sigue
pendiente de entorno/staging.

Triage inicial de campos: `go_input_cls()` ya delegaba en la primitiva oficial,
pero forzaba la variante `text` incluso cuando el control era un `<textarea>` o
un `<select>`. Se añadió un argumento opcional de variante y se corrigieron los
31 selects y cuatro textareas que usan el wrapper en 11 vistas; controles
lineales conservan su variante por defecto, el escalón sm y el estado de error.
`tools/ui_field_contract_test.php` verifica que las tres variantes delegan a
la primitiva real y conservan `go-invalid`; `tests/ui_field_alias_adapter_test.php`
verifica la resolución cerrada del alias y sus negativos. Permanecen 132 campos
sin demostrar conformidad.

## Auditoría estricta por variante — 2026-09-23

El auditor compartido ahora comprueba la variante emitida contra el elemento y
resuelve etiquetas con el lector de sombra común, incluidos cierres `?>` dentro
de atributos. Los adaptadores PHP solo cuentan si la anotación declara variantes
demostradas por el cuerpo; los wrappers dinámicos declaran además
`variant-arg`/`variant-default`. Las pruebas sintéticas cubren adaptadores
falsos, asignaciones no usadas, reasignación de variables, includes, variantes
incompatibles e islas PHP en una etiqueta. La línea base no se regrabó.

Snapshot medido con `php scripts/audit_module_ui_primitives.php <slug>`:

| Módulo | Desvíos | Estado de esta pasada |
| --- | ---: | --- |
| `ofta_agenda` | 1 | campos 37 → 0; queda color semántico de disponibilidad, no selección |
| `ofta_core` | 0 | 43 variantes corregidas; el slider `range` no es una caja de campo |
| `ofta_exploraciones` | 15 | campos, botones, insignias y paleta en cero; solo estados de filas anuladas |
| `ofta_ingresos` | 0 | 39 variantes corregidas, incluido tipo dinámico radio/checkbox |
| `ofta_refractiva` | 0 | corregidos radios, selects y textareas |
| `ofta_stock` | 0 | 24 variantes corregidas; dos aliases text previos ya conformes |
| `ofta_tratamientos` | 0 | 68 controles estrictos corregidos; 3 menciones PHPDoc excluidas y 1 select generado corregido fuera del auditor |

Son desvíos reales del auditor estricto, no falsos positivos por alias. No
migrar geometría clínica/financiera/stock sin inspeccionar cada control y
conservar sus bindings.

`ofta_exploraciones` completó esta pasada: 70 controles estrictos normalizados
conservando atributos, bindings HTMX, geometría clínica y adaptadores del kit.
Los 15 estados de filas anuladas permanecen como datos de dominio; baseline
intacto. Smoke autenticado pendiente de entorno/staging.

Continuación 2026-09-23 — en `crm_gestion_obras`, `fecha_inicio` y `fecha_fin`
del modal de ausencias ya usan `ui_field_classes('text', 'sm')`; nombres,
valores iniciales, validación, feedback inline y envío permanecen iguales. La
auditoría estricta baja de 131 a 129 campos; baseline intacta.

Continuación 2026-09-23 — `go_export_menu()` normaliza cinco controles y tres
botones; Fichajes, el formulario de Presupuesto y el listado de Presupuestos
adoptan las variantes correctas, incluida `choice`. Los valores de exportación
masiva ahora se marcan como `hidden`, sin cambiar método, destino, filtros o
payload. `crm_gestion_obras`: 129 → 105 campos; total 1633 → 1576; botones 0,
insignias 48, paleta 1423. Baseline histórica intacta.

Continuación 2026-09-23 — `crm_gestion_obras`: seis controles de Finanzas, PRL y
ficha de trabajador migrados a `ui_field_classes()`. Las tres vistas quedan sin
hallazgos de campo; los nombres, valores, formato/anchos compactos, FormData y
acciones se preservan. Auditoría estricta: 17 → 11 campos y 1446 → 1434 total;
botones 0, insignias 48, paletas 1375; baseline histórica intacta. Prueba
focal, guardas, PHP lint y `git diff --check` pasan.

Siguiente paso exacto: clasificar `views/banco_precios.php:113` y
`views/catalogo.php:129`, inspeccionando tipo, ancho, consumidores y bindings.
Preservar rutas y acciones; mantener las paletas dinámicas de dominio y no
regrabar la línea base. Excluir `modules_lab/` y `docker/`.

Continuación 2026-09-23 — en `correduria_seguros`, `cs_type_chip()` y
`cs_cum_type_chip()` adoptan insignias neutrales oficiales para categorías de
seguro y documento; se conservan catálogos e iconos. `cs_tabs()` normaliza sus
contadores con badge Core UI sin cambiar la navegación HTMX. Siniestros,
Campañas y Tareas delegan color de chips/contadores a la skin del core, sin
alterar umbrales, valores ni geometrías existentes. Comunicaciones normaliza
chips de canal; Importación y Ticket Detalle convierten tags neutrales a skin
core. Auditoría estricta 1095 → 1065, baseline intacta. Smoke autenticado
pendiente; consultar la bitácora del módulo para el siguiente candidato.
`modules_lab/` y `docker/` siguen fuera de alcance.

Continuación 2026-09-23 — `cs_color_classes()` de `correduria_seguros` delega
la piel de badges en Core UI cuando el helper está cargado; conserva fallback
de preview y colores auxiliares de icono. Cliente Detalle consume el skin
semántico y deja de inspeccionar clases Tailwind. La auditoría sigue en 1065
porque cuenta la paleta del fallback; sin rebaseline. Próximo triage: 67 colores
de `views/cumplimiento.php`.

Continuación 2026-09-23 — `correduria_seguros/views/cumplimiento.php` sustituye
la paleta fija genérica de superficies, bordes, acentos y texto auxiliar por
tokens Theme V2. Se preservan estados orange/emerald, selección inversa y
backdrops locales. Auditoría acumulada 1065 → 1008, baseline intacta; contrato,
lint y diff-check pasan, smoke visual pendiente. Próximo triage: los 67 colores
de `views/factura_detalle.php`, separando piel común de color de dominio antes
de editar.

Continuación 2026-09-23 — `correduria_seguros/views/factura_detalle.php` adopta
tokens Theme V2 para piel genérica, `data-ds-tone` para avisos y botones core
para PDF/cobro. Contrato, lint, auditoría y diff-check pasan; 1008 → 943,
baseline intacta. Se retienen como excepciones el fondo tenue de la fila pagada
y los backdrops modales. Próximo triage: 65 hallazgos de
`views/comunicaciones.php`, separando canal/dirección y estado de la piel, y
revisando listeners/HTMX antes de editar.

Continuación 2026-09-23 — `correduria_seguros/views/comunicaciones.php` migra
cuatro overlays al contrato Modal CorePines (portal, foco y cierres explícitos),
normaliza acciones de cabecera y convierte colores genéricos en tokens Theme V2
o roles semánticos de dirección/alerta. Se mantienen permisos, filtros,
formularios, payloads, endpoints y swaps. Contrato, PHP lint, auditoría y
diff-check pasan; 943 → 878, baseline intacta. Permanece el switch nativo
`sr-only` como única excepción de campo en esa vista. Siguiente: clasificar las
52 paletas y cuatro campos de `correduria_seguros/views/campana_form.php` antes
de modificar, preservando tonos de dominio y bindings; excluir `modules_lab/`
y `docker/`.

Continuación 2026-09-23 — `correduria_seguros/views/campana_form.php` elimina
colores físicos restantes en superficies, borde de selección `peer-checked`, contador,
alerta de solo lectura y preview dinámico; usa tokens Theme V2 y roles
semánticos `danger`/`warning`/`info`, conservando el escape de variables.
Segmentación, canales, estados, errores, datos `old`, Alpine, acciones, permisos
y `cam_save`/HTMX no cambian. El test contractual, lint, guardas JS y auditoría
pasan; 878 → 826, baseline intacta. El siguiente relevo normaliza
`views/ticket_detalle.php`; no volver al triage ya completado.

Continuación 2026-09-23 — `correduria_seguros/views/ticket_detalle.php` adopta
tokens Theme V2 para superficies y acentos semánticos para SLA, privacidad de
respuestas, resolución y auditoría. Se mantienen `cs_badge()` para prioridad y
estado, permisos, formularios, CoreSelect, payloads y swaps. El test contractual,
runtime JSDOM, PHP lint y auditoría pasan: 826 → 777, sin rebaseline. Siguiente
relevo: normalizar `views/importacion.php`; ver el resultado y candidato actual
en la entrada siguiente.

Continuación 2026-09-23 — `correduria_seguros/views/importacion.php` adopta
tokens Theme V2 y roles semánticos para las cifras del historial, fallo de
análisis y tope de 5.000 filas; categorías de entidad siguen con `cs_badge()`.
Se mantienen CoreFilePond, formatos, acciones, permisos, payloads y HTMX.
Contrato estático, runtime JSDOM, lint, auditoría y diff-check pasan: 777 → 739,
sin rebaseline. El relevo siguiente normaliza `views/cotizacion_detalle.php`;
ver la entrada siguiente.

Continuación 2026-09-23 — `correduria_seguros/views/cotizacion_detalle.php`
elimina colores físicos con tokens/roles Theme V2 y sustituye el modal Alpine
local por Modal CorePines, conservando selección `x-model`, deep link, permisos,
acciones, opción/payload y HTMX. Se corrigió la documentación central del modal
para coincidir con runtime y catálogo: backdrop no descarta; Escape sí, salvo
opt-out. Contrato/runtime cotización, guardas/runtime CorePines, lint, auditoría
y diff-check pasan: 739 → 703, sin rebaseline. Siguiente triage: 32 tonos de
`views/comisiones.php`; separar datos financieros de piel genérica. Excluir
`modules_lab/` y `docker/`.

Continuación 2026-09-23 — `correduria_seguros/views/comisiones.php` migra las
superficies y acentos de navegación a Theme V2, y sustituye botones físicos de
recalcular, pagar y quitar tramo por `ui_button_classes()`. `cs_badge()` conserva
el tono/etiqueta de estados financieros y tipos de estructura; no se cambian
umbrales, importes, tasas, permisos, endpoints, parámetros ni swaps. Contrato,
PHP lint, auditoría y diff-check pasan: 703 → 671, baseline intacta. Sin smoke
autenticado. Siguiente candidato: smoke de Comisiones y luego clasificar la
siguiente vista por hallazgos antes de migrar; mantener Labs y `docker/` fuera.

Continuación 2026-09-23 — `correduria_seguros/views/portal_gestion.php` adopta
CorePines para mostrar los enlaces de activación/reset y CorePines.copyText()
para copiar la URL pública. Elimina interpolación dinámica del nombre/token en
`innerHTML`, usa Theme V2 para avisos/superficies y primitives en acciones.
Filtros, permisos, rutas, payloads y HTMX se preservan. Contrato estático,
runtime JSDOM del módulo/CorePines, PHP lint, auditoría y diff-check pasan:
671 → 639, baseline intacta. Sin smoke autenticado. Siguiente paso: revisar
Portal Gestión y Comisiones en sesión real, y luego triage de Dashboard; Labs y
`docker/` permanecen excluidos.

Continuación 2026-09-23 — `correduria_seguros/views/dashboard.php` reemplaza las
seis tarjetas locales/valores teñidos por CoreKpiCard y tokens Theme V2. Los
estados operativos de comisión/siniestro/renovación declaran `warning`; cartera
general es neutral y vencimiento de tarea sigue `danger`. Conserva cálculo,
formato, seis rutas/filtros HTMX, refresh JSON a 60 s, alcance por agente,
ECharts, permiso y PDF. Contrato estático/runtime, render CoreKpiCard, lint,
auditoría y diff-check pasan: 639 → 608, sin rebaseline. Smoke autenticado
pendiente. Al cierre del Dashboard el inventario correcto era 16 llamadas de
`cs_kpis()` en 15 vistas, incluida una segunda en `cumplimiento.php`. Después,
`clientes.php` migró sus cuatro tarjetas a CoreKpiCard, dejando 15 llamadas en
14 vistas. Correduría sigue sin estar normalizada: faltan subtítulos/contexto y
fallbacks HTMX por migrar. CoreMiniDashboard queda reservado a superficies que
requieren selección/reemplazo o persistencia; los KPI de listados usan
CoreKpiCard directamente. Pólizas (4) y Documentos (5) también adoptaron
CoreKpiCard con filtros/targets preservados, fallback sin `partial=table` y
tonos `warning`/`danger` solo para vencimientos. Tareas (4) y Campañas (5, dos
informativas) también adoptaron CoreKpiCard, con filtros/fallback preservados,
tonos de urgencia explícitos solo en Tareas y sin inventar drill-down para las
tasas. Siniestros (5) también adoptó CoreKpiCard y conserva filtro, scope,
importe monetario y fallback; solo pendientes documentales/peritación y
resueltos declaran `warning`/`success`. El importe reclamado abierto queda
neutral porque no hay umbral de riesgo en el dominio. Cotizaciones (4) también
adoptó CoreKpiCard y conserva la tasa con contexto de aceptadas/cerradas en un
`hint`, sin simular tendencia. Facturación (5) adoptó CoreKpiCard preservando
periodos mensuales, moneda y subcontexto de vencidas/fraccionadas. Comisiones
(5) también migró preservando periodo, importes y conteos de liquidaciones/
pólizas. Cumplimiento migró sus dos grupos por separado (5 métricas documentales
y 4 RGPD), manteniendo regiones, filtros y fallbacks; el recuento y el objetivo
de cobertura son `hint`, no tendencias. Renovaciones (6) adoptó CoreKpiCard:
ratio anual contextual sin flecha y vencimientos <7/8–30 días con sus tonos
semánticos, conservando cinco drill-downs y fallback. Tickets (5) también
adoptó CoreKpiCard: la media compara su SLA configurable contra registros con
primera respuesta, declara el objetivo en `hint` y no colorea la tarjeta sin
muestra. Se preservan cuatro destinos y fallback. Quedan 3 llamadas `cs_kpis()`
en 3 vistas. Portal Gestión (4) adoptó CoreKpiCard; la adopción conserva
activos/elegibles con email como contexto, sin umbral inventado, y mantiene
solo los dos drill-downs existentes. Quedan dos llamadas en dos vistas.
Comunicaciones (4) adoptó CoreKpiCard: canal principal conserva etiqueta y
proporción; su enlace solo existe si hay canal, y “Sin datos” permanece
informativo. Informes migró sus cinco KPI dinámicos en Cancelación, Pipeline y
Cumplimiento a partir de IDs/tonos declarados por `cs_report_build()`; forecast
y tasa histórica no heredan colores decorativos. `cs_kpis()` queda con cero
llamadas en `views/`. El barrido de KPI está cerrado; siguiente paso exacto:
ejecutar auditoría de primitivas sin rebaseline y priorizar la mayor desviación
activa del plan.

Continuación 2026-09-23 — siguiente superficie: `crm_gestion_obras`.
`views/presupuesto_detalle.php` migra acciones de cabecera a
`ui_button_classes()`/`go_btn()` y su piel estructural a Theme V2; PEC y
desviación usan roles semánticos, con catálogos aún en `go_badge()`. Se
preservan permisos, rutas, `hx-*`, callbacks y cuatro overlays Alpine (deuda
documentada, no migrada en este lote). Contrato focal, PHP lint y diff-check
pasan; auditoría 1281 → 1229 sin rebaseline. El render preview está bloqueado
antes de la vista por la BD SQLite (`no such table: groups`), y el smoke
autenticado sigue pendiente. Siguiente paso exacto: reparar/verificar el
harness de preview sin tocar datos de aplicación y validar visualmente esta
vista; después, migrar los overlays mediante CorePines en un lote independiente.
Excluir `modules_lab/` y `docker/`.

Continuación 2026-09-23 — `crm_gestion_obras/views/presupuesto_detalle.php`
migra los cuatro overlays locales (capítulo, partida, comparar proveedor y
simulador) a CorePines. Cada nodo portaleado declara `x-data="{}"` para mantener
el stack Alpine heredado; el estado de apertura pasa al primitive. Se conservan
formularios, nombres, acciones, `hx-*`, simulación, foco y callbacks. Auditoría
1201 (antes 1229), sin baseline nueva; la vista queda con 0 hallazgos de
paleta. Contrato estático, render in-memory con fixture propio, runtime CorePines,
PHP lint y diff-check pasan. El smoke autenticado no se ejecutó. Siguiente paso
exacto: revisar la vista en CRM real y luego reauditar módulos/superficies para
priorizar la mayor desviación activa, sin rebaseline. Excluir `modules_lab/` y
`docker/`.

Continuación 2026-09-23 — `crm_gestion_obras/views/pedido_detalle.php` migra el
editor vanilla de líneas a CorePines y normaliza stepper/badges, botones,
superficies, avisos y acciones con primitivas y Theme V2. Se conservan las
transiciones y sus mensajes, permisos, nombres, endpoints, confirmaciones,
payloads y destinos HTMX/PDF. Contrato estático, render SQLite in-memory,
PHP lint y diff-check pasan; vista 35 → 0 detecciones, módulo 1201 → 1166,
sin rebaseline. No hubo smoke autenticado. Reauditoría global sin tocar base:
`captacion_vehiculos` queda primero con 1177, seguido de `crm_gestion_obras`
con 1166. Siguiente paso exacto: leer `captacion_vehiculos` README/CHANGELOG y
contrato UIX, triage de sus ficheros de más riesgo y migrar un lote focal.
Excluir `modules_lab/` y `docker/`.

Continuación `captacion_vehiculos`: `views/importar.php` adopta Theme V2,
`ui_button_classes()`, `ui_field_classes()` y badges semánticos para el
stepper, plantilla/fichero, historial, previsualización y resultado. Se
conserva íntegro `import_preview` → `import_commit`, `rows`, `descartadas`,
`sync_retiradas`, permisos y los swaps HTMX. Contratos estático y de render
in-memory pasan; auditoría focal 137 → 0 y módulo 1177 → 1040, sin
rebaseline. Falta smoke autenticado; Captación ya no lidera el ranking y
`crm_gestion_obras` queda como siguiente candidato conocido (1166 desvíos).

Continuación `crm_gestion_obras`: `views/ia_paneles.php` normaliza el comparador
y sus cuatro pestañas; los estados de riesgo/tendencia y las barras usan roles
Theme V2, con colores de serie ECharts conservados como configuración de gráfico.
Sin cambio de filtros, SQL, acciones, permisos ni swaps. Contratos estático y de
render in-memory cubren tabs/partial; auditoría 1166 → 1104, y la vista 62 → 0,
sin baseline. Reauditoría global: `google_bussines` lidera con 1128, seguido de
`crm_gestion_obras` 1104 y `recursos_humanos` 1101. Siguiente paso: leer
contratos/docs de `google_bussines`, identificar por el auditor una vista limpia
de máxima densidad y trabajar allí sin rebaseline. Excluir `modules_lab/` y
`docker/`.

Continuación `google_bussines`: `views/posts.php` adopta variantes correctas de
campo, `ui_button_classes()` para acciones, y `ui_selectable_classes()` con
`aria-pressed` para opciones Alpine. Superficies y estados pasan a tokens
Theme V2 / roles `data-ds-tone` y `data-ds-accent`; el backdrop usa el token
CorePines compartido. No cambian permisos, rutas, nombres/payloads, publicación
simulada ni navegación HTMX. Test focal estático, PHP lint, auditoría estricta y
diff-check pasan: la vista 155 → 0 y el módulo 1128 → 973, sin rebaseline.
Smoke autenticado/visual pendiente. Reauditoría global: `crm_gestion_obras`
lidera con 1104 (44 insignias, 1060 paletas), seguido de `recursos_humanos`
1101, `captacion_vehiculos` 1040 y `google_bussines` 973. Siguiente corte:
revisar callers, UIX y superficie de `crm_gestion_obras/views/presupuesto_form.php`
(58 hallazgos) antes de editar. El validador de manifiestos continúa bloqueado
por ese paquete (nuevo sin línea base, 1104 desvíos); no se regraba ninguna
base para sortearlo. Excluir `modules_lab/` y `docker/`.

Continuación 2026-09-23 — `crm_gestion_obras/views/presupuesto_form.php`
normaliza las 58 detecciones estrictas a primitives de botón, tokens Theme V2
y tonos semánticos, incluidos badges dinámicos de fuente. Se mantienen los
cinco pasos Alpine, campos, permisos, llamadas de plantilla/memoria, acción
`pre_save` y destino HTMX. Contratos estático y de render SQLite in-memory,
PHP lint, auditoría y diff-check pasan; la vista queda en 0 y el módulo baja
1104 → 1046, sin rebaseline. El preview genérico falla en bootstrap con
`no such table: groups`; smoke autenticado pendiente.

Reauditoría sin línea nueva: `recursos_humanos` 1101, `crm_gestion_obras`
1046, `captacion_vehiculos` 1040 y `google_bussines` 973. Siguiente superficie
candidata: `recursos_humanos/views/empleado_detalle.php` (293 detecciones); leer
su contrato, callers y documentación y clasificar los hallazgos antes de
editar. Se excluyen `modules_lab/` y `docker/`.

Continuación 2026-09-23 — `recursos_humanos/views/empleado_detalle.php` migra
botones, campos, badges, pestañas, feedback e indicadores a primitivas del core
y Theme V2. CoreSelect monta los enums y CoreFilePond las cargas multipart; el
justificante ofrece solo PDF/JPG/PNG, de acuerdo con la validación real de
`actions/ausencia_save.php`. Las siete pestañas se renderizan en SQLite y la
prueba focal verifica rutas y nombres de campos; PHP lint y prueba focal pasan.
La vista queda con 0 detecciones (293 → 0), aunque la auditoría estricta del
módulo sigue fallando por 808 desvíos de sus otras superficies; la línea base
no cambia.
README, CHANGELOG y BITACORA locales ya identifican el módulo y declaran la
adopción parcial. `validate_module_manifests.php` se ejecutó pero sigue en
FAILED por `crm_gestion_obras` nuevo sin línea base (1046); sus 56 advertencias
incluyen reducciones históricas y no se corrigieron/regrabaron en este corte.
Siguiente paso exacto: priorizar de nuevo por auditoría global. El ranking queda
`crm_gestion_obras` 1046, `captacion_vehiculos` 1040, `google_bussines` 973,
`proyectos` 880, `energia` 814 y `recursos_humanos` 808. Inspeccionar
`crm_gestion_obras/views/pipeline.php` (57 detecciones) y sus contratos de
acciones antes de elegir el corte, sin regrabar bases. Excluir `modules_lab/`
y `docker/`.

Continuación 2026-09-23 — `crm_gestion_obras/views/pipeline.php` adopta
primitivas de botones y Theme V2 en kanban, tabla, filtros, feedback y
diálogos. Se preservan la paleta configurable de etapas (dato de dominio),
drag-and-drop, acciones, campos, permisos, payloads y navegación HTMX. La vista
baja de 57 a 15 detecciones; quedan solo las quince clases cromáticas de la
configuración de etapas. El módulo baja 1046 → 1004, sin rebaseline. Pasa el
render SQLite in-memory `pipeline_render_contract_test.php` y PHP lint; falta
smoke autenticado/visual. Reauditoría global: `captacion_vehiculos` 1040,
`crm_gestion_obras` 1004, `google_bussines` 973, `proyectos` 880, `energia` 814,
`recursos_humanos` 808. Siguiente paso exacto: leer contrato, callers y
documentación de `captacion_vehiculos/views/config.php` (347 hallazgos),
clasificar sus controles dinámicos y bindings antes de editar. Excluir
`modules_lab/` y `docker/`.

Continuación 2026-09-23 — `captacion_vehiculos/views/config.php` adopta
`ui_field_classes()`, `ui_button_classes()`, badges semánticos y primitivas de
selección; `data-core-select` cubre los selects estáticos y `CoreSelect.mount`
monta el selector de destino dinámico. Se conservan seis pestañas, preview
HTMX, nombres/campos, permisos, acciones, exportar/importar perfiles, arrastre
y la paleta de color de dominio. Contrato in-memory cubre las seis pestañas y
preview; pruebas del importador, PHP lint y diff-check pasan. Auditoría focal
347 → 140 (0 campos, 0 botones, 0 seleccionados; queda 1 insignia dinámica de
color y 139 matices/superficies); módulo 1040 → 833, sin rebaseline. El
lifecycle JS preexistente y smoke autenticado/visual siguen pendientes.
Reauditoría global: `crm_gestion_obras` 1004, `google_bussines` 973,
`proyectos` 880, `captacion_vehiculos` 833, `energia` 814 y `recursos_humanos`
808. Siguiente paso exacto: leer contratos y callers de `energia` y clasificar
`views/liquidacion_detalle.php` (55 hallazgos fuera de paleta) antes de editar;
excluir `modules_lab/` y `docker/`.

Continuación 2026-09-24 — `energia/views/liquidacion_detalle.php` migra doce
campos, 53 botones, siete pieles de badge y la página seleccionada a primitives
oficiales. El toolbar renderizado desde cadenas PHP compone también campos y
botones core. Se preservan ruta/permisos del manifiesto, filtros, payloads,
acciones y semántica HTMX. Contrato focal, PHP lint y diff-check pasan; vista
55 → 0 hallazgos estrictos fuera de paleta y módulo 814 → 757, baseline
intacta. Permanecen colores en comparativas, alertas y feedback para triage;
smoke autenticado/visual pendiente. Reauditoría global: CRM Gestión Obras 1004
(966 paletas, sin campos/botones/seleccionados), Google Business 973 (101
campos, 42 botones, 38 badges), Proyectos 880, Captación 833, RR. HH. 808 y
Energía 757. Siguiente paso exacto: leer contrato, README y callers de
`google_bussines/views/listing.php` (27 campos, 116 paletas) y clasificar sus
bindings antes de editar. Excluir `modules_lab/` y `docker/`.

Continuación 2026-09-24 — `google_bussines/views/listing.php` normaliza controles
de formulario por variante, botones, selects CoreSelect, selección de atributos
Alpine mediante estado declarativo, tabs con `ui-selectable`/`aria-current` y
progreso CoreStates. Los helpers compartidos conservan navegación HTMX y
contratos de llamadas existentes. La prueba focal y PHP lint pasan; auditoría
del módulo 973 → 899, la vista queda con 0 campos/botones y 80 hallazgos de
paleta aún por clasificar. Sin rebaseline. Smoke autenticado/visual pendiente.
Siguiente paso exacto: leer contratos, acciones y consumidores de
`google_bussines/views/seo.php` (134 hallazgos del censo actual) y clasificar
sus controles antes de cambiarlo. Excluir `modules_lab/` y `docker/`.

Continuación 2026-09-24 — `sistema_seguimientos/views/config.php` adopta
primitivas core para campos, botones, badges, selectores y tonos semánticos.
Contrato conserva los 17 tabs, nombres/multiplicidad de campos, acciones por
vista y navegación HTMX; test in-memory, PHP lint, guard JS/Alpine y diff-check
pasan. Auditoría focal: 0 hallazgos en la configuración; el módulo registra
428, sin rebaseline. Siguiente paso exacto: leer contrato UIX, consumidores y
callers de `views/_prospect_detail.php` (78 hallazgos), clasificar estado
Alpine/HTMX y controles antes de editar. Excluir `modules_lab/` y `docker/`.

Continuación — `sistema_seguimientos/views/_prospect_detail.php` consume
primitivas core de campos, botones, badges y estados Theme V2; se corrigen tres
inputs que recibían clases de label. Se conservan nombres/cantidad de campos,
17 acciones declaradas, Alpine y HTMX. Prueba de render en memoria cubre
detalle, contacto edición, timeline/fecha, ticket, presupuesto y error; guard JS
y PHP lint pasan. Auditoría focal 78 → 0; módulo 428 → 350, sin rebaseline.
Siguiente paso exacto: inspeccionar `views/_helpers.php` (52 hallazgos), separar
piel de datos de dominio y clasificar callers antes de modificar. Excluir
`modules_lab/` y `docker/`.
## Continuación 2026-09-24 — Proveedores / perfil

`modules/proveedores/views/perfil.php` normaliza campos, botones, selects,
elecciones y carga de documentos mediante CoreForm/CoreChoice/CoreSelect,
CoreButton y CoreFilePond. El archivo mantiene campo `archivo`, acción,
validaciones del servidor, límite de 20 MB y envío HTMX multipart. Test de
render real cubre las nueve pestañas, valores dinámicos, accesibilidad y
contratos de navegación/acción; PHP lint y guarda JS/Alpine pasan. La auditoría
estricta deja cero campos y botones manuales en el perfil, sin rebaseline.
Estados/insignias/tonos de negocio y overlays locales permanecen pendientes; no
se declara conformidad completa ni smoke visual autenticado.

Los overlays de email, edición de contacto y carga documental adoptan Modal
CorePines. Sus pruebas JSDOM montan HTML real y el runtime central, y cubren
portal, foco/retorno, cierres explícitos, Escape y beforeSwap. La plantilla de
contacto se clona desde `<template>` inerte y vuelve a procesarse con HTMX; el
upload conserva la misma instancia del input CoreFilePond y multipart. Se
preservan acciones/permisos (`send_email`, `update_contacto`, `upload_documento`),
payloads, `hx-disabled-elt`, callback after-request y target `#main-content`.
Render SQLite, runtimes CorePines y lint pasan. No es conformidad completa:
pestaña seleccionada, insignias/tonos y smoke visual autenticado siguen
pendientes.

Historial y actualización de precio del perfil completan ahora la migración
CorePines. La prueba JSDOM con HTML SQLite real confirma que datos hostiles no
rompen argumentos JavaScript ni crean nodos desde el historial; JSON embebido
usa flags `JSON_HEX_*` y el renderer compone nodos con `textContent`. Se
preservan `update_precio_perfil`, permisos, campos POST, target y refresco
posterior. Los dos call sites de `views/productos.php` también serializan sus
argumentos correctamente. No se tocó acción, esquema ni core.

`modules/proveedores/views/productos.php` completa la misma superficie: `HIST`
usa `JSON_HEX_*`, `renderHistorial()` compone nodos/textContent y ambos overlays
usan CorePines. El runtime con título, usuario y moneda hostiles verifica que no
hay ejecución, el cierre/foco, `htmx:beforeSwap` y la reapertura post-HTMX con
`sessionStorage`; un render SQLite cubre action, target y payload de
`update_precio`. Sin cambios a actions, permisos, esquema o API core.

NORMALIZACION-MODULOS (2026-09-24): `real_estate/views/form.php` queda
normalizada con CoreHero, CorePines (pestañas y paneles dentro del mismo root),
CoreForm en los controles visibles, CoreButton, CoreSelectable y CoreBadge.
Montajes de CoreSelect/FilePond/Datepicker/Mask quedan acotados a la raíz HTMX;
el geocoder preserva endpoint y mapping, pero compone texto remoto con
`textContent` y notifica coordenadas sólo dentro del fragmento. Se conserva
`save_property`, permiso, nombres POST, `#main-content` e `innerHTML` de HTMX.
Test SQLite contractual, runtime JSDOM hostil (XSS, mapa, pestañas), lint PHP,
guarda JS/Alpine y auditor focal pasan; la vista baja 191 → 0 hallazgos, sin
rebaseline. El módulo queda en 117 hallazgos restantes y el censo global en
13.993, según la auditoría vigente. Sin cambios en acciones, permisos, esquema,
rutas ni núcleo.

NORMALIZACION-MODULOS (2026-09-24): `crm_gestion_obras/views/trabajador_detalle.php`
adopta CoreKpiCard neutral para sus cuatro métricas, CoreButton para borrados,
badges de dominio existentes y tokens semánticos Theme V2. El render contractual
SQLite cubre las cuatro pestañas, datos, manifest, permisos/métodos y feedback.
Se preservan consultas, formularios, rutas y semántica HTMX; auditoría focal
52 → 0, módulo 1004 → 952 sin rebaseline. Smoke autenticado/visual pendiente.

NORMALIZACION-MODULOS (2026-09-24): `crm_gestion_obras/views/tesoreria.php`
adopta CoreKpiCard neutral/semántico, CoreButton, mensajes de validación Theme V2
y CorePines Modal en movimiento y aval. El neto a 30 días mantiene su umbral
explícito success/danger; el resto de importes queda neutro con signo. Los dos
formularios tienen foco/teclado/cierre CorePines; CRMECharts sigue diferenciando
las series real/prevista. Render SQLite cubre filtros parciales, datos, netos
positivo/negativo, campos, manifest y permisos; runtime modal, guard JS/Alpine,
PHP lint y regresiones pasan. Se preservan acciones, payloads, permisos y HTMX;
auditoría de vista 51 → 0 y módulo 952 → 901 sin rebaseline. Smoke autenticado/
visual pendiente.

NORMALIZACION-MODULOS (2026-09-24): `crm_gestion_obras/views/cliente_detalle.php`
adopta CoreKpiCard enlazables preservando fallback `href`, `hx-get`, target y
push URL; la cuenta de incidencias usa warning sólo cuando el umbral de abiertas
es positivo. Inactividad >180 días usa Theme V2; los tipos del timeline mapean
su color a tono semántico; el código de portal usa `CorePines.copyText()` y el
progreso de obra expone el rol `progressbar` con valor ARIA. Render SQLite de las
cinco pestañas y estado activo/inactivo, CoreKpiCard/Copy runtime, guard JS/Alpine,
PHP lint y regresiones pasan. Sin cambios en acciones, payloads o manifest;
vista 50 → 0, módulo 901 → 851 sin rebaseline. Smoke autenticado/visual pendiente.

Siguiente paso exacto: inspeccionar callers, contratos UIX y pruebas de
`modules/crm_gestion_obras/views/tarifas.php` (50 detecciones, mayor vista
restante), proteger valores y tonos que sean datos de dominio y eliminar sólo
piel física confirmada. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — tarifas/materiales UIX

`crm_gestion_obras/views/tarifas.php` adopta CoreKpiCard, tokens Theme V2,
CoreButton/CoreBadge y CorePines Modal contractual (`viewport` + `dialog`) en
ambas pestañas. La variación ascendente mantiene warning hasta 5% y danger por
encima de 5%; bajadas success, preferido warning y cifras KPI neutras salvo el
contador de alertas positivo. No se alteran el motor de presupuesto, filtros,
formularios/campos, payloads, acciones, permisos ni HTMX.

El render aislado SQLite verifica las dos pestañas, cuatro casos de variación,
KPI, campos, modales, parcial/filtros y permisos/métodos. `ui_field_contract_test`,
runtime CorePines Modal, guard JS/Alpine, lint y `git diff --check` pasan. Vista
50 → 0; auditoría `crm_gestion_obras` 851 → 801 sin rebaseline. Smoke visual
autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contrato UIX y pruebas de
`modules/crm_gestion_obras/views/plantillas.php` (39 hallazgos actuales), luego
clasificar primero cada marca/paleta como piel o dato de dominio. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — plantillas UIX/Alpine/CorePines

`crm_gestion_obras/views/plantillas.php` expresa la fila de maestro-detalle
seleccionada con `ui_selectable_classes('row')` +
`ui_selected_attribute($activa, 'current')`; los contadores usan CoreBadge. Los dos formularios se montan como
roots CorePines Modal completos. Cada root sostiene su propio `x-data`, modelo y
evento `window`, evitando depender del ancestro una vez portalizado; se quitaron
los booleanos de visibilidad y sólo CorePines abre/cierra con foco/Escape. No se
cambian maestro/detalle, acciones, URLs, campos, métodos POST ni respuestas HTMX.

Render SQLite y DOM cubren selección inicial/explícita, estado sin partidas,
datos de capítulos/materiales/márgenes, ambos formularios/modales, parcial y
contratos de manifest. Guard JS/Alpine, runtime modal, lint y diff-check pasan.
Vista 39 → 0; `crm_gestion_obras` 801 → 762, sin rebaseline. Smoke visual
autenticado pendiente.

Siguiente paso exacto: inspeccionar callers, contratos UIX y pruebas de
`modules/crm_gestion_obras/views/certificaciones.php` (35 hallazgos, empatada
con PRL), distinguir estado de negocio de piel. Excluir `modules_lab/` y
`docker/`.

## Actualización 2026-09-24 — RR. HH. evaluaciones

`modules/recursos_humanos/views/evaluaciones.php` ya usa CoreField, CoreSelect y
CoreButton; los selects insertados por `x-if`/`x-for` de Alpine montan CoreSelect
al inicializarse. Las escalas y estados de objetivos se conservan como
semántica del dominio y delegan presentación cromática a Theme V2. La prueba
contractual SQLite preserva rutas, permisos, campos y swaps HTMX. Vista: 0
hallazgos estrictos en campos/botones/insignias; módulo: 712 hallazgos globales,
sin rebaseline. Smoke autenticado/visual pendiente.

Siguiente corte global: inspeccionar ranking y diffs concurrentes de
`modules/google_bussines` (777 hallazgos; mayor censo actual) y escoger una
vista cuya superficie modificada se pueda preservar con seguridad. No pisar
cambios ajenos. Excluir `modules_lab/` y `docker/`.

## Actualización 2026-09-24 — Google Business configuración

`views/config.php` declara CoreField por tipo, CoreSelect nativo para frecuencia
y modelos, CoreButton y etiquetas accesibles. Se preservan options Alpine
dinámicos con motor nativo; `config_save`, `ia_config_save` e `ia_test` mantienen
permiso/método del manifest, nombres y payloads actuales. Prueba contractual,
PHP lint y auditoría pasan; el módulo baja 777 → 761 sin rebaseline. Smoke
visual autenticado pendiente.

Siguiente corte: revisar callers, contratos y ciclo de vida de
`modules/google_bussines/views/radar.php` (104 hallazgos; limpio en el worktree).
Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Google Business Radar

`modules/google_bussines/views/radar.php` adopta CorePines Modal para
configuración y resultados, CoreForm/CoreChoice/CoreSelect nativo en los
controles, labels asociados, CoreButton y CoreBadge semántico. El resumen del
análisis remoto se coloca con `textContent`. Se conservan los nueve actions,
permisos del manifest, nombres y payloads, recarga HTMX, gráfica y envío
delegado `FormData`; no se modifica ninguna action ni el manifest.

La prueba `tests/google_bussines_radar_ui_contract_test.php`, PHP lint, runtime
CorePines Modal y guarda de fragmentos JavaScript/Alpine pasan; `git diff
--check` pasa. La vista queda sin hallazgos estrictos de campo/botón/badge y
mantiene 54 clases cromáticas por clasificar. Auditor actual del módulo: 711,
sin rebaseline. El chequeo global de trinquete reporta un paquete
`crm_gestion_obras` sin fila de baseline (338 hallazgos); no se tocó esa
baseline ni el paquete.

Siguiente paso exacto: inspeccionar callers, acciones/permisos, contrato UIX y
pruebas de `modules/google_bussines/views/reviews.php` (16 hallazgos estrictos;
archivo limpio). Preservar los cambios concurrentes de otras vistas; excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — `google_bussines/views/reviews.php`

Reseñas/Preguntas normaliza CoreForm, CoreSelect nativo, CoreSelectable,
CoreButton/CoreBadge y el alta FAQ con CorePines Modal. Se preservan
actions/permisos/métodos, payloads, filtros, paginación y HTMX; prueba
contractual, PHP lint, runtimes CorePines/CoreSelect, guarda JS/Alpine y
diff-check pasan. Auditor actual Google Business: 642; `reviews.php` queda en
cero hallazgos estrictos y 31 cromáticos. Sin rebaseline; smoke visual
autenticado pendiente.

Siguiente corte: inspeccionar callers, actions/permisos y contrato de
`modules/google_bussines/views/fotos.php` (11 hallazgos estrictos; archivo
limpio). Excluir `modules_lab/` y `docker/` y preservar rutas modificadas por
trabajo concurrente.

## Continuación 2026-09-24 — Google Business Fotos

`modules/google_bussines/views/fotos.php` migra carga múltiple y ciclo de vida
visual a CoreFilePond, CoreForm/CoreSelect/CoreSelectable, CoreButton/CoreBadge
y CorePines Dropdown/Modal. CoreDatepicker se monta antes de que CorePines
portalice el diálogo. Se mantienen los contratos action/permisos, campos y
payloads de subida/programación, galería, sugerencias y refresco HTMX; se
escapan nombres usados en confirmaciones HTML.

La prueba focal valida 22 contratos, cinco regresiones y seis declaraciones
action/permisos. PHP lint, runtime Alpine/FilePond/CorePines, contratos y
runtimes compartidos, guarda JS/Alpine y `git diff --check` pasan. Auditor de la
vista: cero hallazgos estrictos y 17 cromáticos; el censo entero del módulo
incluye cambios concurrentes, por lo que no se altera la baseline. Smoke
visual autenticado pendiente.

Siguiente paso exacto: normalizar únicamente los controles manuales de
`modules/docuinmo/views/expediente.php`, ahora limpio en Git. El auditor marca
37 campos y 18 botones sin primitivas en esa vista. Mantener los formularios
parciales, nombres POST, campos ocultos previos a checkboxes, rutas `tab=...`,
acciones y sus permisos; no tocar acciones, manifiesto ni otras vistas.
Preservar cambios concurrentes y excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — DocuInmo expediente

`views/expediente.php` adopta CoreForm/CoreChoice/CoreSelect, CoreButton,
CoreBadge/Theme V2, CoreSelectable para pestañas y CorePines Modal. Se corrige
el listener de backdrop que no sobrevivía a swaps HTMX, sustituyéndolo por el
montaje idempotente/foco/cierre CorePines. No cambian acciones, permisos,
nombres POST, formularios parciales, booleanos `hidden=0`, `tab=...` ni fechas.

La prueba `tests/docuinmo_expediente_ui_contract_test.php` verifica 19
contratos/regresiones. PHP lint, runtime CorePines/CoreSelect, guarda
JS/Alpine y `git diff --check` pasan. La vista queda sin desvíos estrictos;
resta deuda de paleta. Censo DocuInmo 295 → 211, sin rebaseline ni smoke
visual autenticado.

Siguiente paso exacto: inspeccionar y normalizar `modules/docuinmo/views/ajustes.php`,
limpio en Git, con 28 campos, 27 botones, 5 insignias y 21 cromáticos según el
auditor actual. Leer callers/permisos/contratos y respetar el límite de archivo.

## Continuación 2026-09-24 — DocuInmo ajustes

`modules/docuinmo/views/ajustes.php` adopta CoreForm/CoreChoice/CoreSelect,
botones e insignias core y colores semánticos. En modo de solo lectura se
ocultan las mutaciones. Se corrigen dos URLs de action que no tenían una ruta
de manifiesto para `docuinmo_ajustes`: aliases POST conservan los handlers y el
permiso original `docuinmo_admin.gestionar`.

Prueba SQLite focal, lint PHP, contratos CoreForm/CoreField, guard de scripts
de módulos, CoreSelect nativo y `git diff --check` pasan. Cero hallazgos
estrictos en `ajustes.php`; auditor total DocuInmo 211 → 130, sin rebaseline.
Smoke autenticado/visual pendiente.

Siguiente paso exacto: inspeccionar callers, permisos, contrato UIX y pruebas de
`modules/docuinmo/views/panel.php`; clasificar sus hallazgos antes de normalizar
la superficie y preservar payloads, filtros, navegación y swaps HTMX. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — DocuInmo panel

El panel adopta CoreForm/CoreSelect nativo, CoreButton, CoreSelectable,
CoreBadge/Theme V2 y CoreStates. El render respeta permisos granulares de crear,
configurar y avanzar fase; el usuario de solo lectura no recibe controles de
drag-and-drop. Se preserva la lista híbrida y la navegación HTMX existente.
El Kanban se mantiene como excepción de drag-and-drop del dominio.

Se corrige el despacho de fase para usar `view=docuinmo_expediente` con
`action=advance_phase`, par declarado en el manifest. Los filtros de antigüedad
usan expresiones por motor y castean el umbral para no comparar REAL con TEXT
en SQLite. Las excepciones se registran en servidor y devuelven CoreStates
genérico sin trazas al navegador.

`tests/docuinmo_panel_ui_contract_test.php` pasa 32 contratos en SQLite
in-memory. También pasan lint, pruebas focales previas DocuInmo, contratos
CoreForm/CoreField, runtime CoreSelect, guarda JS/Alpine, diff-check. Auditor
UIX del paquete: 88 hallazgos (antes 130); vista sin desvíos estrictos de
campo/botón/insignia/selección y dos alertas de interpolación de clase
condicional en cards del Kanban. No se modifica baseline; smoke autenticado y
visual pendiente.

Siguiente paso exacto: inspeccionar callers, permisos y markup de
`modules/docuinmo/views/admin.php` (un campo y tres botones estrictos según el
auditor) y corregir solo incumplimientos confirmados. No alterar consultas ni
nombres de campo. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — DocuInmo admin

`views/admin.php` adopta CoreChoice para `obligatorio`, CoreSelect nativo para
operación/fase, CoreButton y CoreBadge con acento semántico; el feedback suma
roles accesibles. El usuario de consulta conserva lectura de plantillas, pero
no ve alta ni borrado, coherente con `docuinmo_admin.gestionar` en ambas
actions. No se cambian rutas, manifest, handlers, permisos o nombres/payloads.

La prueba `tests/docuinmo_admin_ui_contract_test.php` verifica 15 contratos
SQLite: permisos de lectura/gestión, acciones, hidden `0`, controles nativos,
botones y guard/montaje del script. PHP lint, prueba focal, auditor y
`git diff --check` pasan. La vista queda en cero hallazgos estrictos; el censo
total actual del módulo es 74, sin rebaseline. Smoke visual autenticado
pendiente.

Siguiente paso exacto: inspeccionar callers, action/permisos y markup de
`modules/docuinmo/views/nuevo.php` (tres botones estrictos restantes según el
auditor) y corregir solo desviaciones confirmadas. Preservar `create_expediente`,
su permiso, fields, payload y semántica HTMX; excluir `modules_lab/` y
`docker/`.

## Continuación 2026-09-24 — DocuInmo nuevo

`views/nuevo.php` usa CoreButton, CoreSelect en los seis selectores y Theme V2
para feedback/permiso. Los catálogos grandes de clientes y responsables quedan
en selección PineUI adaptativa; tamaños de operación fuerza nativo. La fase
dependiente cambia con `CoreSelect.setOptions()`, el `<select>` continúa como
fuente de valor/FormData y el listener conserva su guard HTMX. Los nombres de
campos y el destino POST `docuinmo_panel/create_expediente` no cambian.

La vista solicita `docuinmo_panel.gestionar` antes de consultar personas o
publicar el formulario; los permisos del manifest/action siguen intactos. El
JSON de fases ahora usa `JSON_HEX_*`. Prueba SQLite: 18 contratos; prueba
runtime JSDOM: 6 casos de dependencia y FormData. También pasan CoreSelect
live-element, guard JS/Alpine, PHP lint y diff-check. Auditor focal sin
hallazgos estrictos; módulo 67 hallazgos totales, sin rebaseline. No hubo smoke
visual autenticado.

Siguiente paso exacto: reauditar el ranking global de UIX y cruzarlo con los
paths limpios para elegir el siguiente corte estricto de menor riesgo. Excluir
`modules_lab/` y `docker/`.

## Continuación 2026-09-24 — Flota configuración

`modules/flota/views/config.php` adopta las primitivas core para campos,
botones, insignias de sistema, CoreChoice y CoreSelect. El permiso `ver`
conserva los valores pero no publica controles de mutación; `gestionar` mantiene
las mismas cinco acciones POST. No se tocaron manifest, acciones, esquema,
payloads ni fallbacks. La prueba nueva de render SQLite cubre ambas capacidades,
campos, primitivas y contratos. Pasan prueba focal, PHP lint y `git diff --check`.
La auditoría baja de 102 hallazgos totales a 40 (35
paletas, 3 chips con color configurable y 2 campos no reconocidos por el
escáner, pero verificados en HTML renderizado). Sin rebaseline ni smoke
autenticado/visual. `graphify update .` deja 159979 nodos, 181504 aristas y
14377 comunidades; no se genera `graph.html` sobre el límite de 5000 nodos.
El validador global de manifests sigue fallando por deuda ajena en
`crm_gestion_obras`, `docuinmo` y `escuela_natacion_copia`.

Siguiente paso exacto: inspeccionar callers, contrato ERP, manifest, actions y
guards de `modules/erp_logistica_almacenes/views/stock.php` (28 hallazgos
estrictos en un módulo limpio); conservar su permiso granular, consultas,
payloads y semántica HTMX al normalizar la vista.

## Continuación 2026-09-25 — ERP Catálogo Productos

`modules/erp_logistica_catalogo/views/productos.php` adopta `ui_field_classes()`,
`ui_button_classes()`, `ui_badge_classes()`, ocho CoreChoice y CoreSelect nativo.
El permiso real `erp_log_cat_productos.gestionar` controla tanto el CTA como
`open_create`, sin cambiar el POST `save_product`, campos ni targets/URL/swap/
sync HTMX. Se corrigió el encabezado incompleto `ro</h2>` a `Productos`. Test
SQLite de render/permisos/primitivas y PHP lint pasan; el auditor focal de la
vista queda en seis avisos de paleta y cero avisos estrictos. El módulo suma 178
avisos (130 estrictos) sin rebaseline. `graphify update .` deja 159989 nodos,
181513 aristas y 14395 comunidades; `graph.html` no se genera sobre el límite
de 5000 nodos. Se documenta la tabla client-side como legado pendiente; este
lote no migra la lista a CoreList v2.

Siguiente paso exacto: inspeccionar callers, contrato ERP, manifest, actions y
guards de `modules/erp_logistica_almacenes/views/stock.php` (28 hallazgos
estrictos en un módulo limpio); conservar su permiso granular, consultas,
payloads y semántica HTMX al normalizar la vista.

## Continuación 2026-09-25 — ERP Almacenes Stock

`modules/erp_logistica_almacenes/views/stock.php` adopta CoreForm en controles
y etiquetas, CoreSelect nativo, CoreChoice para las cinco columnas,
`ui_button_classes()`, badges semánticos y tokens Theme V2. El permiso
`erp_log_alm_stock.gestionar` limita tanto las acciones del hero como
`open_create`; el permiso `ver` conserva lectura incluso si se fuerza ese
parámetro. Manifest, guards de servidor, consultas, campos/modos POST, IDs de
filtros y semántica HTMX no cambian. `tools/stock_uix_contract_test.php`, PHP
lint, guard CoreForm y `git diff --check` pasan. La vista baja de 34 a cero
hallazgos y el módulo de 199 a 165 (127 estrictos), sin rebaseline.

La tabla client-side compuesta con partials separados queda declarada como
`legacy`, no como CoreList v2 adoptado. Smoke autenticado/visual pendiente.
`graphify update .` deja 160216 nodos, 182005 aristas y 14497 comunidades;
no se genera `graph.html` sobre el límite de 5000 nodos.

## Continuación 2026-09-25 — Colaboradores perfil

`modules/colaboradores/views/perfil.php` adopta las primitivas CoreForm,
CoreSelect nativo, CoreButton, CoreBadge, CoreSelectable y tokens Theme V2.
Los ocho tabs preservan la navegación HTMX y señalan el actual con
`aria-current`. El permiso exacto `colaboradores_perfil.editar` habilita los
campos, cargas y controles de mutación; `.ver` conserva lectura. No se infiere
`.editar` a partir de `.gestionar`; el engranaje exige
`col_section_settings.gestionar` exactamente. Las etiquetas/estados
configurables se traducen a tonos semánticos sin emitir clases raw de color.

Sin cambios a manifest, acciones, esquema, IDs/nombres, rutas, payloads,
respuestas ni semántica HTMX. `tests/colaboradores_perfil_contract_test.php`
renderiza las ocho pestañas con `.ver`, `.editar` y
`col_section_settings.gestionar`; pasa. PHP lint, auditor UIX por fichero y
`git diff --check` pasan. Perfil: cero hallazgos estrictos y cero
hallazgos de paleta; el módulo baja de 216 a 118 hallazgos sin rebaseline.
La prueba `scripts/audit_module_ui_primitives.php colaboradores --strict`
continúa reportando deuda en `panel.php`, `admin.php` y `section_settings.php`.
La carga especializada de Medios preserva su flujo actual y queda por evaluar
frente a CoreFilePond. Smoke visual autenticado pendiente. `graphify update .`
deja 160394 nodos, 182499 aristas y 14485 comunidades; no genera `graph.html`
por superar el límite visual de 5000 nodos.

## Continuación 2026-09-25 — Store Builder catálogo

`modules/store_builder/views/catalog.php` adopta CoreForm, CoreSelect nativo,
CoreButton, CoreBadge, CoreSelectable, Theme V2 y CorePines Modal. `ver`
conserva filtros/listado; `gestionar` habilita altas, edición, borrado y ajustes.
Las cinco actions POST y sus guards exigen `store_builder_catalog.gestionar`,
mientras las lecturas conservan `.ver`. Rutas, métodos, campos, payloads,
respuestas y estado Alpine se preservan. La prueba focal, PHP lint, guard
CoreForm, parser Alpine, guard JS/fragmentos, manifiesto y diff-check pasan. La
vista queda en cero hallazgos estrictos; el módulo baja de 207 a 108 avisos,
sin rebaseline. El validador global sigue bloqueado por `crm_gestion_obras`,
`docuinmo`, `escuela_natacion` y `school_water`. No se modificó `modules_lab/`
ni `docker/`. La clave `.gestionar` nueva se siembra denegada para grupos ya
existentes; un administrador debe habilitarla en la matriz para conservar
edición. Smoke autenticado/visual pendiente.

Siguiente paso exacto: inspeccionar callers, permisos, contrato, manifest,
acciones y pruebas de `modules/inventario/views/escanear.php` (62 hallazgos
estrictos y path limpio en Git), antes de normalizar controles y feedback. No
rebaselinear. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-25 — Inventario escáner

`modules/inventario/views/escanear.php` adopta CoreForm/CoreButton/CoreBadge/
CoreStates/CoreSelectable/CorePines Modal y ciclo de vida local por raíz. El
permiso exacto `inventario_escanear.editar` limita movimientos, deshacer,
auto-guardado y alta rápida; `.ver` mantiene lookup/consulta. Se corrigió un
SyntaxError en `beep()`, se elimina el registro duplicable de listeners
globales y se limpia la cámara/permisos al retirar el fragmento. La vista
queda en cero hallazgos UIX estrictos (62 → 0); Inventario registra 163
hallazgos agregados en otras superficies, sin actualizar la línea base.
Contrato focal, PHP lint, CoreForm guard, parser JS/Alpine y diff-check pasan.
No se modificaron manifest, actions, rutas, payloads, Labs ni Docker. Smoke
visual/autenticado pendiente.

Siguiente paso exacto: reauditar el ranking UIX y seleccionar la mayor
superficie limpia de `modules/`; el primer candidato global limpio es
`gob_finanzas` (345 hallazgos agregados), que requiere leer su contexto antes
de escoger una vista. Excluir `modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-25 — gob_finanzas: Facturación

`views/facturas.php` adopta CorePines Modal para contratos y justificantes;
CoreForm/CoreButton, CoreSelect y CoreFilePond en campos, acciones y carga de
adjuntos. La superficie refleja los permisos existentes de `gobf_facturas`
(`crear`, `editar`, `eliminar`, `exportar`) sin alterar manifest, actions,
guards, URLs, payloads ni HTMX. La prueba contractual, PHP lint, CoreForm guard,
pruebas/runtime CorePines y CoreFilePond, parser de fragmentos y diff-check
pasan. Cero hallazgos UIX estrictos en `facturas.php`; módulo 345 →
273 sin rebaseline. La paleta escrita a mano y tabla legacy/CoreList quedan
pendientes explícitos; falta smoke autenticado/visual y render con base aislada.

Siguiente paso exacto: revisar manifest, callers, permisos y contrato de
`modules/gob_finanzas/views/factura_form.php`, normalizar campos/acciones sin
cambiar rutas, names, payloads o POST. No tocar las otras vistas/mounts,
`modules_lab/` ni `docker/`; no rebaselinear.

## Continuación 2026-09-25 — gob_finanzas: formulario de factura

`views/factura_form.php` adopta CoreForm con etiquetas enlazadas, CoreSelect
nativo, CoreDatepicker, CoreSelectable, CoreButton y tokens Theme V2. El CTA de
alta y el formulario siguen el permiso ejecutable exacto
`gobf_factura_form.editar`; la prueba protege names, ruta/acción POST y semántica
HTMX. Los tests focales, PHP lint, CoreForm guard, select nativo, modal y guard
de fragmentos pasan; el auditor estricto deja `factura_form.php` en cero
hallazgos. El paquete baja de 273 a 239 avisos sin rebaseline. La vista
`facturas.php` aún concentra advertencias de paleta; smoke autenticado/visual
pendiente. No se cambia manifest, guard ni handler en este corte.

Se encontró una asimetría contractual: la vista del formulario permite GET con
`crear`, mientras el POST exige `.editar`. El contrato oficial permite un solo
`permission` por action y `router.php` lo valida antes del handler. Separar
permisos alternativos exige ampliar GestorModulos/router, validadores,
documentación y tests de compatibilidad; no es seguro simularlo en el guard
local.

Siguiente paso exacto: obtener autorización de alcance para diseñar esa
capacidad global. Mientras tanto, reauditar el ranking UIX y continuar con otra
superficie externa limpia e independiente. Excluir `modules_lab/` y `docker/`;
no rebaselinear.

## Continuación 2026-09-25 — Recursos Humanos: ajustes

`recursos_humanos/views/ajustes.php` deja `.ver` en lectura de departamentos,
festivos y parámetros; `.gestionar` es requisito exacto de toda mutación y
coincide con manifest/guards. Adopta CoreForm, CoreSelect, CoreDatepicker,
CoreButton, CoreSelectable, badges y Theme V2. Prueba de render SQLite cubre los
tres tabs y ambos perfiles; lint, guard, pruebas anteriores del módulo y auditor
focal pasan. Cero hallazgos UIX estrictos en la vista; Recursos Humanos baja de
712 a 638 sin rebaseline. Sin smoke autenticado visual.

Hallazgo observado pero fuera de este corte: `rrhh_empleado_form` también usa
una action única para alta/edición con permisos distintos en manifest/guard;
el router solo acepta el permiso declarado. Junto a `gob_finanzas`, esto
confirma una necesidad compartida de diseño en el contrato global de actions.

Siguiente paso exacto: reauditar ranking UIX y seleccionar la siguiente
superficie externa limpia por hallazgos estrictos. No tocar paths con cambios
concurrentes; excluir `modules_lab/` y `docker/`; no rebaselinear. La extensión
de permisos alternativos a nivel core requiere decisión de alcance separada.

## Continuación 2026-09-25 — gob_compras: tarifas

`modules/gob_compras/views/tarifas.php` adopta las primitivas del core para los
campos, checks y botones restantes de esta superficie; CoreSelect queda nativo
para enums/categorías y usa Pines para proveedores/materiales extensos. Los
controles mutadores/exportables/masivos se ocultan según el permiso exacto de
sus acciones (`editar`, `eliminar`, `exportar`, `bulk`); `.ver` mantiene consulta
y comparación. `tools/tarifas_uix_contract_test.php` renderiza perfiles
aislados sobre SQLite y verifica guard/manifest, controles, names, endpoints y
HTMX. PHP lint, CoreSelect native/live y guard de scripts de módulos pasan.
Vista: 8 hallazgos estrictos → 0; módulo: 313 → 278, sin rebaseline.
Manifest/actions, rutas, payloads, Labs y Docker no cambiaron. Smoke autenticado
y visual pendiente.

Discrepancia a nivel del módulo: `gobk_tarifas.crear` figura en la vista del
manifest, pero `gobk_tarifa_save` (que crea y edita) exige solo `.editar`. La UI
sigue al guard real; no se inventa permiso alternativo ni se amplía el router.
Esto se suma al caso ya anotado de permisos `.crear`/`.editar` en acciones
unificadas de otros módulos.

Siguiente paso exacto: inspeccionar contratos, manifest, callers, permisos y
tests de la mayor superficie limpia restante: `modules/gestion_documental`
(286 hallazgos agregados en la última auditoría y sin paths concurrentes
modificados). Reconfirmar su auditor focal antes de elegir vista. Excluir
`modules_lab/` y `docker/`; no rebaselinear. La ampliación de permisos
alternativos por action sigue requiriendo decisión global.

## Continuación 2026-09-25 — gestion_documental: plantillas

`views/admin.php` conserva la consulta con `.ver`, mientras altas/borrados solo
aparecen con `gestdoc_admin.gestionar`, permiso coincidente con las dos actions
y guards. Adopta CoreChoice/CoreButton/CoreSelect nativo, montado por raíz. La
prueba `tools/admin_uix_contract_test.php` renderiza perfiles `.ver` y
`.gestionar` en SQLite aislado y protege names, actions, target HTMX y guard
idempotente del selector dependiente. PHP lint pasa; strict de admin 4 → 0 y
paquete 286 → 279 sin rebaseline. No se tocaron manifest, acciones, guards,
payloads, Labs ni Docker. Smoke visual/autenticado pendiente.

Siguiente paso exacto: investigar `modules/gob_base/views/config.php` (módulo
limpio, 265 hallazgos agregados en la auditoría focal) y sus consumidores de
`includes/ui.php`/`includes/export.php` antes de decidir un slice: no tocar esos
helpers compartidos si el cambio no está acotado a `gob_base`. Revisar permisos,
actions, tests y contrato oficial; no rebaselinear. Excluir `modules_lab/` y
`docker/`.

## Continuación 2026-09-25 — gob_obras: detalle de obra UIX

`modules/gob_obras/views/proyecto_detalle.php` adopta primitivas tipadas para
selects, checkboxes, ficheros, acciones e insignias. El adaptador local
`views/_ui.php` delega las variantes correctas a `ui_field_classes()` y
conserva `gob-invalid`. Names, actions, permisos, estados Alpine, HTMX y
multipart se mantienen. La vista queda sin hallazgos strict de campo/botón/
insignia; el módulo informa 17 campos, 3 botones y 231 hallazgos de paleta en
otras vistas (251 total), sin rebaseline. Prueba hermética del adaptador, lint,
auditor focal y `git diff --check` pasan. No se ejecutó render porque el
harness compartido emite drift de migración ajeno; el smoke autenticado/visual
sigue pendiente.

Siguiente paso exacto: reauditar ranking UIX con `php
scripts/audit_module_ui_primitives.php --limit=0`, cruzarlo con paths limpios y
continuar en una vista de otro módulo sin cambios concurrentes. Para cada
candidato leer contratos, manifest, guards y tests antes de editar. Excluir
`modules_lab/` y `docker/`; no rebaselinear.

## Continuación 2026-09-25 — work_reports: planificador

`modules/work_reports/views/planner.php` adopta CoreField para campos, choices y
checkboxes de CoreList, CoreSelect para catálogos estables (clientes con PineUI;
plantillas, prioridades y tareas con opción nativa cuando corresponda),
CoreButton para acciones y CoreBadge neutral/semántico para las etiquetas. Los
selects de responsables e iconos generados por Alpine `x-for` permanecen nativos
y mantienen CoreField, evitando inicializar CoreSelect con un catálogo que no
existe en el HTML fuente. Los tonos de estado de paradas usan acentos Theme V2,
sin paleta Tailwind local.

`tests/planner_uix_contract_test.js` protege manifest/permisos, names, actions,
payloads explícitos, CoreSelect y la excepción documentada de opciones `x-for`.
El auditor focal de `work_reports` baja de 139 a 104; planner queda en cero
hallazgos strict de campos, botones e insignias, sin rebaseline. Lint, prueba
focal, CoreSelect live/native y diff-check pasan. No se modificaron routes,
actions, permisos, Labs, Docker ni el baseline global. Smoke autenticado/visual
pendiente.

### email_studio — marca y paleta (2026-09-25)

`views/panel.php` adopta CoreField para el nombre de marca y controles de
paleta. `tools/brand_fields_uix_runtime_test.js` cubre Alpine, `validateHex()`
y payload `brand_name`/`colors`; auditor focal 177 → 173 (strict 117 → 113),
sin rebaseline ni cambios en actions/permisos/rutas. Smoke visual pendiente.

### email_studio — selección de texto en editor (2026-09-25)

La selección de texto adopta CoreField (textarea, fuente, color e instrucción
IA) y CoreButton/CoreSelectable para alineación/negrita. La prueba runtime
confirma binding y acciones; audit focal 173 → 166 (strict 113 → 106), sin
rebaseline. Se acepta resize vertical del textarea provisto por CoreField;
smoke visual pendiente.

### email_studio — rama CTA del editor (2026-09-25)

Texto, URL y colores CTA adoptan CoreField; se mantiene URL `type="text"` y
ambos sliders con límites actuales. La prueba runtime cubre bindings y handlers;
audit focal 166 → 162 (strict 106 → 102), sin rebaseline. Smoke visual
pendiente.

### email_studio — rama de imagen del editor (2026-09-25)

URL clicable y alt adoptan CoreField. El input oculto conserva el upload local
que incrusta base64 en el email, sin persistir en Medios; se mantienen sliders.
Runtime prueba selección/preview, edición de URL/alt y reemplazo a data URL con
máximo 1200 px. Audit focal 162 → 160 (strict 102 → 100), sin rebaseline.
Smoke visual pendiente.

### email_studio — fondo de sección del editor (2026-09-25)

El selector Color/Imagen usa CoreSelectable `toggle` sobre radios nativos
agrupados y accesibles por teclado. Color, URL, posición, tamaño y repetición
adoptan CoreField; posición y tamaño declaran CoreSelect con motor nativo. El
runtime `tools/section_background_uix_runtime_test.js` verifica selección,
montaje CoreSelect y efectos sobre el preview. La carga local base64 y sliders
se conservan. El audit baja de 160 a 155 (strict 100 → 95), sin rebaseline;
rutas, permisos, acciones y payloads no cambian. Smoke visual autenticado
pendiente.

### email_studio — tabs internos del editor (2026-09-25)

Selección, Diseño, Bloques y Texto adoptan CorePines Tabs + CoreSelectable `tab`.
`editorTab` conserva Alpine, el contenido interior mantiene sus `x-if` y un
`x-effect` sincroniza con `CorePines.activateTab()` las activaciones de click y
las programáticas desde el preview. El runtime focal prueba click, flechas,
paneles y cambio programático; pasa también `tests/core_pines_tabs_runtime_test.js`.
El audit baja de 155 a 151 (strict 95 → 91), sin rebaseline ni cambios de ruta,
permiso o payload.

### email_studio — modos de viewport (2026-09-25)

Escritorio/Tablet/Móvil adoptan CoreButton secundario compacto + CoreSelectable
`toggle` con `aria-pressed`. La prueba runtime verifica estado exclusivo y
anchuras desktop/tablet/móvil del contenedor del iframe; se conserva la regla
inline del preview. El audit baja de 151 a 148 (strict 91 → 88), sin rebaseline.

### email_studio — filtros de la galería (2026-09-25)

Los seis filtros de categoría, modo y orden adoptan CoreSelectable `chip` y
`aria-current`, conservando geometría, links GET disponibles, URLs HTMX,
parámetros de consulta y target `#main-content`. El render runtime verifica los
tres grupos con estado exclusivo y valores de filtro reales. El audit baja de
148 a 142 (strict 88 → 82), sin rebaseline ni cambios de rutas.

### email_studio — guardado de plantilla (2026-09-25)

El botón Guardar/Actualizar adopta CoreButton primario compacto. La prueba
`tools/save_button_uix_runtime_test.js` verifica los estados disabled por nombre
vacío/envío activo, el texto dinámico y la llamada al handler. Audit focal
142 → 141 (strict 82 → 81), sin rebaseline ni cambios de actions/payloads.

### gob_mercado_precios — formulario compartido de precio (2026-09-25)

`includes/precio_form.php` se comparte entre detalle y lista global. Sus 17
campos usan CoreField y Cancelar/Guardar CoreButton. El runtime focal verifica
los dos contextos, nombres, bindings del modal, destino HTMX, actions y
prellenado. Audit focal 219 → 193 (estrictos 50 → 32), sin rebaseline ni
cambio de rutas, permisos o payload.

### gob_mercado_precios — ajustes y fuentes (2026-09-25)

13 controles de `views/fuentes.php` adoptan CoreField con las variantes según el
tipo. Se corrigió el checkbox «Usar IA» que declaraba select. El runtime
`tools/fuentes_uix_contract_test.js` verifica names, bindings, actions y
permisos del manifest, y HX-Target/Swap. Audit focal 193 → 178 (strict 32 →
19), sin rebaseline. La guarda JS global pasa; la validación global de manifests
reporta drift existente en cuatro paquetes fuera del corte.

### gob_mercado_precios — estudios y filtros (2026-09-25)

11 controles auditados de filtros, selección de tabla y modal consumen CoreField
por tipo. El selector de estado masivo también declara la variante `select`
correcta. El submit usa CoreButton y conserva bloqueo, animación y texto por
`enviando`. El runtime `tools/mercado_uix_contract_test.js` verifica factory
Alpine real, filtro con debounce/HTMX, actions y permisos. Audit 178 → 160
(strict 19 → 8), sin rebaseline ni cambios de rutas/payloads.

### gob_mercado_precios — lista/importación de precios y estado detalle (2026-09-25)

La lista/importación normaliza siete controles CoreField, manteniendo selección
bulk, query/GET, debounce, HX-target/swap, multipart, names y carga CSV/TXT.
`tools/precios_uix_contract_test.js` comprueba la action/permiso declarados.
El selector de estado de `estudio_detalle.php` adopta CoreField y conserva su
onchange/POST/permiso, protegido por `tools/estado_estudio_uix_contract_test.js`.
Audit focal 160 → 148 y strict 8 → 0, sin rebaseline. El módulo queda sin
desvíos estrictos de campo, botón, insignia o seleccionado.

### gob_clientes360 — filtros e interacción manual (2026-09-25)

Dos checks de filtro adoptan CoreField `choice`; el botón Registrar adopta
CoreButton primario. Runtime focal comprueba condición de Obras, bindings
Alpine, filtros HTMX, FormData, handler y permiso/método del manifest. Audit
87 → 76 (strict 3 → 0), sin rebaseline ni cambios de ruta/payload.

### captacion_vehiculos — menú compartido de exportación (2026-09-25)

`includes/export.php::cv_export_menu()` adopta CoreField/CoreSelect nativo
para periodo, mes, año y rango, y CoreButton compacto para el trigger y los
tres formatos. La prueba `tests/captacion_export_menu_ui_contract_test.php`
protege el helper real, filtros ocultos, POST, valores, `target="_blank"`,
`hx-boost="false"`, toggles, ambos callers y los permisos/métodos del
manifest. PHP lint y contrato pasan; audit 640 → 619, sin rebaseline.

### captacion_vehiculos — ranking y exportación (2026-09-25)

`views/ranking.php` adopta CoreField/CoreSelect nativo para periodo/filtros y
fechas, CoreChoice para `cols[]` y CoreButton para CSV/Excel/PDF. Corrige el
uso incorrecto de clases de label en dos `<input type="date">`. La prueba
`tests/captacion_ranking_ui_contract_test.php` protege GET/HTMX, sincronización
tras swaps, filtros ocultos, periodos, POST, columnas, formato y permiso del
manifest. Lint y test pasan; audit 619 → 597, sin rebaseline.

Siguiente paso exacto: reauditar ranking UIX, cruzar los 82 módulos con
`git status` y escoger otra superficie externa limpia. En Captación, revisar
`views/scrapeados.php` (7 campos detectados) con callers, opciones, permisos y
acciones del flujo de asignación/duplicados antes de editar. Excluir
`modules_lab/` y `docker/`, preservar baseline/paths concurrentes, no
rebaselinear.
