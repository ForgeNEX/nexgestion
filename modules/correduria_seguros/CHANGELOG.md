# Changelog · correduria_seguros

## Sin cambio de versión — 2026-09-23 · CoreKpiCard dinámicas en Informes

- Las cinco métricas disponibles en Cancelación, Pipeline y Cumplimiento ahora
  declaran identidad estable y tono semántico en el productor y se renderizan
  con CoreKpiCard; Cancelación/RGPD expresan riesgo, vencimientos próximos
  `warning`, y previsiones/tasa histórica permanecen neutrales.
- Se preservan cantidad dinámica de tarjetas, informe/periodo activo y el resto
  de gráficas, tabla, exportación y programación. Contrato de UI, runtime
  CoreSelect y lint pasan. `views/` ya no contiene llamadas `cs_kpis()`.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Comunicaciones

- Las cuatro métricas adoptan CoreKpiCard. Canal principal conserva su
  proporción y solo navega al filtro de canal cuando existe una clave; sin
  datos, muestra estado informativo sin enlace.
- Se preservan periodo/filtros, el estado local `nuevo`, destino
  `#cs-comm-region`/`outerHTML` y fallback completo. Contrato UI y lint pasan;
  no hay runtime dedicado a esta vista. Queda 1 llamada `cs_kpis()` en Informes.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Portal Gestión

- Las cuatro métricas adoptan CoreKpiCard. La adopción conserva activos sobre
  clientes elegibles con email como `hint`, sin atribuirle objetivo o tendencia
  no definidos; sólo accesos activos e invitaciones pendientes conservan
  drill-down.
- Se preservan ámbito de agente, target/swap `#cs-por-region`/`outerHTML`,
  fallbacks completos, filtros, acciones, modal CorePines y copia segura.
  Contrato, runtime y lint pasan. Quedan 2 llamadas `cs_kpis()` en 2 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Tickets

- Las cinco métricas adoptan CoreKpiCard. La media usa el SLA configurable de
  primera respuesta (4 h por defecto) como `hint`; su tono compara el promedio
  medido con dicho umbral, y queda neutral sin muestra.
- Se conservan ámbito por agente, cuatro filtros/drill-downs, target/swap
  `#cs-tik-region`/`outerHTML` y fallback HTML completo. Contrato UI, runtime
  CoreSelect y lint pasan. Quedan 3 llamadas `cs_kpis()` en 3 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Renovaciones

- Las seis métricas adoptan CoreKpiCard. El ratio anual conserva el contexto de
  renovadas frente a gestiones cerradas como `hint`, sin tendencia ni enlace
  inventados; las ventanas de vencimiento menor a 7 y de 8–30 días declaran
  `danger` y `warning` respectivamente.
- Se mantienen scope por agente, filtros, cinco drill-downs con `#cs-ren-region`
  y `outerHTML`, además de fallback HTML completo. Contrato UI, runtime
  CoreSelect/CoreChoice y lint pasan. Quedan 4 llamadas `cs_kpis()` en 4 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Comisiones y Cumplimiento

- Las cinco métricas de Comisiones y los dos grupos de Cumplimiento adoptan
  CoreKpiCard. Periodo, importes, recuentos, contexto RGPD y tonos semánticos
  se mantienen; cobertura y tasas se presentan como valor/hint, sin tendencias
  inventadas.
- Se preservan los filtros, destinos HTMX separados (`#cs-com-region`,
  `#cs-cum-region`, `#cs-rgpd-region`), `outerHTML` y fallbacks completos.
  Contratos focales, render/contrato CoreKpiCard, auditoría y lint pasan;
  Graphify se actualizó. Quedan 5 llamadas `cs_kpis()` en 5 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Facturación

- Las cinco métricas financieras adoptan CoreKpiCard. Se preservan el periodo
  mensual, moneda y contexto: vencidas añade su número de facturas y las
  fraccionadas declaran que ya se incluyen en el pendiente. Tono semántico solo
  marca por cobrar/vencida/cobrada.
- Se mantienen ámbito de agente, filtros, target/swap y fallback. Contrato UI,
  runtime CoreSelect, CoreKpiCard y lint pasan. Quedan 8 llamadas `cs_kpis()` en
  7 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Cotizaciones

- Las cuatro métricas adoptan el partial oficial. La tasa conserva su contexto
  de aceptadas frente a cerradas como `hint` informativo, sin flecha/tendencia
  ni navegación inventadas.
- Se preservan los tres filtros HTMX y fallback HTML completo, CoreDatepicker,
  rango `fd`/`fh`, permisos y exportación. Contrato estático/runtime, CoreKpiCard
  y lint pasan. Quedan 9 llamadas `cs_kpis()` en 8 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Siniestros

- Las cinco métricas del listado adoptan el partial oficial. Pendientes de
  documentación/peritación declara `warning`, resueltos `success`; los conteos
  y el importe estimado reclamado permanecen neutrales, sin inferir un umbral.
- El ámbito por agente, suma/formato monetario, filtros, target/swap
  `outerHTML` y fallback completo se conservan. Contrato focal, CoreKpiCard,
  PHP lint y diff-check pasan. Quedan 10 llamadas `cs_kpis()` en 9 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Tareas y Campañas

- Las cuatro métricas de Tareas y las cinco de Campañas adoptan el partial
  oficial. Vencidas/para hoy/completadas expresan `danger`/`warning`/`success`;
  tasas de apertura y clic permanecen informativas y neutrales.
- Se conservan ámbito y consultas de dominio, filtros, `#cs-tareas-region` /
  `#cs-cam-region`, swap `outerHTML` y fallback completo sin `partial=table`.
  Contrato focal, CoreKpiCard, runtimes existentes de Tareas y lint pasan.
  Quedan 11 llamadas `cs_kpis()` en 10 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Pólizas y Documentos

- Las cuatro métricas de Pólizas y las cinco de Documentos adoptan el partial
  oficial. El vencimiento próximo declara `warning`, el documento caducado
  `danger` y el resto usa `neutral`; cálculos y filtros permanecen en el módulo.
