# CHANGELOG · crm_gestion_obras (CORECONS)

## Sin cambio de versión — 2026-09-24 · pedidos de compra UIX/CorePines

- `views/pedidos.php` adopta CorePines Modal, CoreButton y Theme V2. Alta se muestra con `editar`, borrado con `eliminar` y PDF/exportación con `exportar`; no se tocan guards ni manifest. El número de pedido se serializa con `JSON_HEX_*`, y el buscador deja de imponer padding inline sobre la primitive.
- Se conservan filtros/orden, enlaces HTMX, apertura del detalle tras el alta, borrado sólo en borrador/enviado y el ciclo/efecto financiero del pedido recibido. Render SQLite contractual cubre markup hostil, estados, permisos, modal y manifest.
- Vista 25 → 0; paquete 363 → 338 sin rebaseline. PHP lint, prueba focal, UI field, render del detalle, CorePines contract/runtime y guard JS/Alpine pasan. `ped_save` exige `editar` también al crear aunque la vista declare `crear`; no se altera el contrato.

## Sin cambio de versión — 2026-09-24 · partes diarios UIX/CorePines

- `views/partes.php` adopta CorePines Modal, CoreButton y Theme V2. Alta/sync/validación y edición se muestran según `editar`, borrado según `eliminar` y exportación según `exportar`; no cambian los guards ni el manifest. El payload de edición sólo incluye campos del formulario y usa `JSON_HEX_*`.
- Se mantienen validación que genera fichaje/coste, sync idempotente, filtros, acciones, rutas y contratos HTMX. El render SQLite cubre datos hostiles, estados pendiente/validado, permisos, modal y manifest. PHP lint, UI field, CorePines contract/runtime y guard JS/Alpine pasan.
- Vista 26 → 0; auditoría del paquete 389 → 363 sin rebaseline. `parte_save` exige `editar` también para alta, aunque la vista declare `crear`; la UI sigue el guard real. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · catálogo UIX/CorePines

- `views/catalogo.php` adopta CoreButton/Theme V2 y CorePines Modal para partida, importación y gestión de categorías. Estado Alpine ligado a la raíz de cada modal; la UI refleja permisos `editar`, `eliminar`, `importar` y `exportar`.
- Los handlers limitan y serializan los campos usados con `JSON_HEX_*`; código/etiqueta se escapan en las confirmaciones. Se conservan colores de categoría como dato de dominio, precedencia prioridad 2, import idempotente, filtros, acciones y HTMX.
- Render SQLite contractual, UI field, CorePines contract/runtime y guard JS/Alpine pasan. Vista 26 → 0; paquete 415 → 389 sin rebaseline. `cat_save` requiere `editar` al crear, aunque la vista declare `crear`; documentado sin cambiar el contrato.

## Sin cambio de versión — 2026-09-24 · trabajadores UIX/CorePines

- `views/trabajadores.php` adopta CorePines Modal, CoreButton, Theme V2 y controles accesibles. La UI refleja permisos efectivos de edición, borrado, export y acciones bulk, sin tocar guards ni manifest.
- Los handlers usan JSON `JSON_HEX_*`; el objeto de edición sólo incluye campos consumidos por el formulario, y el nombre se escapa en la confirmación.
- Render SQLite contractual, PHP lint, UI field, CorePines contract/runtime y guard JS/Alpine pasan. Vista 27 → 0; paquete 442 → 415 sin rebaseline. `trab_save` sigue exigiendo `editar` al crear; se documenta sin alterar su contrato.

## Sin cambio de versión — 2026-09-24 · facturación UIX/CoreButton

- `views/facturas.php` adopta Theme V2 y CoreButton; las acciones muestran nombres accesibles y siguen los permisos efectivos de pago/edición/rectificación, borrado y exportación. Los números se serializan con `JSON_HEX_*` y se escapan en confirmaciones HTML.
- `facturas_uix_render_contract_test.php` cubre ambas direcciones, estados pagada/rectificada, rectificativas, dato hostil, permisos, parcial HTMX y manifest. No cambian cálculos, rutas, acciones, estados financieros ni transporte HTMX.
- Vista 27 → 0; módulo 469 → 442 sin rebaseline. `fac_save` sigue exigiendo `editar` también para alta aunque exista permiso de vista `crear`; se documenta sin cambiar el manifest.

## Sin cambio de versión — 2026-09-24 · clientes UIX/CorePines

- `views/clientes.php` adopta CoreButton, Theme V2 y CorePines Modal; el filtro Alpine mantiene checkboxes nativos y añade estado accesible/cierre Escape. La UI refleja permisos de edición, borrado, exportación y reactivación según los guards existentes.
- Serializa nombres de cliente con `JSON_HEX_*` en handlers de edición, borrado y reactivación. Se conservan KPIs, filtros, datos, rutas, acciones, formulario y transporte HTMX.
- `clientes_uix_render_contract_test.php` cubre clientes activos/inactivos, nombres especiales, filtro parcial, modal, permisos y contratos del manifest. Vista 28 → 0; módulo 497 → 469, sin rebaseline. `cliente_save` aún mezcla alta y edición bajo `editar`; no se modifica ruta ni manifest en esta tanda.

## Sin cambio de versión — 2026-09-24 · facturas de proveedor UIX/CorePines

- `views/facturas_proveedor.php` adopta CorePines Modal, CoreButton, Theme V2 y errores accesibles; los controles reflejan permisos `crear`/`editar`/`eliminar`/`exportar` sin sustituir guards de servidor. Mantiene la semántica de estados y la confirmación del efecto financiero. Los handlers inline serializan el número con `JSON_HEX_*`.
- `facturas_proveedor_uix_render_contract_test.php` verifica render SQLite, sólo lectura, modal, filtros/HTMX, factura enlazada, estado pagado, payload y contratos del manifest. La vista baja 30 → 0 y el total del paquete 527 → 497, sin rebaseline.
- Pasan la prueba focal, UI field contract, CorePines contract/runtime y guard JS/Alpine. El validador global de manifests permanece fallido porque el paquete no tiene baseline; no se regenera.

## Sin cambio de versión — 2026-09-24 · proveedores UIX/CorePines

- `views/proveedores.php` adopta CoreKpiCard, CorePines Rating 0–5, modal CorePines, CoreButton y Theme V2; se mantienen filtros, estadísticas, campos, `prov_*`, permisos del manifest y target/swap/push HTMX.
- El nombre del proveedor para borrar se serializa como literal JSON con flags `JSON_HEX_*`, evitando que apóstrofes del dato de dominio rompan el `onclick` o inyecten JavaScript.
- Render SQLite contractual, PHP lint, UI field, ficha de proveedor, CoreKpiCard, CorePines runtime, guard JS/Alpine y auditoría focal pasan. Vista: 32 → 0; módulo: 559 → 527, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · helper UI compartido / CoreKpiCard