- Se mantienen parámetros/listas, target y swap `outerHTML`; `href` omite
  `partial=table` para el fallback completo. Contratos UI existentes, runtimes
  CoreSelect/CoreFilePond, render CoreKpiCard, lint y diff-check pasan. Quedan
  13 llamadas `cs_kpis()` en 12 vistas.

## Sin cambio de versión — 2026-09-23 · CoreKpiCard en Clientes

- Las cuatro métricas de `views/clientes.php` componen el partial oficial
  `core_kpi_card.php` con tono neutral. Los filtros HTMX conservan sus claves,
  valores, target `#cs-cli-region` y swap `outerHTML`; el enlace `href` elimina
  solo `partial=table` para mantener un fallback HTML navegable.
- Test contractual focal, render/contrato CoreKpiCard, PHP lint y diff-check
  pasan. El helper `cs_kpis()` aparecía en 16 callsites de 15 vistas antes de
  esta migración.

## Sin cambio de versión — 2026-09-23 · Theme V2 y CorePines en Detalle de Cotización

- `cotizacion_detalle.php` adopta tokens de tema/acentos semánticos y Modal
  CorePines para la conversión; deep link, `x-model`, opción seleccionada,
  payloads, permisos, PDF y HTMX se mantienen.
- Se alinea la fila modal de `CONTRATO_CORE_PINES.md` con el runtime: el backdrop
  no cierra; Escape cierra salvo opt-out. Contratos estático y runtime, guardas
  modales, lint y auditoría pasan: 739 → 703, baseline intacta.

## Sin cambio de versión — 2026-09-23 · Theme V2 en Importación/Exportación

- `views/importacion.php` elimina la paleta de superficies y estados físicos;
  cifras y avisos usan acentos semánticos, mientras las categorías del catálogo
  mantienen `cs_badge()`. CoreFilePond, payloads, permisos, descargas y HTMX no
  cambian.
- Contrato estático, runtime JSDOM, PHP/JS lint y auditoría pasan: 777 → 739,
  baseline intacta.

## Sin cambio de versión — 2026-09-23 · Theme V2 en Detalle de Ticket

- `views/ticket_detalle.php` elimina la paleta física de superficies y acentos;
  SLA, burbujas internas/externas, resolución y cambios de auditoría declaran
  roles semánticos. La prueba contractual impide reintroducir clases de paleta.
- Se preservan estado/prioridad, permisos, campos, CoreSelect, endpoints,
  payloads y swaps. Contrato, runtime JSDOM, PHP lint y auditoría pasan;
  inventario acumulado 826 → 777, baseline intacta.

## Sin cambio de versión — 2026-09-23 · Theme V2 en Editor de Campañas

- `views/campana_form.php` reemplaza la paleta fija en superficies, estados
  seleccionados y preview por tokens de tema; el contador usa `info` y el
  bloqueo de campañas enviadas usa `warning`. Variables de preview conservan
  su escape y ahora resaltan con el token terciario.
- Se mantienen canales, segmentos, estados seleccionados, errores, defaults y
  `old`, Alpine, contador, modo/fecha de envío, acciones y contrato `cam_save`.
  Los controles `sr-only` siguen sin piel `choice`; la selección la representa
  su tarjeta hermana mediante `peer-checked`.
- Test contractual, PHP lint, guardas JS, auditoría y diff-check pasan. La
  auditoría acumulada baja 878 → 826, sin rebaseline.

## Sin cambio de versión — 2026-09-23 · CorePines y Theme V2 en Comunicaciones

- Los cuatro overlays locales migran a roots de Modal CorePines con nombre
  accesible, foco inicial y cierre explícito. Los botones de cabecera y
  “Nueva plantilla” pasan a variantes core; la paleta genérica usa tokens
  Theme V2 y dirección/alertas delegan en roles semánticos.
- Se conservan permisos, formularios, reset de asegurado, editor/preview,
  filtros, endpoints, payloads, handlers y recargas HTMX. El fondo ya no cierra
  formularios al clic accidental, según el contrato CorePines.
- Contrato focal, PHP lint, auditoría y diff-check pasan. Auditoría acumulada
  943 → 878, sin rebaseline; queda 1 campo intencional `sr-only` del switch de
  automatización. Smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-23 · Theme V2 en ficha de factura

- `views/factura_detalle.php` migra superficies, bordes y acentos genéricos a
  tokens Theme V2; los mensajes vencida/fraccionada/pagada/anulada usan
  `data-ds-tone`. El enlace PDF y “Cobrar plazo” consumen `ui_button_classes()`.
- La prueba de contrato fija acciones, payloads, permisos y tonos; PHP lint,
  auditoría y diff-check pasan. Auditoría acumulada 1008 → 943, baseline
  intacta; backdrops y fila de plazo pagado siguen como excepciones visuales
  acotadas. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · tokens Theme V2 en Cumplimiento

- `views/cumplimiento.php` sustituye la paleta fija genérica de superficies,
  bordes, acentos y texto auxiliar por tokens Theme V2. Se conservan warning y
  success del checklist, contraste inverso de la selección y backdrops propios.
  Los contratos de acciones, permisos y HTMX no cambian.
- Pasa contrato focal, PHP lint, auditoría del módulo y `git diff --check`.
  Auditoría acumulada: 1065 → 1008; baseline intacta. Smoke autenticado
  pendiente.

## Sin cambio de versión — 2026-09-23 · insignias neutrales de tipo

- `includes/ui.php::cs_type_chip()` presenta el tipo de seguro con
  `ui_badge_classes('neutral', 'soft', 'sm')`; conserva `cs_insurance_types()`,
  iconos y etiquetas en sus 12 consumidores. `cs_cum_type_chip()` aplica el
  mismo contrato a tipos documentales. `cs_tabs()` compone contadores con
  tonos de selección `special`/`neutral`, manteniendo cápsula `xs`, conteo y
  navegación HTMX. Siniestros delega a la skin del core el color de antigüedad
  por tono neutral/success/warning/danger; Campañas y Tareas hacen lo mismo con
  sus contadores, preservando geometría y valores. Comunicaciones usa
  `cs_badge_tone()` para normalizar chips de canal en el registro y plantillas.
  Importación y detalle de Ticket usan piel neutral oficial para número de línea
  y autor “Asegurado”. `cs_color_classes()` devuelve piel core para badges cuando
  el helper oficial está cargado y conserva dot/text y fallback de preview; la
  ficha de Cliente deja de extraer utilidades Tailwind de la clase badge.
- Tests contractuales focales, runtime JSDOM de Importación, PHP lint y
  diff-check pasan. Auditoría estricta sigue en 1065 (cuenta el fallback local),
  sin rebaseline; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreSelect dinámico en cambio de estado

- El motivo de cancelación que `poliza_detalle.php` inserta en `csConfirm()`
  ahora compone `data-core-select` y `ui_field_classes('select', 'sm')`.
  `csConfirm()` monta CoreSelect sobre el overlay recién creado. Se conservan
  catálogo, default `precio`, evento `change`, fallback `otro`, permiso y POST.
- El contrato verifica `CoreSelect.mount()` real en JSDOM y el cambio de motivo;
  lint/diff-check pasan. Auditoría 1101 → 1099, sin rebaseline; el parser no
  contabiliza la caja generada como JS. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreChoice y acciones en detalle de cotización

- La opción `convert_option` usa `choice` y mantiene `x-model`/estado de tarjeta.
  Envío, conversión, PDF, duplicado, rechazo y creación de póliza ahora usan
  primitivas `primary`/`secondary`/`danger`; edit y cierre conservan `cs_btn`/
  primitivas existentes.
- Contrato estático y runtime JSDOM verifican permisos declarados, endpoints,
  payloads y navegación. PHP lint y diff-check pasan; auditoría acumulada 1105
  → 1101 sin rebaseline. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · botones core en `csConfirm()`

- El helper compartido serializa `secondary/sm`, `primary/sm` y `danger/sm`
  desde PHP al script fragmentario. Cancelar usa secondary; `danger=false`
  selecciona primary; el resto usa danger. Mensaje, `okLabel`, callback y cierre
  por cancelación/backdrop se conservan.
- Contrato PHP, JSDOM runtime, lint y diff-check pasan. Auditoría acumulada
  1113 → 1105, baseline intacta; botones estrictos: 0. Smoke autenticado
  pendiente.

## Sin cambio de versión — 2026-09-23 · acciones del modal compartido de Tareas

- `includes/mod_tareas.php` aplica `danger/sm` al borrado (preservando el
  ocultado inicial), `secondary/sm` al cierre y `primary/sm` al guardado. El
  permiso `eliminar`, confirmación, `task_delete`/`task_save` y recarga de la
  región parametrizada siguen iguales para Calendario y Tareas.
- Contrato estático, lint y diff-check pasan. Auditoría acumulada 1124 → 1113,
  baseline intacta; los tres hallazgos de este modal desaparecen. Smoke
  autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · navegación Core UI del Calendario

- Los enlaces de mes anterior, “Hoy” y mes siguiente usan la variante
  secundaria `sm` de `ui_button_classes()`; los chevrons conservan semántica de
  icono. Se mantienen `y/m/partial=cal`, `#cs-cal-region` y `outerHTML`.
- Contrato estático, PHP lint y diff-check pasan. Auditoría acumulada 1133 →
  1124, baseline intacta; quedan cuatro hallazgos estrictos de botón en el
  módulo. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · selectable, fechas y botones Core UI

- `views/campana_detalle.php` compone `ui_selectable_classes('chip')` y
  `ui_selected_attribute()` para los filtros de destinatario; `rst`, paginación,
  URLs GET y swap HTMX se mantienen. En `views/documentos.php`, los submits de
  subida, nueva versión y edición usan `ui_button_classes('primary', 'sm')`.
- Cotizaciones mantiene `fd`/`fh` bajo CoreDatepicker automático. Contratos
  estáticos/runtime, PHP lint y auditoría estricta pasan; acumulado 1141 → 1133,
  baseline intacta (12 campos, 7 botones, 41 insignias, 0 seleccionados,
  1073 paletas). Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreDatepicker/campos en Cotizaciones

- Los límites `fd`/`fh` de `views/cotizaciones.php` usan la primitive
  `text/sm/auto`; CoreDatepicker los auto-monta por su tipo nativo date y toma
  el placeholder contextual. Se mantienen names, ISO, `change`, `#cs-cot-region`,
  chips, filtros compartidos y exportación.
- Pasan contrato estático, runtime JSDOM (auto-mount y `FormData`), CoreForm,
  guardas JS/UI y diff-check. Auditoría acumulada 1147 → 1143 (12 campos, 9
  botones, 41 insignias, 2 seleccionados, 1079 paletas), baseline intacta;
  vista sin hallazgos estrictos de campo. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreSelect y selectable en Agentes

- `views/agentes.php` monta CoreSelect en los cinco selects cortos y
  sincroniza selects con `x-model` al abrir alta/edición. Periodo y NIF usan
  primitivas de campo; tarjetas/tabla usan selectable segment/`aria-current`.
  Alta, guardado, PDF y acciones de fila usan botones oficiales y nombres
  accesibles.
- Se preservan filtros, `age_save`/`age_delete`, permisos, payload, exportación
  y HTMX. Contrato estático/runtime, CoreForm, guardas JS y primitivas pasan.
  Auditoría acumulada 1160 → 1147 (14 campos, 9 botones, 41 insignias, 2
  seleccionados, 1081 paletas), baseline intacta; vista sin hallazgos estrictos.
  Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Primitivas y CoreSelect en Ajustes

- `views/ajustes.php` enlaza etiquetas de configuración, viste campos y
  acciones con primitivas oficiales, y monta CoreSelect en booleanos/rol
  (native) y agente (PineUI desde 12 opciones). El toggle de módulos adopta
  `ui-selectable--toggle` y `aria-pressed`.