- `includes/ui.php` adapta `go_kpis()` a `CoreKpiCard` en sus 22 vistas consumidoras, conservando valores, textos, URLs y semántica HTMX. Los antiguos `color`/`icon` se ignoran visualmente; `go_color_classes()` permanece como paleta de dominio.
- Tabs, paginación, chips, paneles y errores usan primitives/Theme V2. `goConfirm()` crea el diálogo con CorePines, texto seguro y énfasis `<strong>` permitido; `goIcons()` delega en `CoreIcons` y se retira el listener duplicado `htmx:responseError`.
- Los tests focales PHP/JSDOM y de vistas representativas pasan. Auditoría del paquete: 592 → 559 sin rebaseline; el helper deja de aportar los 33 hallazgos de piel. Paletas de catálogo/dominio siguen clasificadas para trabajo posterior.

## Sin cambio de versión — 2026-09-24 · configuración UIX y permiso gestionar

- `views/config.php` adopta tokens Theme V2 y CoreButton para guardar. La interfaz respeta `obras_config.gestionar`: el permiso `ver` conserva lectura, pero no ofrece controles activos ni botones de envío.
- Un render contractual SQLite verifica las tres pestañas, payloads, errores y valores previos, preview PDF, POST/HTMX y permisos del manifest. Se mantienen las rutas y la navegación con URL push; los colores inline del documento de muestra permanecen como branding/representación documental.
- Vista 33 → 0; módulo 625 → 592 sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · ausencias UIX y permisos granulares

- `views/ausencias.php` adopta CoreKpiCard, CoreButton, Theme V2 y CorePines Modal; oculta alta, edición, borrado y exportación según sus permisos. El render SQLite cubre calendario/listado, contratos HTMX, estados de permisos y payload.
- Se separan `aus_create` (`obras_ausencias.crear`) y `aus_save` (`obras_ausencias.editar`) con guardas de ID y handler de persistencia compartido; `aus_delete`/`aus_export` mantienen contratos. No cambian campos, validación, consultas ni esquema. Vista 33 → 0; módulo 658 → 625, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · ficha de proveedor UIX/CorePines

- `views/proveedor_detalle.php` migra los KPI a CoreKpiCard, las pestañas a CorePines Tabs, las valoraciones a CorePines Rating con estado renderizado por servidor y la edición a CorePines Modal. Superficies, errores y variaciones usan Theme V2.
- El render contractual SQLite cubre las cuatro pestañas, conteos/importes, Rating, direcciones de variación, modal/campos, navegación y permisos del manifest. No cambian `prov_save`, payloads, permisos, rutas ni target/swap/push HTMX. Vista 34 → 0; módulo 692 → 658, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · PRL UIX/CorePines

- `views/prl.php` adopta CoreKpiCard con tonos derivados de vigencia/caducidad, CoreButton, Theme V2 y CorePines Modal para formación y entrega de EPI. La acción de editar deja de usar la primitive de campo como botón.
- `tools/prl_uix_render_contract_test.php` verifica listas/filtros, estados, KPI, fechas/campos, ambos diálogos, payloads, acciones y manifest. No cambian estado derivado, endpoints, permisos, parámetros ni HTMX.
- Auditoría de la vista: 35 → 0; módulo: 727 → 692, sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · certificaciones UIX/CorePines

- `views/certificaciones.php` adopta CoreKpiCard, CoreButton, Theme V2, progreso accesible y formulario CorePines Modal.
- El test de render SQLite cubre estados `emitida`/`facturada`, permisos y acciones del manifest, filtros, KPI, progreso dentro/fuera de rango, factura/PDF, payload y parcial. Se mantienen endpoints, nombres de campo, política de sólo lectura facturada y recarga HTMX.
- Auditoría de la vista: 35 → 0; módulo: 762 → 727, sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · plantillas UIX/Alpine

- `views/plantillas.php` expresa la fila maestra seleccionada mediante
  `ui_selectable`/`aria-current`; ambos formularios adoptan CorePines Modal.
  El estado Alpine queda en cada root de modal, abre mediante CorePines con
  foco inicial y no mantiene visibilidad duplicada ni cierre accidental por
  backdrop.
- Render HTML/SQLite protege selección, vacío, capítulos/partidas, formularios,
  parcial HTMX y permisos. JS/Alpine guard, CorePines runtime, lint y diff-check
  pasan. Acciones, IDs/campos, métodos POST, URLs y payloads siguen intactos.
  Vista 39 → 0; módulo 801 → 762, sin rebaseline. Smoke visual pendiente.

## Sin cambio de versión — 2026-09-24 · tarifas/materiales UIX

- `views/tarifas.php` usa CoreKpiCard y Theme V2; los tonos de variación
  conservan la lectura de subida/bajada y el umbral >5%. Los modales de tarifa y
  material adoptan CorePines con foco, cierre y diálogos accesibles.
- Render contractual SQLite, `ui_field_contract_test.php`, CorePines runtime,
  guard JS/Alpine, lint y diff-check pasan. Se mantienen filtros, datos,
  formularios, payloads, acciones, permisos y navegación HTMX. Vista 50 → 0;
  módulo 851 → 801, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · ficha 360 de cliente UIX

- `views/cliente_detalle.php` compone sus cuatro KPI con CoreKpiCard. Mantiene
  enlaces `href`, `hx-get`, target `#main-content` y `hx-push-url`; sólo
  incidencias abiertas usa tono warning/énfasis porque el umbral está explícito.
- La inactividad (>180 días) conserva su regla y usa Theme V2; hitos de timeline
  traducen tipos a tonos semánticos; progreso de obra expone `progressbar` y
  valor accesible. Copiar el código de portal usa CorePines `copyText()`.
- Cinco pestañas, datos, formulario, payload, acciones y manifest se protegen
  con render SQLite. CoreKpiCard, CorePines Copy, guards JS/Alpine, lint y
  diff-check pasan. Vista 50 → 0; módulo 901 → 851, sin rebaseline. Smoke visual
  autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · Tesorería UIX

- `views/tesoreria.php` migra KPI y tonos a CoreKpiCard/Theme V2, botones y
  feedback a primitivas oficiales, y los dos formularios a CorePines Modal con
  foco inicial/retorno, teclado y cierre explícito. El neto futuro usa success o
  danger con énfasis; cobros, pagos e importes de fila quedan neutrales. El
  gráfico mantiene `CRMECharts` y colores para diferenciar series real/previsto.
- Se preservan búsqueda, filtros, paginación, datos, formularios, nombres POST,
  acciones, permisos y refresco HTMX. `tools/tesoreria_uix_render_contract_test.php`
  renderiza datos SQLite y verifica ambas ramas del neto, dos diálogos, tabla,
  campos y manifest.
- Pasan prueba focal, contrato de campos, render de Pipeline, runtime CorePines
  Modal, guard JS/Alpine, lint y diff-check. Tesorería 51 → 0 detecciones; módulo
  952 → 901 sin rebaseline. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-24 · ficha de trabajador UIX

- `views/trabajador_detalle.php` compone las cuatro métricas con CoreKpiCard
  neutral, emplea tokens Theme V2 y CoreButton para borrar EPI/formación con
  nombres accesibles. Los estados siguen delegados en `go_badge()`.