- Se conservan acciones, permisos, payloads, confirmaciones y swaps HTMX.
  Pasan contratos estático/runtime, CoreForm, guardas de fragmentos y guardas
  de campo/botón/selección. Auditoría acumulada 1180 → 1160 (16 campos, 10
  botones, 41 insignias, 4 seleccionados, 1089 paletas), baseline intacta;
  smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreFilePond y primitivas en Importación

- `views/importacion.php` adopta `ui_field_classes('choice')`, CoreFilePond
  (CSV/TXT, `storeAsFile`, un archivo, 16 MB) y botones oficiales para las
  cinco acciones detectadas, incluida la previsualización dinámica.
- `imp_preview` sigue recibiendo `entity` + `file` en `FormData`; plantilla,
  confirmación por token, descargas, permisos y recarga HTMX se conservan.
  Pasan contratos estático/runtime, lint y guardas UI; auditoría acumulada
  1201 → 1180 (18 campos, 13 botones, 41 insignias, 5 seleccionados, 1103
  paletas), baseline intacta. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UIX/CoreChoice en Renovaciones

- Los seis selects de filtros/modales montan CoreSelect: riesgo, ventana,
  canal y motivo son nativos; tipo de seguro (15 opciones) y agente usan PineUI
  buscable sobre el select fuente. `outcome` y `cancel_policy` componen
  CoreChoice; Registrar/Guardar/Cerrar gestión usan botones oficiales.
- Se preservan query params y swap HTMX, valores/nombres de formulario,
  acciones `ren_contact`/`ren_status`/`ren_cancel` y permisos. Pasan contrato,
  runtime JSDOM, CoreForm/CoreChoice, guarda JS de módulos, auditorías de campo/
  botón y diff-check. Acumulado 1222 → 1201 (20 campos, 18 botones, 41
  insignias, 5 seleccionados, 1117 paletas), sin rebaseline; la vista queda a
  cero hallazgos estrictos de campo/botón.

## Sin cambio de versión — 2026-09-23 · Campos Core UI en Portal Gestión

- Las dos URL copiables y el enlace que genera el modal adoptan
  `ui_field_classes()` (`text/sm/mono`); se mantienen readonly, selección/copia
  y ubicación inline; su altura pasa al escalón oficial `sm`. Se preservan
  filtros HTMX, acciones `por_*` y permisos. Estado monta CoreSelect nativo y
  “Cerrar” usa botón secundario oficial.
- Pasa contrato estático, PHP lint y auditoría estricta. Acumulado 1235 → 1222
  (23 campos, 21 botones, 41 insignias, 5 seleccionados, 1132 paletas), sin
  rebaseline; `portal_gestion.php` queda a cero hallazgos estrictos de campo y
  botón.

## Sin cambio de versión — 2026-09-23 · UIX en Compañías

- Compañías usa `text/sm` en búsqueda/CIF, `choice` en el checkbox visible,
  botones oficiales para alta/guardado y `ui-selectable`/`aria-current` en
  tarjetas/tabla. CoreSelect mantiene estado `native` y búsqueda PineUI para
  el catálogo largo. Las etiquetas de producto delegan la selección en
  `data-selected`; el input checkbox `sr-only` conserva su semántica.
- Se preservan filtros y exportación, payload `cia_save`, productos, permisos y
  rutas. Contrato estático, runtime JSDOM, lint y diff-check pasan. Auditoría
  acumulada 1252 → 1235, sin rebaseline; queda un campo residual intencional
  (`sr-only`) en la vista. La guarda compartida de insignias ahora excluye
  correctamente controles `ui-selectable` con `data-selected`.

## Sin cambio de versión — 2026-09-23 · CoreSelect en Acciones Masivas de Clientes

- Los selects `cs-cli-bulk-status`/`cs-cli-bulk-agent` usan CoreSelect nativo;
  check-all y checks de fila usan `choice`, y exportar selección usa
  `ui_button_classes('secondary', 'sm')`. Se preservan payload `cli_bulk`, IDs,
  permisos, exportación y HTMX. El reset CoreSelect se verifica en JSDOM.
- Auditoría acumulada 1265 → 1252; vista sin hallazgos estrictos de campo o
  botón, baseline intacta. Contrato, runtime, lint y `git diff --check` pasan.
- `campana_form.php` conserva cuatro controles `sr-only` con superficies
  `peer-checked`, excepción que no se debe convertir en controles de campo
  visibles.

## Sin cambio de versión — 2026-09-23 · Primitivas/CoreSelect en Facturación

- `views/facturacion.php` normaliza cuatro campos y monta CoreSelect en sus
  filtros y método de cobro; `views/factura_detalle.php` normaliza cuatro
  campos y seis botones y usa CoreSelect para método y número de plazos.
- Se preservan filtros GET, fecha/período, payloads `fac_status`/
  `fac_installments`/`fac_installment_pay`, cálculo de cuota, permisos,
  validación y navegación. Auditoría acumulada 1302 → 1265; ambas vistas quedan
  en cero hallazgos estrictos de campo/botón, sin rebaseline.
- Pasan pruebas contractuales estáticas y runtime JSDOM de ambas vistas, lint
  PHP y `git diff --check`; smoke autenticado pendiente. El ratchet general
  reporta `crm_gestion_obras` sin baseline (1281 desvíos), sin cambios aquí.

## Sin cambio de versión — 2026-09-23 · Primitivas en Menú Compartido de Exportación

- `includes/export.php::cs_export_menu()` normaliza los cinco controles a
  `select/text` `sm` y monta CoreSelect nativo en periodo. Trigger de menú y
  formatos CSV/XLS/PDF consumen `ui_button_classes()`.
- Conserva form POST, `target=_blank`, filtros extra escalares/array,
  `period/month/year/from/to`, valores por defecto, visibilidad onchange,
  `format` y función de fecha `cs_export_period()`. Auditoría acumulada 1323 →
  1302 (41 campos, 26 botones, 42 insignias, 7 seleccionados, 1186 paletas),
  baseline intacta; helper sin hallazgos estrictos de campo/botón. Prueba
  contractual aislada y contratos core pasan; diff-check pendiente al cierre.