- Se conservan cálculos, pestañas, consultas, rutas, permisos, campos y payloads;
  las acciones `epi_save`, `epi_delete`, `prl_save` y `prl_delete` siguen siendo
  POST con el mismo flujo HTMX.
- Test de render SQLite in-memory cubre las cuatro pestañas, métricas, contenido,
  botones, feedback de validación y manifest. La vista pasa de 52 a 0 hallazgos
  de paleta; el módulo baja de 1004 a 952, sin rebaseline. Smoke autenticado y
  visual pendiente.

## Sin cambio de versión — 2026-09-23 · Pipeline UIX

- Kanban, tabla, filtros, feedback y diálogos adoptan Theme V2 y las primitivas
  oficiales de botones. El overlay de oportunidad ganada compone sus botones
  con `ui_button_classes()`.
- Se preservan la paleta configurable de etapas (dato de dominio), drag-and-drop,
  filtros, formularios, rutas, permisos, payloads y acciones. No cambia la
  navegación HTMX ni la lógica comercial.
- Auditoría focal: 57 → 15 hallazgos; los restantes son las 15 opciones de
  color configurables por etapa. Módulo: 1046 → 1004, sin rebaseline.
  `pipeline_render_contract_test.php` con SQLite in-memory y PHP lint pasan;
  smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-23 · asistente de presupuesto UIX

- El wizard consume botones oficiales y tokens Theme V2 para sus superficies,
  avisos, resumen PEC, validación y badges dinámicos de fuente. Las fuentes
  conservan sus etiquetas; sus colores usan tonos semánticos del core.
- Se preservan los cinco pasos Alpine, campos ocultos, plantilla/memoria,
  `pre_save`, permisos y el destino HTMX. La vista baja de 58 hallazgos a 0;
  el módulo de 1104 a 1046, sin rebaseline.
- Contratos estático y render SQLite in-memory, PHP lint, auditoría y
  `git diff --check` pasan. El render genérico del preview no pudo usarse:
  falla durante bootstrap con `no such table: groups`; smoke autenticado
  pendiente.

## Sin cambio de versión — 2026-09-23 · Paneles IA y analítica UIX

- Las cuatro pestañas y el comparador adoptan tokens Theme V2 para superficies,
  iconos y filas; riesgo, desviación, tendencias y barras usan acentos semánticos
  y componentes de progreso. Acciones manuales usan variantes oficiales.
- Los colores propios de series ECharts se conservan como configuración de
  visualización. No cambian consultas, filtros, partials, acciones, payloads,
  permisos, confirmaciones ni destinos HTMX.
- La vista queda en 0 hallazgos de paleta/insignia (62 → 0); el módulo baja
  1166 → 1104 (44 insignias, 1060 paletas), sin tocar la baseline. Pasan los
  contratos estático y de render in-memory, PHP lint y `git diff --check`;
  smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · pedido de compra detalle

- Acciones de transición/PDF, botones de línea y estados del stepper usan
  primitivas UIX y acentos Theme V2; superficies y avisos dejan la paleta fija.
- El editor de líneas adopta Modal CorePines con ARIA, foco, cierre explícito y
  restauración al origen. Se conservan guardas, datos, mensajes, callbacks,
  `ped_linea_save`, `ped_linea_delete` y recarga HTMX.
- Auditoría estricta: módulo 1201 → 1166; la vista queda en 0 detecciones.
  Contratos estático/render in-memory, PHP lint y diff-check pasan; baseline
  intacta. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · overlays CorePines en Presupuesto detalle

- Los cuatro diálogos de capítulo, partida, comparación y simulación adoptan el
  contrato CorePines (portal, ARIA, foco inicial/retorno, Escape y cierre
  explícito). `x-data="{}"` en cada nodo portaleado conserva el stack Alpine
  heredado para los modelos y resultados reactivos.
- Se preservan formularios, campos, acciones, callbacks, HTMX, cálculo en vivo
  y significado de proveedor preferido; la piel restante usa Theme V2.
- Auditoría estricta: módulo 1229 → 1201 (vista: 0 paletas), baseline intacta.
  Contratos estático y render in-memory, CorePines modal runtime, lint y
  diff-check pasan. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · piel Theme V2 en Presupuesto detalle

- Las acciones de cabecera delegan en `ui_button_classes()`/`go_btn()`; se
  conservan rutas, callbacks, permisos y atributos HTMX.
- La superficie anterior a los overlays usa tokens Theme V2. Los valores PEC y
  desviación declaran acentos semánticos; catálogo de estado/fuente conserva
  `go_badge()`.
- Auditoría estricta: módulo 1281 → 1229, sin rebaseline. La vista reduce 52
  detecciones; quedan paletas en los cuatro overlays Alpine, fuera de este lote.
  El contrato focal y PHP lint pasan; el render harness no llega a la vista:
  SQLite local falla en bootstrap con `no such table: groups`. Smoke autenticado
  pendiente.

## Sin cambio de versión — 2026-09-23 · overlays CorePines en Proyecto detalle

- Los diálogos de certificación y cierre adoptan `data-core-pines-modal-root`,
  el diálogo ARIA, portal, foco inicial/retorno, Escape y cierre explícito.
  Se eliminó el estado Alpine de esos overlays; los componentes Alpine de
  cronograma, tareas y subcontratas mantienen sus ámbitos propios.
- Se conservaron acción, `hx-target`, `hx-swap`, nombres, valores iniciales,
  advertencia de progreso y botones de cancelación/envío. El cierre usa ahora
  la variante primaria oficial sin sobreescritura de paleta.
- Las marcas no semánticas de iconos y enlaces adoptan tokens del tema. Se
  preservan los colores con significado de hito, vencimiento, avance, pago,
  evaluación y advertencia.
- Auditoría estricta: Proyecto detalle 33 → 15 paletas; módulo 1299 → 1281
  desvíos (0 campos, 0 botones/seleccionados, 48 insignias y 1233 paletas),
  baseline histórica intacta. Contrato UI focal, contrato/runtime CorePines,
  PHP lint y `git diff --check` pasan; smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · superficies y acciones en Proyecto detalle

- Subcontratas, Documentos, Incidencias y Costes cambian superficies/bordes
  fijos a tokens Theme V2; textos neutros usan `text-tertiary`. Se conservan
  los tonos de datos funcionales y financieros.
- Cinco acciones de eliminación, «Evaluar» y «Marcar pagado» delegan en
  `ui_button_classes()`; confirmaciones, requests HTMX y estado Alpine se
  preservan.
- Auditoría estricta: Proyecto detalle 101 → 33 paletas; módulo 1367 → 1299
  desvíos (0 campos/botones/seleccionados, 48 insignias y 1251 paletas).
  Baseline histórica intacta. Dos overlays vanilla y tonos semánticos quedan
  para triage específico.

## Sin cambio de versión — 2026-09-23 · tokens estructurales en detalle de obra

- Los botones compactos ahora delegan también cuando se componen desde aliases;
  summary, cronograma y tareas usan primitivas/tokens core para superficies,
  bordes, texto secundario y progreso. Los 20 tonos estructurales normalizados
  conservan geometría, eventos Alpine y contratos HTMX.
- Se mantienen los colores funcionales de hitos, retrasos, progreso y datos
  financieros donde comunican estado de dominio. No cambian rutas, permisos,
  acciones ni valores.
- Auditoría estricta del módulo: 1387 → 1367 total; 0 campos, botones y
  seleccionados, 48 insignias y 1319 paletas. En `proyecto_detalle.php` quedan
  101 detecciones para triage; baseline histórica intacta.
- Contrato UI focal, variantes core de campos, guardas de campos escritos a
  mano/JS de fragmentos, PHP lint y `git diff --check` pasan.

## Sin cambio de versión — 2026-09-23 · cierre del barrido de campos UIX

- Se normalizan los 11 controles restantes en Banco de precios, Catálogo,
  Certificaciones, Comparador, Factura, Pedidos, Pipeline, Preventas, Proyecto,
  Tarifas y Tesorería. El filtro de importe de Pipeline deja de usar por error
  clases de botón; el checkbox preferido adopta `choice`.
- Los importes de factura/proyecto que solo se muestran como baseline continúan
  deshabilitados y sin nombre enviable; se conserva su origen calculado.
- Todas las vistas con hallazgos previos quedan en cero campos. Auditoría estricta
  total: 17 → 0 campos, 1446 → 1413 hallazgos, botones 0, insignias 48,
  seleccionados 0 y paletas 1365. Baseline histórica intacta.
- Contrato focal, PHP lint de las vistas tocadas, guardas globales y
  `git diff --check` pasan. Smoke autenticado/visual pendiente del CRM.

## Sin cambio de versión — 2026-09-23 · Finanzas, PRL y ficha de trabajador UIX

- Finanzas normaliza el umbral de desviación y el porcentaje del simulador con
  la primitive `text/sm/auto`; conserva anchos compactos, alineación, valores,
  formato decimal y acciones `umbral`/`simular`.
- Los dos modales de PRL/EPI y las fechas de entrega/formación en la ficha de
  trabajador adoptan `text/sm`; se mantienen nombres, fecha inicial y
  `FormData` enviado a `prl_save`/`epi_save`.
- Las tres vistas quedan en cero hallazgos de campo. Auditoría estricta:
  17 → 11 campos y 1446 → 1434 total; botones 0, insignias 48 y paletas 1375.
  Baseline histórica intacta. Contrato focal, lint y guardas pasan.

## Sin cambio de versión — 2026-09-23 · Garantías, IA y facturación UIX

- Se normalizan 10 campos en cinco vistas: filtro y alta de Garantías, umbral,
  comparador y sentimiento de Paneles IA, filtros Alpine de Clientes, búsqueda
  de Facturas y fecha de Factura de proveedor.
- Se conservan bindings Alpine, `venc60`, límites y formato numérico, evento de
  comparación, debounce HTMX, iconos de búsqueda, valores iniciales y acciones.
- Las cinco vistas quedan en cero hallazgos de campo. Auditoría 27 → 17 campos;
  total 1469 → 1446 y paleta 1394 → 1381. Baseline histórica intacta.
- Prueba focal, lint PHP y `git diff --check` pasan.

## Sin cambio de versión — 2026-09-23 · listados operativos UIX

- `proyectos.php`, `trabajadores.php` y `proveedores.php` normalizan 12
  controles de búsqueda, selección de filas/filtro y cambio masivo con las
  variantes `text`, `choice` y `select` del core. Los selectores bulk ahora
  usan la piel oficial.
- Se conservan filtros/names/values, checked, IDs, debounce y swaps HTMX,
  payloads y rutas de `obra_bulk`, `trab_bulk` y `prov_bulk`.
- Las tres vistas quedan en cero hallazgos de campo. Auditoría: 30 → 27 campos,
  total 1475 → 1469 y paleta 1397 → 1394. Baseline histórica intacta.
- Prueba focal, lint PHP y `git diff --check` pasan.

## Sin cambio de versión — 2026-09-23 · detalle de Postventa UIX

- Los 7 campos de `views/postventa_detalle.php` adoptan variantes oficiales:
  tres selects, fecha, dos textareas y upload múltiple con `CoreFilePond`.
  Retirado el alias manual `$inputCls`.
- Se preservan names/values, validación, permisos, acciones HTMX, nota de cierre
  y envío multipart. La vista queda en cero hallazgos de campo.
- Auditoría estricta: 46 → 39 campos; total 1502 → 1493 y paleta 1408 → 1406.
  Baseline histórica intacta; prueba focal y lint pasan.

## Sin cambio de versión — 2026-09-23 · detalle de obra y contrato FilePond

- Los 48 controles auditados de `views/proyecto_detalle.php` adoptan la
  variante correcta: 45 usan `ui_field_classes()` y tres uploads montan
  `CoreFilePond`. No se estiliza el input fuente oculto; el ancho inline queda
  aplicado al contenedor visible.
- La guarda compartida clasifica `data-core-filepond` como primitiva
  especializada y conserva la detección de uploads nativos sin montar.
- Postventa y detalle conservan nombres, valores, validaciones, Alpine, acciones
  HTMX y multipart. Auditoría estricta: 94 → 46 campos; total 1556 → 1502,
  paletas 1414 → 1408. Baseline histórica intacta.
- Pruebas focales y guardas pasan; smoke autenticado pendiente porque el
  renderer local no dispone de la tabla `groups`.

## Sin cambio de versión — 2026-09-23 · formulario de Postventa UIX

- Los 11 campos auditados en `views/postventa.php` consumen las variantes
  correctas de `ui_field_classes()` o `CoreFilePond`: selección, búsqueda,
  estados/responsables, alta y evidencias.
- Conservados filtros GET/HTMX, IDs de selección masiva, nombres/valores,
  feedback/validación y envío multipart a `pv_save`; FilePond se monta con el
  lifecycle global del core.
- Auditoría estricta del módulo en ese lote: 105 → 94 campos; total 1576 →
  1556, botones 0, insignias 48 y paletas 1414. Baseline histórica intacta.

## Sin cambio de versión — 2026-09-23 · exportación y formularios UIX

- `go_export_menu()` aplica las primitivas a cinco controles y tres botones;
  conserva POST a `_blank`, filtros, names/values y visibilidad mes/año/rango.
- Fichajes migra dos fechas de filtro y la fecha de alta; el formulario de
  Presupuesto migra siete controles Alpine conservando modelos, `step`, eventos
  y anchos. El listado de Presupuestos migra selección, filtros y acciones;
  los valores de exportación masiva ahora declaran `type="hidden"` explícito.
- Auditoría estricta: 129 → 105 campos; total 1633 → 1576. Botones 0,
  insignias 48, paleta 1423; línea base intacta. Pruebas focales, PHP lint y
  `git diff --check` pasan. Smoke autenticado/visual pendiente de staging.

## Sin cambio de versión — 2026-09-23 · fechas del modal de ausencias