- Inspección de callers: 14 vistas llaman al helper; `cia_export` y `age_export`
  no consumen los parámetros de periodo que este menú presenta. No se cambió esa
  semántica en este corte; requiere decisión/triage funcional separado.

## Sin cambio de versión — 2026-09-23 · Core UI/CoreSelect en Siniestros

- `views/siniestros.php` normaliza los cuatro hallazgos: dos selects bulk y
  checks maestro/fila. Los seis selects del listado (bulk + filtros) montan
  CoreSelect; agente usa PineUI buscable. El reset de acciones masivas actualiza
  el select fuente y su presentación con `CoreSelect.setValue()`.
- Se preservan filtros/pseudoestado, ámbito por agente, selección/IDs,
  operaciones `sin_bulk`, exportación por selección y HTMX. Auditoría acumulada
  1336 → 1323 (46 campos, 27 botones, 42 insignias, 7 seleccionados y 1201
  paletas), sin rebaseline; cero campo/botón estricto en la vista. Pasan
  contrato, runtime JSDOM, PHP lint, primitivas y `git diff --check`; smoke
  autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Primitivas/CoreSelect en Informes

- `views/informes.php` normaliza cinco controles auditados: fechas de periodo,
  frecuencia/formato del modal de programación y destinatarios. El modal
  dinámico monta CoreSelect al insertarse; periodo, exportación y programación
  usan botones oficiales, con estado seleccionado expresado en `aria-pressed`.
- Se preservan filtros GET, forma POST/exportación, `rep_schedule`, permisos,
  formato y navegación HTMX. Auditoría acumulada 1351 → 1336 (50 campos, 27
  botones, 42 insignias, 7 seleccionados y 1210 paletas), sin rebaseline; la
  vista queda sin hallazgos estrictos de campo/botón. Pasan contrato, runtime
  JSDOM, PHP lint, primitivas y `git diff --check`; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Core UI/CoreSelect en Tickets

- `views/tickets.php` normaliza los seis hallazgos auditados (tres selects bulk,
  dos checks de selección y búsqueda) y adopta CoreSelect en filtros, bulk y
  modal de alta. Cliente/agente/póliza/siniestro usan PineUI. El modal emplea
  `CoreSelect.setOptions()` para filtrar vínculos por asegurado y
  `CoreSelect.reset()` al abrir; el catálogo maestro local conserva la relación
  entidad-cliente y limpia vínculos incompatibles.
- Se preservan query params, chips, FormData `tik_save`, operaciones/IDs de
  `tik_bulk`, permisos, autocompletado, navegación y HTMX. Auditoría acumulada
  1371 → 1351 (55 campos, 28 botones, 42 insignias, 7 seleccionados y 1219
  paletas), sin rebaseline; la vista queda sin hallazgos estrictos de campo y
  botón. Pasan contrato, runtime JSDOM, lint PHP, contratos de primitivas y
  `git diff --check`; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Core UI/CoreSelect en Detalle de Ticket

- `views/ticket_detalle.php` normaliza seis controles a `textarea`, `select`,
  `text` y `choice`; los botones manuales de respuesta, estado, asignación y
  vínculo usan `ui_button_classes()`. Agent, póliza y siniestro montan
  CoreSelect/PineUI buscable; el select de estado conserva el nodo fuente para
  `x-model="st"`.
- Se preservan old/errors/`cs-invalid`, hidden+checkbox `is_internal`,
  transiciones, vínculo por cliente, permisos y cuatro acciones/contratos HTMX.
  Auditoría acumulada 1393 → 1371 (61 campos, 29 botones, 42 insignias, 7
  seleccionados y 1232 paletas), sin rebaseline; cero hallazgos estrictos de
  campo/botón en la vista. Pasan pruebas estática/JSDOM, lint PHP, contratos de
  primitivas y `git diff --check`; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Core UI/CoreSelect en Pólizas

- `views/polizas.php` normaliza sus seis campos detectados: dos selectores de
  acciones masivas, checks de selección por fila/tabla y dos fechas. Los siete
  selects de la vista montan CoreSelect; agentes y compañías usan PineUI
  buscable. Los selects bulk se limpian mediante `CoreSelect.setValue()` para
  sincronizar el valor nativo y la superficie PineUI.
- Se conservan filtros y parámetros, `cs_pol_filters()`, FormData, ámbito por
  agente, permisos bulk/eliminar, operaciones `pol_bulk`, IDs y recargas HTMX.
  Auditoría acumulada 1407 → 1393 (67 campos, 34 botones, 42 insignias, 7
  seleccionados y 1243 paletas), sin rebaseline; la vista queda sin hallazgos
  estrictos de campo. Pasan contrato estático, runtime JSDOM, PHP lint y
  `git diff --check`; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Core UI en Formulario de Siniestro

- `views/siniestro_form.php` migra siete controles a `select/sm` (póliza y
  prioridad), `text/sm` (fecha y tres datos) y `textarea/sm`. La selección de
  póliza adopta CoreSelect/PineUI buscable; prioridad conserva el motor nativo.
  Los botones Cancelar/Abrir/Guardar pasan a `secondary/md` y `primary/md`.
- Se preservan nombres, valores `old`, errores inline/`cs-invalid`, reglas de
  vigencia, permisos, `sin_save`, navegación HTMX y redirección al expediente.
  Auditoría acumulada 1421 → 1407 (73 campos, 34 botones, 42 insignias, 7
  seleccionados y 1251 paletas), sin rebaseline; la vista queda sin hallazgos
  estrictos de campo/botón. Pasa contrato focal, lint PHP y `git diff --check`;
  smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · Contratos UI de Cumplimiento

- Los nueve campos detectados en `views/cumplimiento.php` pasan a las
  primitivas correctas. Todos los selects visibles montan CoreSelect; PineUI
  busca en asegurados/pólizas. Las altas/ediciones rehidratan el estado tras el
  reset del core. El adjunto usa CoreFilePond con el mismo allowlist y tope de
  20 MB aplicado por `cs_file_store()`.