- `fecha_inicio` y `fecha_fin` pasan de clases manuales a
  `ui_field_classes('text', 'sm')`, igual que el resto de controles del modal.
- Se conservan `name`, fecha inicial, validación inline, estructura en dos
  columnas y el flujo JavaScript de envío. Sin cambios de ruta ni acción.
- Auditoría estricta: 131 → 129 campos pendientes; botones 0 y baseline
  histórica intacta. Lint PHP, contrato del adaptador y contrato core de campos
  pasan. Smoke autenticado pendiente del CRM/staging.

## Sin cambio de versión — 2026-09-23 · adaptador verificable en auditoría UIX

- `go_input_cls()` declara `@ui-field-adapter`; la auditoría compartida sólo
  acepta aliases anotados cuyo cuerpo retorna `ui_field_classes()`.
- 105 usos quedan reconocidos como delegación real. El censo pasa de 238 a 133
  campos pendientes y de 1745 a 1640 hallazgos totales; no se modifica ni
  traslada el baseline histórico.
- Prueba sintética verifica que un adaptador core se excluye, pero un helper con
  CSS propio (incluso anotado) y uno no anotado siguen contando como manuales.
- Se migró el campo fecha del alta de partes a `ui_field_classes('text', 'sm')`;
  conserva nombre, valor inicial, columna y validación AJAX. Censo actual: 132
  campos y 1638 hallazgos totales, incluida una paleta manual menos.

## Sin cambio de versión — 2026-09-23 · variante de textarea en configuración

- `go_input_cls()` acepta ahora la variante de `ui_field_classes()` sin cambiar
  los argumentos ni la salida de sus llamadas existentes.
- Los 31 `<select>` y las cuatro áreas `<textarea>` que usan el helper en 11
  vistas declaran ahora su variante `select` o `textarea`; las áreas reciben
  `ui-field--area`, `resize-y` y `field-sizing-content`, y las listas reservan
  el espacio derecho de su flecha nativa. Se conservan nombres, `required`,
  `x-model`, errores, valores previos y los POST HTMX.
- Se añadió `tools/ui_field_contract_test.php`, que prueba las tres variantes
  del adaptador y el gancho `go-invalid` contra las primitivas core reales.
- Lint y contratos focales de campos pasan. La auditoría reconoce el alias
  verificado; los 132 hallazgos restantes requieren clasificación y migración
  gradual por elemento y variante.

## Sin cambio de versión — 2026-09-23 · primitivas de botones e insignias UIX

- Los 30 botones manuales detectados en vistas, helper compartido y mount
  delegan ahora en `ui_button_classes()`, conservando acciones, formularios,
  rutas y callbacks.
- Se migraron a `ui_badge_classes()` los chips manuales de tipo/contador,
  antigüedad de etapa, desviación, versión documental, fuente de precio y jefe
  de obra. Las escalas configurables de catálogos se mantienen como dato de
  dominio.
- Auditoría: botones 30 -> 0; insignias manuales 59 -> 48; total actual 1745
  (238 campos, 0 botones, 48 insignias, 0 seleccionados, 1459 paletas). Sin
  cambio ni traslado de baseline.
- Verificado: lint PHP focalizado, guardas globales de insignias y botones,
  guarda JS/Alpine de fragmentos y `git diff --check`. Smoke autenticado/browser
  pendiente de entorno CRM.

## Sin cambio de versión — 2026-09-23 · estados seleccionados UIX

- Pipeline Kanban/tabla adopta `ui-selectable--toggle` y `aria-pressed`; los
  enlaces de dirección de factura y versión actual usan el contrato `segment`
  o `row` con `aria-current`.
- Los botones de pasos del presupuesto expresan el paso actual con
  `aria-pressed`; la acción de contrato de preventa usa el botón oficial y
  mantiene su descripción de estado en `aria-label`/`title`.
- Auditoría de `crm_gestion_obras`: 1882 -> 1873, estados seleccionados 6 -> 0.
  Sin cambio en líneas base. Se preservaron los cinco archivos que ya estaban
  modificados antes de este corte.

## Sin cambio de versión — 2026-09-21 · sidebar con todas las pantallas, sin mosaicos

- A petición del usuario, `mounts/sidebar_link.php` lista TODAS las pantallas
  del módulo (29) agrupadas bajo un rótulo de texto por sección; ya no enlaza a
  mosaicos ni a la portada. El icono del carril abre la primera (Seguimientos).
- `go_hub_back()` ya no pinta «← Volver a <mosaico>/CORECONS» en las pantallas.
- `obras_inicio` pasa a `"menu": false`. Las vistas de mosaico siguen siendo
  enrutables (URLs antiguas), pero nada las enlaza.

## Sin cambio de versión — 2026-09-21 · secciones fijadas en el sidebar

- `mounts/sidebar_link.php` pinta ahora la portada «CORECONS Construcción» y
  debajo un enlace fijo por cada sección (las mismas de `go_secciones()` que la
  portada), filtradas por el permiso `ver` de cada una. Si falla la carga de los
  includes, el mount no rompe el sidebar del CRM (try/catch).
- Resaltado de la sección activa, también desde sus pantallas internas
  (Tarifas → «Compras y proveedores»), recalculado tras cada navegación htmx.

## Sin cambio de versión — 2026-09-21 · portada con un mosaico por sección

- Vista nueva `obras_inicio` (`views/inicio.php`, «CORECONS · Inicio»): un mosaico
  por cada sección del módulo (Seguimiento comercial, Presupuestos, Obras y
  proyectos, Control financiero, RRHH y partes, Compras y proveedores, Postventa
  y garantías, IA y Analítica, Configuración), con su dato vivo. Cada tarjeta se
  filtra con el permiso `ver` de su sección. Definición en `go_secciones()`
  (`includes/hubs.php`).
- El enlace del carril/sidebar abre ahora la portada en vez de «Seguimiento
  comercial»: desde ella se llega a todo el módulo aunque el sidebar del core no
  liste las secciones.
- Las 9 secciones muestran «← Volver a CORECONS» (vía `go_hub_back()`); las
  pantallas internas siguen volviendo a su mosaico.

## Sin cambio de versión — 2026-09-21 · carril lateral (`mounts/sidebar_link.php`)

- `ReferenceError: setSidebarGroup is not defined` al pulsar el icono del módulo
  (y de otros, p. ej. taller_reparaciones) en el carril lateral. La llamada la
  emite el **shell del core** (`@click="setSidebarGroup('module:<slug>')"`), cuyo
  script no llega a ejecutarse. El monolito restaurado no traía la red de
  seguridad que sí lleva `gob_base`; se incorpora al mount `sidebar.main`:
  define `setSidebarGroup`/`isSidebarGroup` solo si faltan, pinta `is-active` y
  navega al hub disparando el enlace `a[data-module-root="crm_gestion_obras"]`.
  Se aparta sola en cuanto el core aporte sus funciones.
- El enlace del sidebar publicaba `router.php?view=…` en la barra de direcciones
  (F5 cargaba el fragmento suelto, sin shell): ahora `href` y `hx-push-url`
  apuntan a `admin.php?view=obras_hub_comercial`.

## Sin cambio de versión — 2026-09-21 · barrido completo y correcciones

Prueba exhaustiva del módulo en **SQLite y en MySQL real** (MariaDB 10.11 con
`EMULATE_PREPARES=false` y `sql_mode` estricto, la configuración de producción),
incluyendo ciclo de instalación, las 43 vistas con filtros/orden/paginación/
pestañas/regiones parciales, las 181 acciones con y sin datos, el guard caso a
caso, los 38 endpoints de salida en 3 formatos, mounts, hooks, portal y jobs.

**Corregido**

- **El Excel no era un Excel.** Los 30 exports servían una tabla HTML con
  extensión `.xls` y, además, con el BOM UTF-8 por delante — la combinación que
  impide que Excel reconozca el formato: el usuario abría el fichero y veía
  `<table border="1">…` dentro de la celda A1. Ahora `go_export_emit()` genera un
  **XLSX real (OOXML)** con `go_xlsx_emit()` / `go_zip_build()`: sin dependencias
  (el contenedor ZIP se construye a mano con zlib, no hay ZipArchive ni
  PhpSpreadsheet), cabecera en negrita e inmovilizada y anchos de columna
  calculados. `xls` y `excel` siguen valiendo como alias, así que ningún enlace
  se rompe. Verificado abriendo los 30 ficheros con un lector independiente
  (`zipfile` + parseo del XML de cada parte), no dando por buena la descarga.
- **Los importes ahora suman en Excel.** Las cifras en formato es-ES
  («1.500,00 €», «12,50%») viajaban como texto. `go_xlsx_numero()` las reconoce y
  las escribe como número con su formato; el patrón es deliberadamente estrecho,
  de modo que códigos (`PRE-2026-0001`), fechas, NIF y teléfonos siguen yendo
  como texto.
- **`go_diag` se saltaba el guard.** Llamaba a
  `crm_gestion_obras_action_bootstrap()` dentro de un paso del diagnóstico y solo
  **reportaba** su veredicto sin actuar sobre él: el endpoint respondía sin
  sesión, sin permiso, con el módulo deshabilitado y con cualquier método,
  publicando la ruta absoluta del servidor y el inventario de ficheros del core,
  y ejecutando su INSERT de prueba. Ahora el guard va primero y es vinculante, y
  pide permiso de **edición** (escribe) en vez de solo lectura.
- **Los cuatro `gop_*()` de `public/portal.php`** se declaraban sin
  `function_exists()`, a diferencia del resto del módulo: una segunda inclusión
  del endpoint en la misma petición era un fatal. Protegidas.
- **Los importadores descartaban líneas en silencio.** `cat_import` y
  `banco_import` ahora informan de cuántas líneas no reconocieron, para que una
  importación a medias no pase por completa.

**Comprobado sin hallazgos**

- Ciclo `install` → `install` (idempotente) → `seed` → `uninstall` → `reinstall`,
  en SQLite y en MySQL: 48 tablas, 0 errores, 0 tablas huérfanas al desinstalar.
- 43/43 vistas sin un solo aviso de PHP en los dos motores, también con filtros,
  búsqueda, orden, paginación, `partial=table` y las 20 pestañas de las vistas de
  detalle. En MySQL con prepares nativas, que es donde estallaba el `:id`
  repetido corregido antes.
- 181/181 acciones sin errores en los dos motores, con carga útil vacía y real.
- Guard: las 181 acciones devuelven 405 con el método equivocado, 403 sin permiso
  y 401 sin sesión; y rechazan el POST de otro origen.
- 38 endpoints de salida × 3 formatos = 114 descargas, todas con contenido.
- Flujo end-to-end de 50+ acciones encadenadas (lead → obra → certificación →
  factura → cobro → garantías → postventa → cierre → jobs diarios), sin fallos en
  SQLite y en MySQL.
- Portal público: acceso correcto con email + código, rechazo de código erróneo,
  de email desconocido, del atajo por `client_id` y de la petición cross-origin.
- 71 bloques de JavaScript renderizados, todos con sintaxis válida.


## Sin cambio de versión — 2026-09-21 · navegación por mosaicos

El menú lateral soltaba **27 entradas planas** del módulo. Ahora muestra **9**: seis
mosaicos por objetivo y tres pantallas únicas (Obras y proyectos, IA y Analítica,
Configuración). Cada mosaico es una rejilla de tarjetas con icono, descripción y un
**dato vivo** (p. ej. «1 en borrador · 1 enviado · 2 aceptados»).

- **Nuevo `includes/hubs.php`**, fuente única de la agrupación: `go_hubs()`,
  `go_hub_stats()`, `go_puede_ver()`, `go_hub_de_vista()`, `go_hub_back()` y
  `go_hub_render()`. La tabla completa de mosaicos está en el README.
- **6 vistas nuevas** (`obras_hub_comercial`, `obras_hub_presupuestos`,
  `obras_hub_finanzas`, `obras_hub_rrhh`, `obras_hub_compras`,
  `obras_hub_postventa`), de solo lectura: **no tienen ninguna acción asociada**, así
  que no pueden alterar ningún flujo. Permiso `ver`.
- **Las 24 pantallas agrupadas pasan a `"menu": false`** y nada más: conservan id,
  fichero, acciones y permisos, y siguen siendo enrutables por su URL de siempre, con
  todos sus enlaces cruzados intactos.
- **Breadcrumb «← Volver a <mosaico>» automático**: `go_page_header()` lo deduce del
  mosaico al que pertenece la vista actual cuando el llamante no pasa un `backUrl`
  propio. Ni una sola de las 23 vistas afectadas ha tenido que tocarse; `pipeline.php`
  sí, porque pinta el hero del core directamente en vez de pasar por el helper.
- **Tarjetas por permiso**: una tarjeta cuya vista no puede ver el grupo del usuario
  no se pinta; si no puede ver ninguna, el mosaico lo dice en vez de quedarse vacío.
- Las tarjetas usan el patrón de navegación obligatorio del ecosistema (`href`
  navegable + `hx-get` sobre `#main-content` + `hx-push-url`): con solo `href`, el
  `hx-boost` del shell del core saca al usuario al Dashboard.
- El mount `sidebar.main` apuntaba a `obras_pipeline`, que ya no está en el menú:
  ahora abre el mosaico de Seguimiento comercial (y su permiso se actualiza en
  consecuencia).
- Degradación comprobada: con una BD **sin las tablas del módulo**, los seis mosaicos
  siguen pintando sus 24 tarjetas, solo que sin cifras.





## Sin cambio de versión — 2026-09-21 · revisión de código y corrección de fallos

Barrido completo del módulo (237 PHP, 37 vistas, 191 acciones, 6 mounts, 2 hooks,
2 endpoints públicos) con harness propio: instalación + seed en SQLite, render de
todas las vistas, ejecución de todas las acciones (con y sin datos) y un escenario
end-to-end lead → oportunidad → presupuesto → aceptación → obra → partes/fichajes →
certificación → factura → cobro → entrega → garantías LOE → postventa → cierre.