- Acciones de cabecera, fila, bulk y submits pasan a `ui_button_classes()`;
  checks de selección usan `choice`. Se elimina la dropzone/listener drag-drop
  local. Rutas, permisos, nombres, FormData, estados, HTMX y comportamiento de
  firma/consentimiento se preservan.
- Contrato estático, runtime JSDOM y lint pasan. Auditoría UI acumulada
  1468 → 1421 (80 campos, 36 botones, 42 insignias, 7 seleccionados y 1256
  paletas), sin rebaseline. Smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · CoreSelect y CoreFilePond en Documentos

- `views/documentos.php` monta CoreSelect en filtros, acciones masivas, tipo
  documental y seis selects de vínculo generados por el helper. Tipo, cliente,
  póliza y siniestro se hidratan después del reset diferido de CoreSelect.
- Las dos cargas adoptan CoreFilePond con `storeAsFile`, tope 20 MB, formatos
  existentes y previsualización desactivada. Se elimina el drag-and-drop
  delegado duplicado; `core:filepond:addfile` conserva el prefijado del título.
- Se preservan filtros HTMX, nombres/valores, visibilidad hidden+checkbox,
  acciones `doc_upload`, `doc_new_version`, `doc_update` y `doc_bulk`, permisos
  y recargas. Auditoría UI 1502 → 1468 (89 campos, 39 botones, 42 insignias,
  7 seleccionados y 1291 paletas), sin rebaseline.
- Pasa contrato estático, runtime JSDOM de CoreSelect/CoreFilePond, regresión
  asíncrona de Tareas, PHP lint y auditoría. Smoke autenticado/HTMX pendiente.

## Sin cambio de versión — 2026-09-23 · CoreSelect en Cotizaciones y Tareas

- El buscador remoto de cliente en `views/cotizacion_form.php` compone el
  `select` fuente de CoreSelect/PineUI con la búsqueda existente `cli_search`.
  Mantiene un solo `client_id`, opción inicial/seleccionada, marcador accesible
  de error, debounce de 300 ms, búsqueda acotada al formulario y protección
  frente a respuestas fuera de orden. No cambia el endpoint ni el payload de
  `cot_save`.
- `includes/mod_tareas.php` normaliza diez campos (`text`, `textarea` y
  `select`/sm); sus seis selects montan CoreSelect, con PineUI buscable para
  agentes y clientes. La edición sincroniza el nodo nativo/trigger y los errores
  de `task_save` se exponen en el control visible. Nombres, opciones, permisos,
  payload y recarga se conservan.
- La barra de acciones masivas y el filtro de fecha de `views/tareas.php`
  adoptan variantes oficiales; las tres acciones masivas montan CoreSelect y el
  handler sincroniza su reset visible. El checkbox de selección de filas usa
  `choice`; el checkbox circular de completar conserva su señal semántica.
- Auditoría de UI: 1540 → 1502 sin rebaseline. Pruebas focales estáticas y
  JSDOM, lint y `git diff --check` pasan. Pendiente smoke autenticado/HTMX.

## Sin cambio de versión — 2026-09-23 · UI Core en Formulario de Cotización

- `views/cotizacion_form.php` normaliza diez cajas a `text/sm`, `select/sm` y
  `textarea/sm`; el importe mensual calculado usa además la superficie neutral
  de la primitive. Se conservan las ocho claves `cs-invalid`, los valores
  `old`, el repetidor Alpine y el POST `cot_save`/HTMX. El radio recomendado
  `sr-only` queda como excepción: Alpine pinta el estado en su etiqueta visible.
- Las cuatro acciones auditadas migran; añadir/quitar opción y quitar cliente
  también usan variantes oficiales. El auditor baja 1574 → 1540 (114 campos,
  39 botones, 42 insignias, 7 seleccionados y 1338 paletas), sin rebaseline.
  Prueba focal, lint, auditoría estricta, contratos de primitivas y
  `git diff --check` pasan. Smoke autenticado pendiente. El selector remoto
  quedó alineado después con CoreSelect mediante su API pública `setOptions`;
  los resultados son opciones PineUI, no botones de una lista paralela.

## Sin cambio de versión — 2026-09-23 · UI Core en Detalle de Siniestro

- `views/siniestro_detalle.php` migra 12 cajas: dos `select/sm`, siete
  `text/sm` (dos con ancho `auto` en el alta de gestión) y tres
  `textarea/sm`. Se conserva `cs-invalid` en las diez claves con errores,
  bindings Alpine y valores `old`; permanecen iguales los tres POST/HTMX,
  validaciones y flujos de gestión, estado y peritación.
- Las tres acciones detectadas por auditoría usan `primary`/`secondary` con
  tamaño acorde; también se normalizan los botones de Imprimir y Eliminar
  concatenados en el encabezado, no detectados por el auditor. Permisos,
  formulario de informe, confirmación y navegación no cambian. Auditoría del
  módulo 1597 → 1574 (124 campos, 43 botones, 42 insignias, 7 seleccionados y
  1358 paletas); baseline intacta. Pasan prueba focal, lint, contratos de
  primitivas y `git diff --check`; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Formulario de Factura

- `views/factura_form.php` migra once cajas: seis `text/sm`, cuatro `select/sm`
  y un `textarea/sm`. IVA y total calculados readonly usan campos oficiales
  con superficie neutral; Total deja de recibir por error clases de etiqueta.
  Se preservan `cs-invalid`, importe es-ES, `old`, cliente/póliza vinculados,
  recálculo IVA/total, fechas y `fac_save`/HTMX. `invoice_type` sigue `peer
  sr-only`, con excepción anotada junto al estado visible hermano.
- Cancelar y Emitir/Guardar usan `secondary/md` y `primary/md` con `inline-flex`
  del marcado. Auditoría del módulo 1617 → 1597 (136 campos, 46 botones,
  42 insignias, 7 seleccionados y 1366 paletas); baseline intacta. Pasa prueba
  focal, lint y auditoría; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Formulario de Campaña

- `views/campana_form.php` migra 10 controles con caja: cinco `text/sm`, un
  `select/sm`, tres `choice` y el cuerpo como `textarea/sm/block/mono`. Mantiene
  `cs-invalid`, nombres, filtros/selecciones, defaults, `old`, Alpine, contador
  de destinatarios, callbacks de variables/preview y `cam_save`/HTMX. Los cuatro
  controles `sr-only` (`type`, `types[]`, `statuses[]`, `send_mode`) quedan como
  estado con superficie visible hermana `peer-checked`, documentados según
  `STACK_CORE_UI.md`.
- Los cuatro botones visibles usan variantes oficiales. Auditoría del módulo
  1646 → 1617 (147 campos, 48 botones, 42 insignias, 7 seleccionados y 1373
  paletas); baseline intacta. Pasa la prueba focal, lint y auditoría; smoke
  autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Formulario de Cliente

- `views/cliente_form.php` migra 20 controles visibles a variantes correctas:
  14 `text/sm`, tres `select/sm`, un `textarea/sm` y dos `choice`. Conserva
  `cs-invalid` en los 17 campos validados; nombres, datos iniciales, `old`,
  validación on-blur, selección dependiente de agentes y `cli_save`/HTMX siguen
  iguales. El radio `client_type` permanece `peer sr-only`: la superficie
  visible es su hermano y se deja documentada la excepción del contrato.
- Cancelar y Crear/Guardar adoptan `secondary/md` y `primary/md`; ambos pies
  imprimen `inline-flex` fuera de la primitive, como pide el contrato. La fecha
  condicional conserva ancho intrínseco con `width=auto`. Auditoría de módulo
  1676 → 1646 (157 campos, 52 botones, 42 insignias, 7 seleccionados y 1388
  paletas); baseline intacta. Pasan pruebas focales, lint y auditoría; smoke
  autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Formulario de Póliza

- `views/poliza_form.php` migra 23 controles a variantes `select`, `text`,
  `choice` y `textarea`; el número de póliza declara `family=mono`. En las 21
  entradas con validación se conserva el marcador `cs-invalid` ligado a la
  misma clave de error.
- Se mantienen `name`, valores de alta/edición y `old`, `x-model`, selección de
  coberturas, cálculo readonly, chequeo asíncrono del número, `pol_save`,
  permisos y respuesta HTMX. Cancelar/Guardar/Crear adoptan `secondary/md` y
  `primary/md`, conservando navegación, submit, icono y texto condicional.
- Auditoría acumulada 1709 → 1676: campos 200 → 177, botones 56 → 54,
  insignias 42, seleccionados 7 y paleta 1404 → 1396. Baseline intacta. Pasan
  prueba contractual focal, lint, guards de campo/botón y `git diff --check`;
  smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Comunicaciones

- `views/comunicaciones.php` migra 28 cajas a las variantes oficiales de
  `ui_field_classes()`, conservando filtros/debounce, nombres y valores,
  selección inicial, permisos por rol, `FormData`, handlers y navegación HTMX.
  La fecha `scheduled_at` usa variante `text`; el ancho automático de los
  filtros de fecha y la familia mono del editor de plantilla se declaran en los
  ejes correspondientes del contrato.
- El enlace iconográfico Editar deja de usar clases de etiqueta y adopta el
  botón `ghost` compacto del core. El único campo que la vista todavía reporta
  es `cs-auto-toggle`, un checkbox `sr-only` que solo aporta estado al switch
  visual hermano y se excluye de la primitiva según `STACK_CORE_UI.md`.
- Las cinco acciones manuales (Registrar, Planificar, Guardar plantilla, Crear
  regla y Cancelar) adoptan variantes `primary`/`secondary` `sm`; elementos,
  iconos, handlers y destinos HTMX permanecen. El auditor de módulo baja
  1760 → 1713: campos 229 → 201, botones 61 → 56 y paleta 1421 → 1407.
- El input visible emitido por `cs_client_combobox()` también usa `text/sm`,
  dejando `pl-8 pr-3` para la lupa inset. Conserva el input hidden `client_id`,
  `data-combo-input`, la búsqueda por `cli_search` y la asignación al elegir.
  Auditoría acumulada 1760 → 1709: 200 campos, 56 botones, 42 insignias,
  7 seleccionados y 1404 paletas. Baseline intacta. Prueba contractual focal,
  guards de primitivas y lint pasan; smoke autenticado pendiente.

## Sin cambio de versión — 2026-09-23 · UI Core en Comisiones

- `views/comisiones.php` migra 16 hallazgos de campo a variantes oficiales:
  checkbox/choice, filtros y edición inline, fecha mensual, selectores de
  estructura y controles repetibles Alpine de tramos. Anchos existentes de
  edición inline permanecen en sus contenedores `w-*`/`flex-1`.
- Cinco acciones migran su piel a `ui_button_classes()`; el enlace Editar de
  estructura deja de usar por error una primitive `select`. Endpoints, permisos,
  HTMX, filtros, nombres/valores, estados y handlers Alpine no cambian.
- El auditor baja en esta vista de 16 a 0 campos y de 5 a 0 botones; paleta
  45 → 32. Auditoría de módulo 1794 → 1760 (61 botones restantes,
  229 campos, 42 insignias, 7 seleccionados y 1421 paletas); baseline intacta.
  Contrato focal, lint y guards pasan; smoke visual autenticado pendiente.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 265 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **307** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`cs_btn`, `cs_input_cls`, `cs_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 179 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **308** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/` movida a `modules/_legacy_storage/correduria_seguros/` (reversible). El código ya escribía por `app_module_upload_dir('correduria_seguros', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Hooks IA (`hooks/ai_customer_block.php`, `hooks/ai_prospect_block.php`, `hooks/ai_ticket_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## [Unreleased] — 2026-08-03

- Añadido `mounts/reports_catalog.php`: los 10 informes de negocio existentes se publican en el Centro de Informes core, separados por Cartera, Renovaciones, Siniestros, Finanzas, Comercial y Cumplimiento.
- El mount reutiliza `cs_report_build()` y conserva los permisos `correduria_informes.ver`/`correduria_informes.exportar`; la vista propia `correduria_informes` sigue disponible.

## 1.1.2 — 2026-07-10