**Fallos que rompían funciones en producción**

- **10 pares `(vista, acción)` inexistentes en el manifest.** El core resuelve cada
  acción por el PAR, no solo por el id: si el formulario postea desde una vista bajo
  la que la acción no está declarada, la acción NO se ejecuta, el core re-renderiza y
  el usuario ve «no pasa nada» (a veces con un toast de éxito engañoso). Afectaba a
  los tres formularios de alta del módulo —`fac_save` desde `obras_factura_form`,
  `pre_save` desde `obras_presupuesto_form`, `obra_save` desde `obras_proyecto_form`—
  y a `pre_enviar`, `pre_duplicar` y **`pre_aceptar`** (el botón que convierte el
  presupuesto en obra) desde `obras_presupuesto_detalle`, más `epi_save`/`epi_delete`
  desde `obras_prl` y `prl_save`/`prl_delete` desde `obras_trabajador_detalle`.
  Corregido con entradas duplicadas en el manifest (mismo id y fichero, distinta
  `view` y `permission`) **y** ampliando el array de permisos del guard de cada
  acción, que si no reproduce el mismo síntoma. `obras_presupuesto_detalle` gana los
  permisos `enviar`, `duplicar` y `aceptar`.
- **Placeholder con nombre repetido en `views/proyecto_detalle.php`.** La consulta de
  contadores usaba `:id` cuatro veces. SQLite lo admite (por eso no salta en el
  preview), pero MySQL con prepares nativas —lo habitual en producción— responde
  `SQLSTATE[HY093]` → excepción no capturada → **500 al abrir cualquier obra**.
  Reescrita con posicionales `?` repetidos, portable en los dos drivers.
- **`$pdo` no se hereda en las acciones.** El core incluye cada `actions/*.php` en su
  propio ámbito; 170 de las 191 acciones usaban `$pdo` a secas y reventaban con
  «Call to a member function prepare() on null». Añadido
  `$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);` tras el guard (idempotente). Entre las
  afectadas, `pre_aceptar`, `fin_simular`, `coste_recalcular`, `ia_recalcular` y
  `pre_memoria`, que además lo pasaban como argumento tipado a los motores.
- **`require` duro de un fichero del core** en `lead_delete` y `cliente_delete`
  (`src/Notifications/core_activity_notifications.php`): un core sin ese fichero
  convertía el borrado en un fatal. Ahora se carga solo si existe y la llamada a
  `core_notif_delete_entity_notifications()` va bajo `function_exists()`, como el
  resto del módulo.
- **`go_etapas` no se borraba al desinstalar** (estaba en los dos `install` pero en
  ninguno de los dos `uninstall`): quedaba huérfana y ensuciaba la reinstalación.

**Robustez y portabilidad**

- **Zona horaria explícita** (`go_tz_init()`, ajuste `go_timezone`, por defecto
  `Europe/Madrid`). El servidor tiene `date.timezone = UTC`: entre medianoche y las
  02:00 españolas PHP iba un día por detrás del reloj del motor de BD, así que un
  documento creado el día 27 podía registrarse como del 28. `go_sql_now/today/
  date_add_days/datetime_add_days/date_add_months` devuelven ahora literales
  calculados en PHP en vez de delegar en `NOW()`/`CURDATE()`/`datetime('now')`.
- **Errores silenciosos de HTMX.** Un 403/404/500 en un `hx-post` no pintaba nada y el
  usuario creía haber guardado. `go_shared_js()` añade `htmx:responseError` y
  `htmx:sendError` → toast con el mensaje real del servidor.
- **Alpine en los swaps de HTMX:** `Alpine.destroyTree()` sobre los `[x-data]` del
  target en `htmx:beforeSwap`, para evitar el «Cannot read properties of undefined
  (reading 'after')» que aborta el resto del procesado del intercambio.
- **Anti-patrón «cerrar el modal en el clic del submit»** retirado de los 8 botones
  que lo tenían (banco de precios, catálogo, plantillas, detalle de presupuesto):
  Alpine desmontaba el modal en el mismo clic en que HTMX serializaba el formulario.
  El modal se cierra igual, porque esos formularios re-renderizan `#main-content`.
- `fputcsv()` con `$escape` explícito: PHP 8.4 lo marca como obsoleto y el aviso se
  colaba en la respuesta de los 32 exports CSV.

**Seguridad · portal público del cliente (`obras/portal`)**

- El portal entraba **sin contraseña** y su pantalla de acceso listaba en un
  desplegable el email y el nombre de **todos** los clientes: cualquiera con la URL
  podía entrar como cualquier cliente, ver sus presupuestos, facturas y documentos y
  pulsar «Aceptar presupuesto» (lo que crea una obra y sus pedidos). Ahora se pide
  **email + código de acceso** por cliente:
  - `go_portal_codigo()` deriva un código de 8 caracteres por HMAC del secreto del
    módulo (`go_portal_secret`, autogenerado) y el id del cliente — sin tabla nueva ni
    migración. Alfabeto sin `0/O/1/I` para poder dictarlo. Rotar el secreto invalida
    todos los códigos.
  - El código se ve y se copia desde la ficha 360° del cliente y desde el panel del
    módulo en el perfil de cliente del core.
  - Mismo mensaje para email inexistente y código erróneo (el portal no sirve para
    averiguar qué correos son clientes), comparación en tiempo constante, y freno de
    intentos (8/minuto por IP con el helper del core, 10 por sesión).
  - El acceso demo antiguo sigue disponible, pero **desactivado por defecto**: casilla
    «Modo demostración» en Configuración → Parámetros (ajuste `go_portal_demo`).

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 339 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **336** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`go_btn`, `go_input_cls`, `go_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 258 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **271** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- `hooks/dashboard_hook.php` devuelve ahora el callable que exige el core (`(array $stats, array $activeWidgetIds, array $widgetCatalog): void`) con anclaje `dashboard_widgets`, como la referencia `modulo-prueba`; si el widget `obras_kpis` ya está activo por su mount no se repite.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/portal.php`, `public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

Hitos y cambios del módulo. La continuidad inmediata, si la hay, va en
`BITACORA.md`; el estado técnico estable, en `README.md`.

## 1.0.1 — jul-2026

- El manifiesto declara las acciones de leads contra `obras_pipeline`, su vista vigente, y los guards usan los mismos permisos.
- Hooks e integraciones se ajustan al contrato declarativo del runtime para que el módulo sea promocionable por ZIP.

## 1.0.0 — jul-2026

### 10-07-2026 · clients.nif/zona faltaban en producción (Warning en cliente_detalle)
- La tabla core `clients` de producción no tiene las columnas `nif`/`zona` que
  el módulo asume (en el preview las añade db.php con di_ensure_columns, que no
  corre en producción): Warning "Undefined array key nif" en la cabecera del
  360° y SQL potencialmente roto en búsqueda (`c.nif LIKE`) y guardado
  (`UPDATE clients SET … nif=?`).
- Nuevo `go_clients_ensure_columns()` en `includes/helpers.php`: ALTER TABLE
  idempotente (MySQL y SQLite) que añade `nif`/`zona` si faltan; se llama en
  clientes.php, cliente_detalle.php, cliente_save.php y cliente_export.php.
  Además el acceso de la cabecera usa `?? ''` por si el usuario de BD no
  tuviera permisos de ALTER.

### 10-07-2026 · goPost con ajax=1 — las acciones fetch fallaban en producción
- Síntoma: `goPost error … HTTP 200 — respuesta no JSON: <div data-module-root…`
  (p. ej. preventa_save): la acción corría bien pero el core de producción solo
  emite JSON con `ajax=1` en la URL (contrato de email_studio); sin él devuelve
  la vista re-renderizada con el flash. El router del preview decide por el
  header Accept, por eso no se reproducía localmente.
- `goPost()` añade `ajax=1` a todas las URLs de acción, y como red de seguridad
  si aun así llega HTML con `go-flash` extrae `{ok,msg}` del toast en vez de
  fallar. Añadido `&ajax=1` también a los fetch directos: `opp_move`
  (pipeline), `fin_simular` (finanzas) y `pre_comparar` (presupuesto_detalle).
- Pendiente de core (ya conocido): `handleSidebarRevalidate has already been
  declared` en popstate/restauración de historial — script del layout del core
  re-inyectado por htmx; no arreglable desde el módulo.

### 10-07-2026 · Pipeline: kanban horizontal, iconos y tarea real del core
- `etapa_save`: el campo Orden es ahora una POSICIÓN humana (1 = primera
  columna) — al guardar se recoloca la etapa y se renumeran TODAS las activas
  a 1..N. Antes las etapas de serie se sembraban con orden 0..4, así que
  "orden 3" no caía en la 3ª columna (las dos primeras valían 0 y 1). Editar
  sin tocar el orden conserva la posición; alta sin orden va al final. El
  sembrado de `go_etapas_ensure()` pasa a 1..5.
- Kanban del pipeline en horizontal con estilos inline (el Tailwind compilado
  del core no incluye `grid-flow-col`/`auto-cols-[…]` y las columnas se
  apilaban en vertical); título de etapa completo con salto de línea (sin
  `truncate`) y cabecera en dos filas: título+contador arriba, suma € a la
  izquierda e iconos editar/eliminar a la derecha (siempre visibles).
- Buscadores del módulo (12 vistas): `padding-left` inline en los inputs con
  icono — `pl-10`/`pl-8` no existen en el CSS compilado del core y la lupa
  tapaba el texto.
- `go_shared_js()`: `goIcons()` re-ejecuta `lucide.createIcons()` en carga y
  tras cada `htmx:afterSwap` (el shell del core solo convierte iconos en la
  carga inicial; tras un swap la columna Acciones quedaba vacía).
- `opp_tarea` crea ahora una tarea REAL en el módulo de tareas del core
  (capacidad `crm_core.tasks`, añadida a `consumes` del manifest) además del
  apunte en el timeline. Nuevo helper `go_core_task_create()` en
  `includes/helpers.php`: detecta en runtime la tabla del core (candidatas
  `tasks`/`crm_tasks`/`core_tasks`/`client_tasks`/`tareas`/`crm_tareas`,
  MySQL y SQLite) y mapea solo columnas existentes (título, descripción,
  vencimiento, asignado, cliente), dejando status/priority a los DEFAULT del
  core; si no hay tabla (preview) hace fallback al timeline y el toast lo
  indica. ⚠️ Verificado con tabla simulada en SQLite: falta confirmar en
  producción el nombre real de la tabla del core y añadirlo a la lista si no
  está entre las candidatas.

### 10-07-2026 · Fix del 500 en producción al ejecutar cualquier acción
- Eliminado de `includes/helpers.php` un guard automático redundante
  (`go_action_bootstrap()` a nivel de include) que solo se activaba con la ruta
  de producción (`/modules/crm_gestion_obras/actions/…`) y fatales: llamaba
  `auth_get_current_user()` sin `$pdo` y `new GestorModulos` sin namespace →
  `ArgumentCountError`/`Class not found` fuera del try/catch de la acción →
  página 500 HTML del core (síntoma: `goPost error … HTTP 500` al guardar
  oportunidad, y en general en cualquier acción). La protección real ya la da
  `actions/_guard.php` en las 178 acciones.
- `includes/permissions.php` reescrito con el contrato real del core:
  `auth_get_current_user($pdo)`, `\App\Modulos\GestorModulos($pdo, $basePath)`
  y `tienePermiso(slug, permiso, group_id)`; los helpers de usuario ya no
  pueden lanzar.
- Verificado con harness «con forma de producción» (copia del módulo bajo
  `modules/` + core simulado con firmas reales + MariaDB): 178/178 acciones y
  37/37 vistas sin fatales; `opp_save` guarda `ok:true` en MySQL real.
  Regresión preview SQLite: 37/37 vistas OK.

### 09-07-2026 · Adecuación a la documentación nueva de módulos
- `manifest.json`: declarado `consumes` real (`crm_core.clients`,
  `crm_core.ai.context`) según `modules/CORE_CAPABILITIES.md`.
- `public/portal.php`: la URL pública se obtiene con `app_public_url('obras/portal')`
  (antes hardcodeada), cumpliendo la regla de alias canónico del playbook.
- `public/status.php`: recuento de tablas portable SQLite/MySQL (antes
  `sqlite_master` a pelo → en MySQL caía al catch y reportaba "no instalado").
- `README.md`: recuentos reales (37 vistas · 178 acciones · 47 tablas) y
  secciones nuevas exigidas por las guías: capacidades consumidas y no
  catalogadas (hook `dashboard_widgets`), justificación de dominios propios vs.
  core, contratos de las acciones IA (`ia_recalcular`, `ia_informe`), política
  de correo (no usa `crm_core.mail_runtime`) y política de autenticación de los
  endpoints públicos.
- Añadido este `CHANGELOG.md` (estructura documental README/CHANGELOG/BITACORA
  recomendada en `modules/README.md`).

### 09-07-2026 · Endurecimiento producción (MySQL real)
- Portabilidad total de fechas/concatenación SQLite↔MySQL vía helpers
  `go_sql_*` de `includes/helpers.php`; verificadas 37 vistas + 178 acciones
  contra MariaDB real.
- `install.mysql.sql`: tipos TEXT→VARCHAR en claves y columnas con DEFAULT.
- `hx-boost="false"` en todos los enlaces/forms `target="_blank"` de documentos
  standalone (PDF/informes) para que HTMX no los inyecte en la SPA.
- Datos maestros `go_categorias` (8 oficios de convenio) sembrados en ambos
  install SQL (antes solo en el seed de preview → selects vacíos en producción).

### 07-07-2026 · Módulo completo
- 9 dominios funcionales, motor de precios con cascada de fuentes reales,
  flujo estrella lead→presupuesto→obra→certificación→factura verificado
  end-to-end, portal público del cliente y seed demo completa.