**Fix: HTTP 500 en `correduria_renovaciones` (y potencialmente en media módulo) sobre MySQL.**
El módulo se generó contra el SQLite del preview y contenía ~175 expresiones SQL exclusivas
de SQLite repartidas en 84 ficheros; en el MySQL del core real cada una lanza excepción → 500.
Saneado completo a SQL portable o driver-aware:

- `datetime('now')` → `CURRENT_TIMESTAMP` (120) y `date('now')` → `CURRENT_DATE` (9) — válidos
  en ambos motores.
- `date('now','±N days')` / `datetime('now','±N days')` (14) → literal calculado en PHP
  (`date('Y-m-d'[, strtotime(…)])`), y eliminados los casts `datetime(col)`.
- `strftime('%Y-%m', col)` (10) → `substr(col, 1, 7)` (portable);
  `strftime('%Y-%m','now')` (4) → literal PHP `date('Y-m')`.
- `julianday()` (5 sitios) → helpers nuevos por driver `cs_sql_days_diff()` (`DATEDIFF` en
  MySQL) y `cs_sql_hours_diff()` (`TIMESTAMPDIFF(SECOND)/3600`): días abiertos de siniestro,
  horas hasta primera respuesta de tickets (vista + exports) e informe de siniestralidad.
- Concatenación `col || ' ' || col` en SQL (11 sitios: búsquedas y orden por nombre) → helper
  nuevo `cs_sql_name_concat()` (`CONCAT()` en MySQL, donde `||` es OR lógico).
- `includes/jobs.php`: la alerta de renovaciones usaba `date(hoy, '+' || renewal_alert_days
  || ' days')` (intraducible a MySQL) → reescrita como
  `cs_sql_days_diff(end_date, hoy) <= renewal_alert_days`.

Verificado en preview (SQLite): `php -l` en 197 ficheros, 38/38 vistas limpias, renovaciones
con filtros/orden, búsqueda y orden por nombre, `cli_search`/`dashboard_data` JSON,
`sin_export`/`tik_export` CSV, informe de siniestralidad y jobs de renovación/limpieza.
Las ramas MySQL usan solo funciones estándar (`DATEDIFF`, `TIMESTAMPDIFF`, `CONCAT`,
`DATE_FORMAT`, `SUBSTR`, `DATE()`, `CURRENT_*`).

## 1.1.1 — 2026-07-10

**Fix: «guardo el asegurado pero no se guarda la información» en el core real.**
Los formularios postean a `router.php?view=<vista_del_formulario>&action=<id>`, pero 10
acciones estaban declaradas en el manifest bajo la vista de LISTADO — el core de producción
resuelve la acción por su vista declarada, así que el POST no ejecutaba nada (el preview era
permisivo y lo enmascaraba). Corregido:

- Re-declaradas bajo su vista real de invocación (manifest `view` + `permission` + guard del
  fichero): `cli_save`→`correduria_cliente_form`, `pol_save`→`correduria_poliza_form`,
  `sin_save`→`correduria_siniestro_form`, `cot_save`→`correduria_cotizacion_form`,
  `fac_save`→`correduria_factura_form`, `cam_save`→`correduria_campana_form`,
  `cli_print`→`correduria_cliente_detalle`, `tik_link`→`correduria_ticket_detalle`,
  `file_download`→`correduria_cumplimiento`. Esto además hace que un error de validación
  repinte el FORMULARIO (con errores inline + valores) y no el listado.
- `cli_search` se comparte entre vistas: corregida la URL en `cotizacion_form.php` para
  invocarla por su vista declarada (`view=correduria_clientes&action=cli_search`).

Verificado por router: alta y edición de asegurado persisten, el error de validación
repinta el formulario con `old`, `cli_search` responde JSON y las 38 vistas siguen limpias.

## 1.1.0 — 2026-07-09

Alineación con la documentación de plataforma actualizada (EXTERNAL_DEV_GUIDE,
CORE_CAPABILITIES, HOOKS_AND_MOUNTS_CATALOG, AI_AGENTIC_RUNTIME,
MAIL_AND_COMMUNICATIONS_CONTRACT del 9-jul-2026):

- **Hooks IA**: nuevos bloques de contexto `hooks/ai_customer_block.php`,
  `ai_prospect_block.php` y `ai_ticket_block.php` (anchors `ai.context.customer|prospect|ticket`),
  declarados en `manifest.json → hooks`. Texto plano compacto orientado a negocio; solo lectura.
- **Manifest**: `consumes` declarado (`crm_core.clients`, `crm_core.ai.context`,
  `crm_core.mail_runtime`).
- **URLs públicas**: eliminados todos los hardcodes `router.php?public=correduria/portal`;
  ahora todo pasa por `app_public_url('correduria/portal', [...])`
  (`views/portal_gestion.php`, `actions/por_invite.php`, `actions/por_reset.php`,
  `public/portal.php` — helper local `csp_url()`/`csp_redirect()` con parámetros).
  Fallback `app_public_url()` en `includes/helpers.php` para entrada directa a `public/*.php`.
- **Healthcheck**: `public/status.php` admite autenticación opcional por token
  (`cs_settings.status_token`, comparación `hash_equals`); política documentada en README.
- **README**: nuevas secciones «Capacidades del core consumidas», «Hooks IA»,
  «Correo y comunicaciones (contrato)» y «Endpoints públicos y autenticación».

## 1.0.0 — 2026-07-04

- Módulo code-complete: 38 vistas y 127 acciones del manifest generadas y verificadas
  (barrido por router real: 0 fatales). Guard común `actions/_guard.php` (método,
  Same-Origin, auth, módulo habilitado, acceso de grupo, permiso granular) con
  short-circuit seguro en preview.
- Áreas: dashboard, asegurados, pólizas, renovaciones, multicotización, siniestros,
  comisiones, prospectos, documentos, comunicaciones, calendario/tareas, facturación,
  compañías, agentes, informes, cumplimiento DGSFP, tickets, campañas, portal del
  asegurado, importación/exportación y ajustes con papelera.
- 31 tablas `cs_*` (install/uninstall mysql+sqlite) + seed de preview.
