# Bitácora · correduria_seguros

## Relevo 2026-09-23 — CoreKpiCard dinámicas en Informes

- `views/informes.php` convierte los grupos dinámicos al contrato
  CoreKpiCard; `includes/mod_informes.php` aporta ID estable y tono para los
  cinco valores existentes en Cancelación, Pipeline y Cumplimiento. No añade
  navegación ni tendencia: la página ya comunica el periodo; los KPIs no tienen
  umbral de negocio fuera de los estados declarados.
- Se preservan selector de periodo/reporte, modo por agente/ramo, gráficos,
  tabla, export y envío programado. Contrato UI, runtime CoreSelect, PHP lint y
  diff-check pasan. Falta auditoría y Graphify; smoke autenticado pendiente.
  `rg` confirma cero llamadas `cs_kpis()` en vistas.
- Siguiente paso exacto: ejecutar auditoría de primitivas sin rebaseline y
  seleccionar el próximo dominio/vista con mayor desviación viva del plan.

## Relevo 2026-09-23 — CoreKpiCard en Comunicaciones

- `views/comunicaciones.php` migra cuatro métricas. Canal principal conserva
  nombre/proporción dinámicos y solo obtiene enlace cuando hay un canal; sin
  datos, permanece neutral e informativo.
- Se mantienen ámbito de agente, filtros, estado local `nuevo`, cuatro
  drill-downs HTMX y fallback sin `partial`. Contrato estático, lint y
  diff-check pasan; no existe runtime test dedicado de esta vista. Queda 1
  llamada `cs_kpis()` en Informes.
- Siguiente paso exacto: clasificar la forma y semántica de los KPI dinámicos
  en `views/informes.php` antes de decidir si todos son CoreKpiCard compatibles.

## Relevo 2026-09-23 — CoreKpiCard en Portal Gestión

- `views/portal_gestion.php` migra cuatro métricas. Adopción conserva
  activos/elegibles con email como `hint`, sin umbral de éxito inventado; solo
  activos e invitaciones pendientes mantienen enlaces filtrables.
- Se mantienen scope por agente, dos drill-downs `#cs-por-region`/`outerHTML`,
  fallback completo, CorePines, copia segura, acciones y permisos. Contrato UI,
  runtime modal, lint y diff-check pasan. Quedan 2 `cs_kpis()` en 2 vistas.
- Siguiente paso exacto: revisar si el KPI de `views/comunicaciones.php` está
  condicionado por canal/tipo antes de fijar identidad, valor y tono.

## Relevo 2026-09-23 — CoreKpiCard en Tickets

- `views/tickets.php` migra cinco métricas. La media de primera respuesta
  mantiene el umbral configurable del SLA como `hint`; `success`/`danger`
  comparan media y objetivo y no se colorea si no hay datos.
- Se preservan scope por agente, filtros, permisos, cuatro drill-downs
  `#cs-tik-region`/`outerHTML`, fallback completo, formularios y acciones bulk.
  Contrato UI, runtime CoreSelect, lint y diff-check pasan. Quedan 3 `cs_kpis()`
  en 3 vistas.
- Siguiente paso exacto: inspeccionar métricas de activación/adopción y filtros
  de `views/portal_gestion.php` antes de migrar sus tarjetas.

## Relevo 2026-09-23 — CoreKpiCard en Renovaciones

- `views/renovaciones.php` migra seis KPI. El ratio mantiene renovadas/gestiones
  cerradas del año como contexto informativo; los vencimientos a menos de 7 y
  entre 8–30 días expresan `danger` y `warning`.
- Se conservan ámbito por agente, filtros, cinco destinos de lectura, target/
  swap `outerHTML` y fallback completo. Contrato UI, runtime CoreSelect/
  CoreChoice, PHP lint y diff-check pasan. Quedan 4 `cs_kpis()` en 4 vistas.
- Siguiente paso exacto: inspeccionar fuente, denominador SLA, filtros y destinos
  de `views/tickets.php` antes de migrar su grupo.

## Relevo 2026-09-23 — CoreKpiCard en Comisiones y Cumplimiento

- `views/comisiones.php` migra cinco métricas conservando periodo, importes,
  conteos y hints; `views/cumplimiento.php` migra por separado los grupos de
  Documentos (5) y RGPD (4). Cobertura y tasas no simulan tendencias.
- Los drill-downs mantienen sus filtros, región `outerHTML` y fallback HTML
  completo. Contratos focales, CoreKpiCard, auditoría (608, baseline 2604,
  cero rotos), Graphify y PHP lint pasan. Smoke autenticado pendiente. Quedan
  5 llamadas `cs_kpis()` en 5 vistas.
- Siguiente paso exacto: inspeccionar ratio y vencimientos de
  `views/renovaciones.php` antes de decidir tonos/hints y migrar su grupo KPI.

## Relevo 2026-09-23 — CoreKpiCard en Facturación

- `views/facturacion.php` migra cinco KPI a CoreKpiCard y Theme V2. Los valores
  conservan formato monetario; vencidas mantiene recuento de facturas como
  `hint`; fraccionadas aclara que su importe ya integra el total pendiente.
  `warning`/`danger`/`success` reflejan cobrar, vencido y cobrado.
- Se preservan queries/scope por agente, mes de emisión/cobro, filtros, target/
  swap `outerHTML` y fallback completo. Contrato focal, runtime CoreSelect,
  CoreKpiCard, PHP lint y diff-check pasan; smoke autenticado pendiente. Quedan
  8 llamadas `cs_kpis()` en 7 vistas.
- Siguiente paso exacto: migrar `views/comisiones.php`, conservando periodo,
  importes y conteos de liquidaciones/pólizas sin inventar tendencias.

## Relevo 2026-09-23 — CoreKpiCard en Cotizaciones

- Las cuatro métricas de `views/cotizaciones.php` usan CoreKpiCard y superficie
  Theme V2. La tasa mantiene el dato de aceptadas frente a cerradas como
  `hint`, no como comparación ni tendencia; solo aceptadas del mes tiene acento
  semántico `success`.
- Se conservan scope de agente, cálculo, filtros, target/swap `outerHTML`,
  fallback completo y el rango `fd`/`fh`. Contrato de UI/fechas, runtime de
  CoreDatepicker, CoreKpiCard, PHP lint y diff-check pasan. Smoke autenticado
  pendiente. Quedan 9 `cs_kpis()` en 8 vistas.
- Facturación migró después; la siguiente vista es Comisiones, con sus
  subtítulos y filtros monetarios.

## Relevo 2026-09-23 — CoreKpiCard en Siniestros

- Las cinco métricas de `views/siniestros.php` usan CoreKpiCard con superficie
  Theme V2. Pendientes documentales/peritación es `warning`, resueltos del mes
  `success`; conteo abierto y total de `estimated_amount` en estados abiertos
  son `neutral`: no existe umbral del dominio que justifique tono de riesgo.
- Se conservan consulta/scope de agente, `cs_money()`, filtros de estado,
  parámetros eliminados, target/swap `outerHTML` y fallback sin `partial=table`.
  Contrato focal, CoreKpiCard, PHP lint y diff-check pasan; smoke autenticado
  pendiente. Quedan 10 llamadas `cs_kpis()` en 9 vistas.
- La siguiente vista es Facturación; preservar período monetario y cantidad de
  facturas vencidas asociada a la suma.

## Relevo 2026-09-23 — CoreKpiCard en Tareas y Campañas

- `views/tareas.php` y `views/campanas.php` componen nueve métricas mediante
  CoreKpiCard y superficie Theme V2. Tareas distingue neutro, vencido `danger`,
  hoy `warning` y completado `success`. Campañas deja sus tres estados y las
  tasas informativas en neutro, sin inventar umbrales ni navegación para estas.
- Se preservan ámbito/consultas, expresiones de filtros `w`/`st`, parámetros
  eliminados, target/swap `outerHTML` y fallback HTML completo. Test focal,
  contrato/render CoreKpiCard, contrato/runtime modal+select de Tareas, lint y
  diff-check pasan. Smoke autenticado pendiente.
- `cs_kpis()` quedaba en 11 llamadas/10 vistas. Siguiente lote: Siniestros y
  después Cotizaciones, revisando la semántica monetaria/contextual.

## Relevo 2026-09-23 — CoreKpiCard en Pólizas y Documentos

- `views/polizas.php` y `views/documentos.php` adoptan el partial oficial para
  sus cuatro y cinco KPI. Los vencimientos próximos declaran `warning`; los
  documentos caducados, `danger`; el resto evita colorear categorías neutrales.
- Las consultas, el ámbito de rol, formatos, filtros/multivalores y destinos se
  conservan. Tres KPI de Pólizas y cinco de Documentos mantienen GET parcial,
  target y `outerHTML`; los `href` completos quitan `partial=table`. Prima de
  cartera permanece informativa, sin inventar navegación.
- Tests contractuales de vistas, runtimes CoreSelect/CoreFilePond,
  render/contrato CoreKpiCard, PHP lint y diff-check pasan. Smoke autenticado
  pendiente. El inventario baja de 15 llamadas/14 vistas a 13/12.
- Siguiente paso exacto: migrar las cinco métricas de `views/siniestros.php`,
  revisando el significado del KPI monetario abierto y sus filtros/fallbacks.
  Después Cotizaciones con su tasa contextual. `cs_kpis()` sigue sin cambios.

## Relevo 2026-09-23 — CoreKpiCard en Clientes

- Las cuatro métricas de `views/clientes.php` adoptan el partial oficial con
  tono `neutral` y superficie Theme V2. El dominio conserva contadores y
  filtros por agente; cada tarjeta mantiene su GET parcial a
  `#cs-cli-region` con `outerHTML`, y el `href` elimina `partial=table` para
  servir como fallback HTML navegable.
- Contrato focal, contrato/render CoreKpiCard, PHP lint, auditoría y
  `git diff --check` pasan; smoke autenticado pendiente.
- El inventario bajó de 16 llamadas en 15 vistas a 15 llamadas en 14 vistas.
  Triage: sin subtítulo explícito y con filtros listos para CoreKpiCard están
  Pólizas (4), Documentos (5), Tareas (4), Campañas (5, dos informativas) y
  Siniestros (5); Cotizaciones (4, tasa informativa) es de baja complejidad.
  Revisión semántica adicional: Facturación/Comisiones (importe y rango),
  Renovaciones (ratio), Tickets (SLA), Cumplimiento (dos grupos RGPD), Portal
  Gestión (adopción), Comunicaciones (canal condicionado) e Informes (KPI
  dinámicos). Siguiente lote: tras Pólizas/Documentos, seguir por Tareas y
  Campañas, conservando cada filtro y fallback. No tocar `cs_kpis()` compartido.

## Relevo 2026-09-23 — Theme V2 y CorePines en Detalle de Cotización

- `views/cotizacion_detalle.php` sustituye la paleta fija restante por tokens
  y roles semánticos. Prima más baja, coberturas/exclusiones, conversión exitosa
  y resaltado de recomendación conservan sus condiciones y significado.
- El selector de conversión adopta Modal CorePines: foco inicial, portal,
  retorno de foco y cierres explícitos. Se conserva la apertura `?convertir=1`,
  `x-model`, el `option_id`, acciones, permisos, PDF, navegación y swaps. Se
  corrige el contrato documental de backdrop/Escape a lo que ejecuta el core.
  Contrato/runtime del módulo, guardas/runtime CorePines, PHP/JS lint, sin
  paleta y diff-check pasan; auditoría acumulada 739 → 703. Sin smoke autenticado.
- Siguiente paso exacto: clasificar los 32 tonos de `views/comisiones.php` entre
  datos financieros de negocio y piel genérica; revisar umbrales, acciones,
  permisos y destinos antes de editar. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Theme V2 en Comisiones

- `views/comisiones.php` sustituye paleta física de superficies, cabeceras,
  resaltados y enlaces por tokens Theme V2. Recalcular/pagar/quitar tramo usan
  botones oficiales; los estados de comisión, estructura y actividad mantienen
  sus catálogos `cs_badge()` y significado financiero.
- Se conservan importes, tasas, filtros, periodo, permisos, checkboxes, tramos
  Alpine, acciones, URLs y swaps HTMX. Contrato focal, PHP lint, auditoría y
  diff-check pasan; smoke autenticado pendiente.
- Siguiente paso exacto: ejecutar smoke autenticado de Comisiones en claro/oscuro,
  revisar selección bulk y formulario escalonado; después clasificar la próxima
  vista de Correduría con mayor paleta física sin cambiar tonos de dominio.

## Relevo 2026-09-23 — CorePines y Theme V2 en Portal Gestión

- `views/portal_gestion.php` adopta CorePines para el diálogo de enlace de
  activación/restablecimiento, Theme V2 para avisos/superficies y primitives de
  botón/copia. Nombre y URL se escriben en `textContent`, `value` y `href`; deja
  de interpolarse el nombre/token dentro de `innerHTML`.
- Se mantienen las URLs de activación, `por_invite`/`por_reset`/`por_toggle`,
  permisos, filtros, paginación, swaps HTMX y resultado de copia. Contrato
  estático, runtime JSDOM del módulo y CorePines, PHP lint, auditoría y
  diff-check pasan; smoke autenticado pendiente.
- Siguiente paso exacto: hacer smoke autenticado en claro/oscuro de Portal
  Gestión (invitar, copiar/probar enlace, Escape/cierre y filtro HTMX) y Comisiones;
  después clasificar `views/dashboard.php` (31 hallazgos de paleta actuales).

## Relevo 2026-09-23 — CoreKpiCard y Theme V2 en Dashboard

- `views/dashboard.php` compone sus seis métricas mediante el partial oficial
  `core_kpi_card.php`; sus valores dejan de pintarse como cifras cromáticas.
  Comisiones pendientes, siniestros abiertos y renovaciones próximas declaran
  `warning`; cartera general permanece neutral. Las alertas de atraso conservan
  el estado `danger` por rol Theme V2.
- Se preservan consultas/formato, seis destinos HTMX, `dashboard_data` y sus
  claves JSON, intervalo de 60 s, límite de rol, gráficas ECharts, acciones y
  permiso/export PDF. Contrato focal, runtime JSDOM, render CoreKpiCard, lint,
  auditoría y diff-check pasan: 639 → 608; baseline intacta. Smoke autenticado
  pendiente.
- Al terminar la migración del Dashboard había 16 llamadas `cs_kpis()` en 15
  vistas (incluida una llamada adicional de Cumplimiento); una corresponde a
  `views/clientes.php`, migrada después. El inventario actualizado queda en 15
  llamadas/14 vistas.
- CoreMiniDashboard solo aplica si el módulo necesita selección/reemplazo o
  persistencia de widgets; las filas KPI de listados se componen directamente
  con CoreKpiCard. Continúa pendiente clasificar tarjetas con subtítulos,
  contexto financiero o navegación especializada antes de cada lote.

## Relevo 2026-09-23 — Theme V2 en Importación/Exportación

- `views/importacion.php` sustituye superficies y estados de color físicos por
  tokens Theme V2. Las cifras importadas/duplicadas/erróneas, el fallo de
  análisis y el límite de 5.000 filas declaran roles semánticos; las categorías
  del historial siguen delegando su tono de catálogo mediante `cs_badge()`.
- CoreFilePond, elección `choice`, payloads `entity`/`file`/`token`, acciones,
  permisos y recarga HTMX se conservan. Contrato estático, runtime JSDOM,
  PHP/JS lint, comprobación sin paleta y auditoría pasan: 777 → 739; baseline
  intacta. Sin smoke autenticado.
- El siguiente relevo normaliza Detalle de Cotización; resultado y siguiente
  candidato actualizados en la entrada más reciente de esta bitácora.

## Relevo 2026-09-23 — Theme V2 en Detalle de Ticket

- `views/ticket_detalle.php` sustituye la paleta física restante por tokens
  Theme V2 y acentos `success`/`danger`/`warning`/`neutral`/`info`. Los iconos
  inline declaran el rol de color `text`, no el de baldosa `icon`. SLA,
  conversación privada/pública, notas de resolución y diferencias de auditoría
  conservan tono y condición; la prioridad/estado continúa usando `cs_badge()`.
- Se preservan alineación y autoría de respuestas, textos, permisos,
  formularios, CoreSelect, acciones, payloads y swaps HTMX. Test contractual,
  runtime JSDOM de CoreSelect, PHP lint, comprobación sin paleta y auditoría
  pasan; auditoría acumulada 826 → 777, baseline intacta. Sin smoke autenticado.
- El siguiente relevo normaliza `views/importacion.php`; resultado y próximo
  candidato actualizados en la entrada más reciente de esta bitácora.

## Relevo 2026-09-23 — Theme V2 en Editor de Campañas

- `views/campana_form.php` sustituye los matices físicos por tokens Theme V2
  en superficies, bordes de selección, ayuda y preview. El contador declara
  `info`; el bloqueo de edición de una campaña enviada declara `warning`; el
  error de campaña ausente declara `danger`. El preview dinámico mantiene el
  escape de variables y usa el token terciario para resaltarlas.
- Canales/segmentos/modos, sus estados `peer-checked`, errores, valores `old`,
  Alpine, contador, modo y fecha de envío, permisos, acciones y HTMX no cambian.
  Contrato focal, lint, guardas JS, auditoría y diff-check pasan: 878 → 826,
  baseline intacta. No hubo smoke autenticado/visual.
- Siguiente paso exacto: clasificar los 49 tonos fijos de
  `views/ticket_detalle.php` entre piel de superficie y estados de ticket;
  revisar sus acciones, permisos y CoreStates antes de editar. Mantener los
  tonos semánticos de prioridad/estado; excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — CorePines y Theme V2 en Comunicaciones

- `views/comunicaciones.php` migra registro, planificación, editor y preview de
  plantillas al modal CorePines. El core controla portal, foco, Escape y cierre
  explícito; se eliminan overlay/listener local y cierre por clic en fondo.
  Botones de cabecera usan `ui_button_classes()`, la piel fija pasa a Theme V2
  y dirección/alertas usan roles semánticos. Canales y estados conservan sus
  catálogos/insignias.
- Se preservan permisos, filtros, payloads, handlers, formularios, preview,
  endpoints y comportamiento de swaps. Contrato focal, PHP lint, auditoría y
  diff-check pasan: 943 → 878, baseline intacta. Sin smoke autenticado/visual.
- Siguiente paso exacto: clasificar los 52 hallazgos de paleta de
  `views/campana_form.php` y revisar sus cuatro campos según variante real,
  bindings y CorePines/HTMX antes de editar. Mantener colores de dominio;
  excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Theme V2 y acciones core en Ficha de Factura

- `views/factura_detalle.php` sustituye la paleta genérica por tokens Theme V2;
  los avisos vencida/fraccionada/pagada/anulada delegan tono en `data-ds-tone`.
  PDF y “Cobrar plazo” usan botones del core. Importe/estado, handlers,
  permisos, acciones, payloads, navegación y modales conservan su contrato. La
  fila pagada mantiene su énfasis verde tenue y los overlays su backdrop oscuro.
- Test contractual, PHP lint, auditoría del módulo y diff-check pasan. Auditoría
  acumulada 1008 → 943, sin rebaseline. No se ejecutó smoke autenticado.
- Siguiente paso exacto: clasificar los 65 hallazgos de `views/comunicaciones.php`
  por piel genérica, canal/dirección como datos de dominio, estado de envío y
  acciones; revisar sus callers y contrato de CorePines/HTMX antes de editar.
  Preservar filtros, permisos, payloads y listeners; excluir `modules_lab/` y
  `docker/`.

## Relevo 2026-09-23 — piel Theme V2 en Cumplimiento

- `views/cumplimiento.php` reemplaza colores físicos genéricos de superficies,
  bordes, enlaces/acento e iconos/texto auxiliar por tokens Theme V2. Mantiene
  orange/emerald de estado, la barra invertida de selección y los fondos de
  backdrop de modales locales. Los asserts focales impiden reintroducir la
  paleta fija cubierta; permiso, navegación, endpoints, payloads y swaps HTMX
  siguen intactos.
- Contrato focal, PHP lint, auditoría y diff-check pasan. Auditoría 1065 → 1008,
  sin rebaseline. No se ejecutó smoke autenticado/visual.
- Siguiente paso exacto: clasificar los 67 hallazgos de paleta de
  `views/factura_detalle.php:67` por superficies, acentos y colores de dominio;
  revisar callers y contratos de factura antes de editar. Preservar rutas,
  permisos y HTMX; excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — insignias y tonos semánticos en listados

- `cs_type_chip()` usa insignia `neutral/soft/sm` y conserva icono/etiqueta del
  catálogo `cs_insurance_types()` en doce vistas. `cs_cum_type_chip()` ya aplica
  la misma primitiva a tipos documentales. `cs_tabs()` usa insignias `xs`
  `special/neutral` para contadores de pestañas seleccionadas/no seleccionadas;
  enlaces, conteos y semántica HTMX no cambian. El indicador de antigüedad
  distingue siniestro cerrado/neutral, abierto ≤15 días/success, 16–30/warning
  y >30/danger. Los contadores de destinatarios de Campañas usan
  special/neutral y los grupos de Tareas danger/neutral. `ui_badge_skin_classes()`
  conserva las geometrías existentes y core gestiona el color.
  Comunicaciones reutiliza `cs_badge_tone()` para el color de sus categorías de
  canal en registro y plantillas. Importación y Ticket Detalle delegan la piel
  neutral del número de línea y del autor “Asegurado”. `cs_color_classes()` usa
  el skin oficial en badges bajo el core, conserva fallback de preview y colores
  auxiliares de iconos; Cliente Detalle consume el tono en vez de extraer clases.
- Contratos focales, render CLI del helper, runtime JSDOM de Importación,
  PHP/JS lint y diff-check pasan. Auditoría registra 1065 hallazgos (incluye el
  fallback local); baseline intacta. Smoke autenticado pendiente. El render CLI
  avisó de drift en migración ya aplicada; no se modificó.
- Siguiente paso exacto: clasificar los 67 hallazgos de paleta de
  `views/cumplimiento.php:77` entre superficies estructurales, tokens de tema y
  colores semánticos antes de reemplazar utilidades.

## Relevo 2026-09-23 — CoreSelect en motivo dinámico de cancelación

- `poliza_detalle.php::csPolStatus()` inserta el `<select>` de motivo dentro de
  `csConfirm()`. Ahora emite `data-core-select` y la piel `select/sm` serializada
  desde PHP; tras anexar el overlay, `csConfirm()` monta CoreSelect solo si ese
  diálogo contiene un select oficial.
- Se conservan catálogo y orden de motivos, default `precio`, onchange a
  `window.__csPolCancelReason`, fallback `otro`, `cancel_reason`, permiso y
  endpoint. Contratos estáticos y JSDOM con `assets/js/core-select.js`, lint,
  guard de fragmentos y diff-check pasan. Auditoría 1101 → 1099, sin rebaseline;
  el auditor estricto no contabiliza la caja emitida desde JS.
- Siguiente paso exacto: revisar el badge generado por
  `includes/mod_cumplimiento.php:92`, su catálogo de tono/caller y tipo de
  elemento antes de migrar a `ui_badge_classes()`; preservar estado semántico.

## Relevo 2026-09-23 — CoreChoice y acciones de detalle de Cotización

- `views/cotizacion_detalle.php` viste el radio `convert_option` con `choice`;
  el `x-model` y la tarjeta Alpine siguen como fuente/representación del estado.
  Normaliza Enviar, Convertir, PDF, Duplicar, Rechazar y Crear póliza a
  variantes core `primary`/`secondary`/`danger`.
- Se conservan gates `editar`/`crear`, PDF POST en nueva pestaña,
  `cot_send`/`cot_duplicate`/`cot_convert`, `id`/`option_id` y destinos HTMX.
  Contrato estático/runtime, lint y diff-check pasan. Auditoría 1105 → 1101,
  baseline intacta.
- Siguiente paso exacto: investigar el `<select>` dinámico que arma
  `views/poliza_detalle.php:303` para `csConfirm()` (callsite `csPolStatus`),
  incluyendo su evento global y lifecycle CoreSelect; no cambiar motivos ni
  estado de póliza sin fijar el contrato de montaje.

## Relevo 2026-09-23 — botones core en confirmación compartida

- `includes/ui.php::cs_shared_js()` inyecta como JSON escapado las clases
  `secondary/sm`, `primary/sm` y `danger/sm`; “Cancelar” usa secondary,
  `danger=false` usa primary y el modo por defecto/danger usa danger.
- Se preservan todos los callers/opciones, `okLabel`, callback, quitar overlay
  al cancelar/confirmar y cierre por backdrop. Contrato estático y runtime
  JSDOM, PHP lint, auditoría y diff-check pasan. Acumulado 1113 → 1105, sin
  rebaseline; cero hallazgos estrictos de botón. Smoke autenticado pendiente.
- El auditor estricto aún enumera doce campos. Diez son excepciones
  intencionales: radios/checkboxes `sr-only` con superficie `peer-checked` en
  Campañas, Cliente, Cotización y Factura; checkbox de productos `sr-only`
  con selectable en Compañías; toggle custom en Comunicaciones; y casilla
  circular semántica en Tareas. No forzarles `ui_field_classes()`.
- Siguiente paso exacto: inspeccionar el radio visible
  `views/cotizacion_detalle.php:207` por binding `convertOption`, selección
  Alpine y superficie de tarjeta; determinar la variante `choice` sin alterar
  el formulario de conversión.

## Relevo 2026-09-23 — primitivas en el modal compartido de Tareas

- `includes/mod_tareas.php` normaliza Eliminar/Cancelar/Guardar con
  `danger/sm`, `secondary/sm` y `primary/sm`. `hidden`, permiso `eliminar`,
  confirmación, `task_delete` y submit `task_save` se mantienen.
- `cs_task_modal()` es consumido únicamente por Calendario y Tareas; ambos
  siguen pasando su región para la recarga. Contrato de modal, PHP lint,
  auditoría y diff-check pasan. Acumulado 1124 → 1113, baseline intacta.
- Siguiente paso exacto: inspeccionar `csConfirm()` en `includes/ui.php`, sus
  callers y la bifurcación `danger` antes de unificar las dos acciones
  dinámicas con primitivas de botón. No alterar callback ni cierre por backdrop.

## Relevo 2026-09-23 — botones core en navegación del Calendario

- `views/calendario.php` viste anterior/siguiente como enlaces de icono
  `secondary/sm` y “Hoy” como `secondary/sm`. Se conservan `cs_url()`,
  `y/m/partial=cal`, destino y swap HTMX.
- Test contractual, PHP lint, auditoría y diff-check pasan; auditoría acumulada
  1133 → 1124 sin rebaseline. Cuatro findings de botón siguen en el módulo;
  smoke autenticado pendiente.
- Siguiente paso exacto: inspeccionar los tres botones del modal compartido de
  `includes/mod_tareas.php` por caller, tipo de acción y binding Alpine/JS; el
  fragmento sirve tanto a Calendario como a Tareas, así que preservar ambos
  flujos.

## Relevo 2026-09-23 — selectable en Campañas y submits en Documentos

- `views/campana_detalle.php` usa `ui_selectable_classes('chip')` y
  `ui_selected_attribute()` para “Todos” y estados. Se conservan permiso `ver`,
  estado `rst`, reset de página, query string y destino/swap HTMX.
- `views/documentos.php` normaliza los submits de subir, subir versión y
  guardar metadatos con `ui_button_classes('primary', 'sm')`. CoreFilePond,
  CoreSelect, handlers y permisos permanecen iguales.
- Contratos estáticos/runtime, PHP lint, auditoría y diff-check pasan. Auditoría
  acumulada 1141 → 1133, baseline intacta; selectable queda en cero. Smoke
  autenticado pendiente.
- Siguiente paso exacto: inspeccionar en `views/calendario.php` los tres
  enlaces/button findings estrictos (elemento, tamaño, navegación y parámetros)
  antes de componer `ui_button_classes()`; no cambiar rutas ni HTMX.

## Relevo 2026-09-23 — Fechas Core UI en Cotizaciones

## Relevo 2026-09-23 — Fechas Core UI en Cotizaciones

- `views/cotizaciones.php` normaliza `fd`/`fh` con `text/sm/auto`; CoreDatepicker
  auto-monta por `input[type=date]` y el placeholder mantiene el contexto de
  cada límite. La prueba runtime verifica valores ISO, `FormData` y destino
  HTMX. Helper/chips y exportación comparten la misma lógica.
- Contrato estático/runtime, CoreForm, guardas JS/UI y diff-check pasan.
  Auditoría 1147 → 1143, sin rebaseline; la vista queda sin hallazgos estrictos
  de campo. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los dos estados seleccionados `rst` en
  `views/campana_detalle.php` (Todos y estados de destinatario), verificando
  accesibilidad, URLs y swaps HTMX antes de reemplazar su estado pintado a mano.

## Relevo 2026-09-23 — CoreSelect y selectable en Agentes

- `views/agentes.php` adopta CoreSelect en cinco selects; periodo y NIF usan
  primitivas de campo y etiqueta enlazada. Tarjetas/tabla usan selectable
  segment/`aria-current`; acciones de cabecera, filas y PDF tienen
  primitivas/nombres accesibles. Alta/edición llama a `CoreSelect.sync()` tras
  el tick de Alpine para que estado y payload coincidan.
- Contrato estático/runtime conserva `age_save`, `age_delete`, permisos,
  valores, navegación HTMX y confirmación. CoreForm, guardas JS y primitivas
  pasan. Auditoría 1160 → 1147, sin rebaseline; vista sin hallazgos estrictos.
  Smoke autenticado pendiente.
- El relevo de Cotizaciones y su siguiente paso actualizado están arriba.

## Relevo 2026-09-23 — Primitivas y CoreSelect en Ajustes

- `views/ajustes.php` enlaza etiquetas/campos, normaliza acciones y usa
  CoreSelect native para booleanos/rol y PineUI para agentes desde 12 opciones.
  El toggle de módulos compone `ui-selectable--toggle`/`aria-pressed`.
- Los tests estático y runtime conservan `settings_save`, `module_toggle`,
  `trash_restore`, scheduler, FormData, permisos, confirmaciones y swaps HTMX.
  Guardas CoreForm, fragmentos JS y primitivas pasan; auditoría 1180 → 1160,
  sin rebaseline. Smoke autenticado pendiente.
- El relevo de Agentes y su siguiente paso actualizado están arriba.

## Relevo 2026-09-23 — CoreFilePond y primitivas en Importación

- `views/importacion.php` monta CoreFilePond para CSV/TXT con `storeAsFile`,
  una selección, 16 MB y sin preview de imagen; la elección de entidad usa la
  variante `choice`. Las cinco acciones manuales/dinámicas auditadas y la
  confirmación generada componen botones oficiales.
- Se preservan `entity` + `file` de `imp_preview`, token de `imp_commit`,
  acciones/descargas, permisos y recarga HTMX del historial. Contrato estático,
  runtime JSDOM, PHP/JS lint y auditoría pasan: módulo 1201 → 1180, sin
  rebaseline. Smoke autenticado pendiente.
- El relevo de Ajustes y el siguiente paso actualizado están arriba.

## Relevo 2026-09-23 — CoreSelect/CoreChoice en Renovaciones

- Los seis selects visibles montan CoreSelect; tipo (15 opciones) y agente usan
  PineUI buscable, y riesgo/ventana/canal/motivo mantienen el motor nativo.
  Las dos alternativas `outcome` y la casilla opcional `cancel_policy` componen
  CoreChoice. Las acciones Registrar/Guardar/Cerrar gestión adoptan botones
  `primary/sm` y `danger/sm`.
- Se conservan filtros GET, estado tras `htmx:afterSettle`, serialización de
  filtros y formularios, payloads `ren_contact`/`ren_status`/`ren_cancel` y
  permisos. Verificados: contrato estático, runtime CoreSelect/FormData,
  CoreForm/CoreChoice, parser JS/Alpine de módulos, auditorías y diff-check.
  Acumulado 1222 → 1201 (20 campos, 18 botones, 41 insignias, 5 seleccionados,
  1117 paletas), baseline intacta; cero hallazgos estrictos de campo/botón en
  esta vista. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los dos campos y tres botones de
  `views/ajustes.php` por elemento, binding, acción y permiso antes de
  normalizarlos. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — UIX de Portal Gestión

- Las URL pública y flash de activación, más el input generado en el modal de
  enlace, adoptan `ui_field_classes('text', 'sm', ..., 'mono')`. Se conservan
  readonly, selección/copiar, ancho y ubicación inline; la altura usa el
  escalón oficial `sm`. El filtro de estado monta CoreSelect nativo y “Cerrar”
  usa botón secundario oficial. El campo del modal serializa la variante por el
  puente reconocido por la guarda. Filtros HTMX, acciones `por_*` y permisos
  siguen iguales.
- Verificado: contrato estático, PHP lint, auditor estricto y `git diff --check`.
  Auditoría acumulada 1235 → 1222 (23 campos, 21 botones, 41 insignias,
  5 seleccionados, 1132 paletas), baseline intacta; cero hallazgos estrictos
  de campo/botón en esta vista. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los tres campos de
  `views/renovaciones.php` por tipo, binding, consumidor y geometría; no tocar
  los cuatro controles `sr-only` de `campana_form.php` (superficies
  `peer-checked` intencionales). Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — UIX de Compañías

- `views/companias.php` migra búsqueda/CIF a `text/sm`, checkbox visible a
  `choice`, acciones “Nueva”/“Guardar” a botones oficiales y vistas
  tarjetas/tabla a `ui-selectable` con `aria-current`. Filtros montan CoreSelect:
  estado `native`, catálogo de 15 productos con PineUI buscable. Las etiquetas
  de producto son chips seleccionables (`data-selected`); el input interno
  `sr-only` se conserva como estado nativo accesible. `cia_save`, permisos,
  productos, filtros y rutas permanecen iguales.
- Verificación: contrato estático, runtime JSDOM de CoreSelect y Alpine factory,
  PHP lint, auditoría y `git diff --check`. Acumulado 1252 → 1235 (26 campos,
  22 botones, 41 insignias, 5 seleccionados, 1141 paletas), sin rebaseline. La
  vista conserva un único hallazgo de campo: el checkbox `sr-only` de productos.
- El auditor compartido ya reconoce `ui-selectable`/`data-selected` como control,
  no como insignia; pasa su guarda sin ampliar el trinquete de excepciones.
- Siguiente paso exacto: clasificar los tres campos de
  `views/portal_gestion.php`; excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — CoreSelect en Clientes y Facturación

- `views/clientes.php` normaliza las dos acciones masivas de estado/agente con
  CoreSelect nativo, aplica `choice` a check-all/fila y botón `secondary/sm` a
  exportación de selección. El reset sincroniza el select fuente. Se preservan
  IDs, operaciones `cli_bulk`, permisos, exportación y swaps HTMX.
- Verificación de Clientes: contrato estático, runtime JSDOM, PHP lint y
  `git diff --check`. Auditoría acumulada 1265 → 1252 (29 campos, 23 botones,
  42 insignias, 7 seleccionados, 1151 paletas), baseline intacta; cero hallazgos
  estrictos de campo/botón en la vista.
- `campana_form.php` conserva cuatro inputs `radio/checkbox` `sr-only` cuyo
  hermano visual es la superficie `peer-checked`; la guía del core indica no
  migrarlos como campos visibles. Quedan documentados como excepción, sin
  cambio de comportamiento.

## Relevo 2026-09-23 — Primitivas/CoreSelect en Facturación y Ficha de Factura

- `views/facturacion.php` normaliza sus cuatro hallazgos y monta CoreSelect
  en los selects de filtro y el método de cobro. Preserva filtros GET, período,
  payload del cobro y permisos. `views/factura_detalle.php` normaliza cuatro
  campos y seis botones; CoreSelect mantiene los valores fuente de método y
  número de plazos. Cobro, anulación, fraccionamiento, cálculo estimado,
  permisos y acciones `fac_*` permanecen sin cambios.
- Verificación: pruebas estáticas y runtime JSDOM para ambas vistas, PHP lint,
  auditoría estricta y `git diff --check`. La auditoría del módulo baja 1302 →
  1265 (33 campos, 23 botones, 42 insignias, 7 seleccionados, 1160 paletas),
  sin rebaseline; ambas vistas quedan sin findings estrictos de campo/botón.
  Smoke autenticado pendiente.
- El ratchet general de primitivas sigue reportando únicamente la falta de
  baseline de `crm_gestion_obras` (1281 desvíos); no se tocó ese paquete ni su
  baseline.
- Siguiente paso exacto: clasificar los cuatro campos estrictos de
  `views/companias.php` por elemento, binding, consumidor, validación y
  geometría. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Primitivas en Menú Compartido de Exportación

- Hecho: `includes/export.php::cs_export_menu()` normaliza sus cinco campos y
  cuatro botones; CoreSelect nativo conserva el select `period` como fuente.
  Hidden extra fields (incluyendo arrays), periodo, fechas, defaults,
  `onchange`, formatos, POST/target y `cs_export_period()` siguen igual.
- Verificado con contrato de markup/serialización/períodos; auditoría UI 1323 →
  1302, baseline intacta; helper en cero campos/botones estrictos.
- Riesgo localizado, no corregido: 14 callers comparten el menú, pero
  `cia_export` y `age_export` no aplican los parámetros de periodo mostrados.
  Determinar en corte funcional qué fecha corresponde para Compañías/Agentes o
  si esas vistas deben ocultar el selector; no alterar ese comportamiento desde
  una migración visual.
- Siguiente paso exacto: clasificar los cuatro hallazgos de campo de
  `views/facturacion.php` por elemento, binding, filtro, permiso y geometría;
  seguirlos hasta `fac_export` y sus contratos HTMX antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Core UI/CoreSelect en Siniestros

- Hecho: cuatro controles auditados migran a `select/sm/auto` y `choice`; los
  seis selects de filtros/acciones masivas montan CoreSelect y agente es
  buscable. Status/priority bulk se resetean con `CoreSelect.setValue()`.
- Se mantienen filtros, pseudoestado “pendientes”, alcance por agente,
  operaciones/permisos `sin_bulk`, exportación y swaps HTMX.
- Verificación: contrato estático, runtime JSDOM, PHP lint, contratos UI y
  diff-check pasan. Auditoría 1336 → 1323, baseline intacta; vista sin
  hallazgos estrictos de campo/botón. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los cinco hallazgos de campo del helper
  `includes/export.php` por elemento, binding, forma serializada, permiso y
  geometría; trazar todas las vistas/acciones que consumen sus formularios
  antes de editar. Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Primitivas/CoreSelect en Informes

- Hecho: cinco controles usan primitivas UI; frecuencia y formato del overlay
  de programación montan CoreSelect tras su inserción. Los botones de
  exportar/programar y periodo usan variantes oficiales, indicando periodo
  activo con `aria-pressed`.
- Se conservan filtros/períodos GET, exportación POST, `rep_schedule`, permisos
  y payload (rep, periodo, frecuencia, destinatarios y formato).
- Verificación: contrato estático, runtime JSDOM, lint PHP, contratos UI y
  diff-check pasan. Auditoría 1351 → 1336, baseline intacta; smoke autenticado
  pendiente.
- Siguiente paso exacto: clasificar los cuatro hallazgos de campo de
  `views/siniestros.php` por elemento, binding, validación, permiso y geometría;
  seguirlos hasta sus consultas/acciones consumidoras antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Core UI/CoreSelect en Tickets

- Hecho: seis hallazgos de campo normalizados; todos los selects de filtros,
  bulk y modal montan CoreSelect. Los catálogos de cliente, agente, póliza y
  siniestro son buscables. El modal filtra vínculos por asegurado con
  `setOptions()`/`reset()`, preserva el catálogo cliente-entidad y descarta una
  selección incompatible al cambiar de cliente.
- Se conservan filtros, FormData de `tik_save`, permisos, operaciones
  `tik_bulk`, selección/IDs y navegación HTMX. Contrato estático y runtime
  cubren filtros, reset, búsqueda y `FormData` fuente.
- Verificación: PHP/JS lint, pruebas focales y core, audit UI y diff-check;
  auditoría acumulada 1371 → 1351, sin rebaseline. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los cinco hallazgos de campo de
  `views/informes.php` por elemento, binding, validación, permiso y geometría;
  seguirlos hasta sus consultas/acciones consumidoras antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Core UI/CoreSelect en Detalle de Ticket

- Hecho: seis controles migran a primitivas correctas; selects de estado,
  agente y vínculos póliza/siniestro usan CoreSelect (PineUI buscable para
  relaciones). Cinco botones manuales adoptan variantes UI oficiales.
- Se mantienen old/errors/`cs-invalid`, el `x-model="st"`, nota interna,
  transiciones, permisos, validación de cliente en vínculos y respuestas de
  `tik_reply`, `tik_status`, `tik_assign` y `tik_link`. Ninguna acción se editó.
- Verificación: contrato estático, runtime JSDOM, PHP lint, contratos de
  primitivas y `git diff --check` pasan. Auditoría 1393 → 1371, sin rebaseline;
  smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los seis hallazgos de campo de
  `views/tickets.php` por elemento, binding, validación, permiso y geometría;
  seguirlos hasta las acciones consumidoras antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Core UI/CoreSelect en Pólizas

- Hecho: seis campos auditados en `views/polizas.php` usan primitivas `select`,
  `text` y `choice`. Los siete selects (acciones bulk y filtros) montan
  CoreSelect; agentes/compañías son buscables con PineUI. Al ejecutar acciones
  masivas, `CoreSelect.setValue()` sincroniza reset fuente y trigger visible.
- Se conservan filtros GET, FormData, orden HTMX, permisos del manifiesto,
  selección de filas y payload/operaciones de `pol_bulk`; el reset mantiene el
  placeholder. Contrato estático y runtime JSDOM verifican ambos motores.
- Verificación: PHP/JS lint, pruebas focales, audit UI y `git diff --check`;
  auditoría acumulada 1407 → 1393 sin rebaseline. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los seis hallazgos de campo de
  `views/ticket_detalle.php` por elemento, binding, validación, permiso y
  geometría; seguirlos hasta la acción consumidora antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — Core UI en Formulario de Siniestro

- Hecho: los siete campos de `views/siniestro_form.php` usan variantes UI
  acordes al elemento; la póliza monta CoreSelect/PineUI y prioridad CoreSelect
  nativo. Cancelar y submit usan botones `secondary/md` y `primary/md`.
- Se mantienen `cs-invalid`, mensajes, opciones/selecciones, old, fechas
  acotadas por póliza, permiso `crear/editar`, payload `sin_save`, destino,
  `HX-Redirect` y swaps HTMX. Contrato estático cubre vista y acción.
- Verificación: PHP lint, contrato focal y `git diff --check` pasan. Auditoría
  acumulada 1421 → 1407, baseline intacta; no quedan hallazgos estrictos de
  campo/botón en esta vista. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los seis hallazgos de campo de
  `views/polizas.php` por elemento, binding, validación, permiso y geometría;
  seguirlos hasta la acción que los consume antes de editar. Excluir
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — contratos UI de Cumplimiento DGSFP/RGPD

- Hecho: `views/cumplimiento.php` normaliza los nueve hallazgos de campo:
  checks de selección, filtro de asegurado, registro DGSFP, upload opcional y
  fechas de firma/consentimiento. Todos los selects visibles montan CoreSelect;
  los catálogos de asegurados/pólizas usan PineUI. La edición aplica los valores
  después del reset asíncrono del core.
- El adjunto pasa a CoreFilePond con `storeAsFile`, un fichero, allowlist
  permitido y máximo 20 MB, igual que `cs_file_store()`. Se retira la dropzone
  drag/drop paralela. Acciones de cabecera, fila, bulk y submits usan variantes
  oficiales; navegación no-action y enlaces de entidad mantienen su semántica.
- Se conservan acciones `cum_save`, `cum_sign`, `cum_gdpr_bulk`,
  `settings_save`, sus permisos/payloads y los destinos/swap HTMX.
- Verificado: prueba contractual estática, runtime JSDOM de CoreSelect y
  CoreFilePond, PHP/JS lint y auditoría UI acumulada 1468 → 1421 (80 campos,
  36 botones, 42 insignias, 7 seleccionados y 1256 paletas), baseline intacta.
  La vista queda sin hallazgos estrictos de campo/botón; persisten tonos de
  paleta que requieren triage separado. Smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los siete hallazgos de campo de
  `views/siniestro_form.php` por elemento, binding, validación, permiso y
  geometría; seguirlos a `actions/sin_save.php` antes de cambiar markup.
  Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — CoreSelect/CoreFilePond en Gestión Documental

- Hecho: `views/documentos.php` adopta CoreSelect para filtros, acciones
  masivas, tipos documentales y seis selects de vínculos. FilePond usa la
  primitiva CoreFilePond en ambas cargas con `storeAsFile`, 20 MB y el allowlist
  previo. El evento core prefija el título y se elimina la capa drag/drop
  duplicada.
- La edición hidrata sus cuatro selects después del reset asíncrono de
  CoreSelect. Se conserva filtro HTMX (`#cs-doc-region`, `outerHTML`), nombres,
  payloads, acciones/permisos y recargas. La limpieza de acciones masivas
  actualiza el select fuente.
- Se corrigió además la misma carrera de `form.reset()` en `csTaskOpen()`; la
  prueba de Tareas ahora espera el tick del reset core antes de inspeccionar
  FormData.
- Verificado: contrato estático y runtime JSDOM de Documentos, runtime JSDOM de
  Tareas, PHP lint y auditoría UI 1502 → 1468 (89 campos, 39 botones, 42
  insignias, 7 seleccionados y 1291 paletas), baseline intacta. Smoke
  autenticado/HTMX pendiente.
- Siguiente paso exacto: clasificar los nueve hallazgos de campo en
  `views/cumplimiento.php` por tipo, binding, validación, permiso y geometría;
  leer sus acciones/consumidores antes de migrar. Mantener fuera
  `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — selector remoto de cotización y CoreSelect en tareas

- Hecho: el cliente de `views/cotizacion_form.php` ahora usa el `<select>`
  fuente CoreSelect/PineUI. El listener de búsqueda queda en el formulario,
  llama el `cli_search` existente, conserva opciones seleccionadas al cambiar
  resultados y descarta respuestas tardías. `client_id` vuelve a ser un único
  campo nativo; se mantienen preselección, prospecto, error accesible y
  `FormData`.
- `includes/mod_tareas.php` normaliza sus diez campos por variante; los seis
  selectores declaran CoreSelect y agente/cliente usan búsqueda PineUI local.
  `setV()` sincroniza valores de edición con la etiqueta visible; validación y
  limpieza de errores alcanzan el trigger accesible. Se conservan nombres,
  opciones, acción `task_save`, permisos y recarga. En `views/tareas.php` las
  tres acciones masivas adoptan CoreSelect; el handler restablece también el
  trigger tras ejecutar `task_bulk`. Se normalizan fecha de filtro y checkbox
  de selección por fila; el checkbox circular de completar conserva su estilo
  semántico de estado.
- Auditoría de UI del módulo: 1540 → 1502 (99 campos, 39 botones, 42
  insignias, 7 seleccionados y 1315 paletas), sin rebaseline. Pasan las pruebas
  focales estáticas y JSDOM, lint PHP/JS y `git diff --check`; no hubo smoke
  autenticado.
- Siguiente paso exacto: clasificar los diez hallazgos de
  `views/documentos.php` del informe `php scripts/audit_module_ui_primitives.php
  correduria_seguros --strict` (filtros, subida, metadatos y vínculos), leer sus
  consumidores CoreFilePond/CoreSelect/HTMX y migrar solo los controles cuyo
  contrato quede demostrado. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — primitivas UI de Formulario de Cotización

- Hecho: `views/cotizacion_form.php` normaliza diez cajas según tipo y
  geometría; capital mensual calculado usa `text/sm` con superficie neutral.
  Conserva las ocho claves `cs-invalid`, `old`, validación, el repetidor
  Alpine, cálculo de mensualidad, llamadas a `cli_search` y `cot_save`/HTMX.
  El radio `opt_recommended` queda fuera de `choice`: es `sr-only` y Alpine
  refleja la selección en la etiqueta visible.
- Las cuatro acciones del auditor y las acciones añadir/quitar opción y quitar
  cliente usan las primitivas oficiales. Auditoría acumulada 1574 → 1540 (114
  campos, 39 botones, 42 insignias, 7 seleccionados y 1338 paletas), baseline
  intacta. Pasan test focal, PHP lint, auditoría estricta, contratos core y
  `git diff --check`; no hubo smoke autenticado.
- Pendiente de contrato: el buscador de clientes usa su propia lista remota y
  conserva `client_id` en Alpine; CoreSelect documenta catálogo PineUI local y
  `setOptions`, pero no una capa de búsqueda remota. No se sustituyó el widget
  ni sus botones de resultado sin verificar rehidratación, validación visible,
  teclado y `FormData`.
- Siguiente paso exacto: contrastar este buscador remoto con CoreSelect/CorePines
  y fijar una ruta compatible (o una extensión necesaria) que preserve el
  `client_id` autoritativo, errores, teclado y HTMX. Después continuar con los
  10 campos de `includes/mod_tareas.php`. Mantener fuera `modules_lab/` y
  `docker/`.

## Relevo 2026-09-23 — primitivas UI de Detalle de Siniestro

- Hecho: `views/siniestro_detalle.php` migra 12 cajas a `select`, `text` y
  `textarea` según elemento y geometría; mantiene los diez marcadores
  `cs-invalid`, Alpine y repoblado `old`. Las acciones de gestión, estado y
  peritación conservan sus nombres, payloads, permisos y swaps HTMX.
- Las tres acciones visibles migran a las primitivas; Imprimir y Eliminar,
  construidos como HTML concatenado en el encabezado y omitidos por el auditor,
  también adoptan `secondary/sm` y `danger/sm`. Auditoría acumulada 1597 →
  1574 (124 campos, 43 botones, 42 insignias, 7 seleccionados, 1358 paletas),
  baseline intacta. Pasan prueba focal, PHP lint, pruebas core de primitivas y
  `git diff --check`. No hubo smoke autenticado.
- Siguiente paso exacto: clasificar los 11 campos de
  `views/cotizacion_form.php` por tipo, binding, validación y geometría antes
  de migrarlos. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — primitivas UI de Formulario de Factura

- Hecho: once cajas normalizadas a `text`, `select` y `textarea`; ambos campos
  calculados readonly adoptan la primitive en superficie neutral. Se elimina
  la clase de etiqueta mal aplicada a Total. Dos botones del pie adoptan
  variantes oficiales y `inline-flex`. Se conservan formato es-ES, `cs-invalid`,
  datos iniciales/`old`, precarga cliente, filtro de póliza, cálculo IVA/total y
  contrato `fac_save`/HTMX. `invoice_type` sigue como radio `sr-only` cuya tarjeta
  hermana pinta la selección; excepción documentada.
- Verificado: prueba focal, lint PHP, auditoría estricta y `git diff --check`.
  Factura: 12 hallazgos de campo → 1 excepción de estado; botones 2 → 0. Módulo
  1617 → 1597 (136 campos, 46 botones, 42 insignias, 7 seleccionados, 1366
  paletas). Baseline intacta; no hubo smoke autenticado.
- Siguiente paso exacto: clasificar los 11 campos de
  `views/cotizacion_form.php` por tipo, binding, validación y geometría antes
  de migrarlos. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — primitivas UI de Formulario de Campaña

- Hecho: diez controles con caja normalizados (`text`, `select`, `choice` y
  `textarea` monoespaciado); cuatro acciones visibles migradas. Los cuatro
  valores `sr-only` que pintan spans/cards hermanos se mantienen como estado,
  con excepción contractual anotada en el marcado. Se conservan validaciones,
  selección de segmentos, filtros/destinatarios, Alpine, callback de preview/
  variables, envío/programación y contrato `cam_save`/HTMX.
- Verificado: prueba focal, lint PHP, auditoría estricta y `git diff --check`.
  Campaña: 14 hallazgos de campo → 4 excepciones de estado; cuatro botones → 0.
  Módulo 1646 → 1617 (147 campos, 48 botones, 42 insignias, 7 seleccionados,
  1373 paletas), baseline intacta. No hubo smoke autenticado.
- Siguiente paso exacto: clasificar los 12 campos y dos botones de
  `views/factura_form.php` por elemento, binding, consumidor, validación y
  geometría antes de migrar un lote. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — primitivas UI de Formulario de Cliente

- Hecho: 20 controles visibles migrados por variante; los dos botones del pie
  también adoptan la primitive. Se conservan `cs-invalid`, `name`/valores,
  `old`, tipo particular/empresa, validación on-blur, defaults, Alpine y
  respuesta `cli_save` con HTMX. El radio `client_type` queda excluido por ser
  `sr-only` con superficie visible hermana `peer-checked`; excepción anotada en
  vista y README conforme a `STACK_CORE_UI.md`. La fecha RGPD opcional conserva
  ancho intrínseco; el pie de Cliente y el que ya se había migrado en Póliza
  componen `inline-flex` fuera de `ui_button_classes()`.
- Verificado: prueba focal, lint PHP, auditoría estricta y `git diff --check`.
  Los 20 controles visibles quedan migrados; el radio `client_type` es la única
  excepción `sr-only` declarada. Módulo 1676 →
  1646 (157 campos, 52 botones, 42 insignias, 7 seleccionados, 1388 paletas).
  Baseline intacta; no hubo smoke autenticado. `validate_module_manifests.php`
  sigue fallando fuera del alcance por `crm_gestion_obras` sin baseline propio
  (1281 desviaciones); no se tocó ni rebaselinó ese módulo.
- Siguiente paso exacto: clasificar los 14 campos y cuatro botones de
  `views/campana_form.php` por elemento, binding, consumidor, validación y
  geometría antes de migrar un lote. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — primitivas UI de Formulario de Póliza

- Hecho: `views/poliza_form.php` migra 23 controles a `select`, `text`,
  `choice` o `textarea`; el número de póliza declara la familia `mono`. Los 21
  controles con clave de validación conservan `cs-invalid`. Nombres, valores,
  errores/`old`, bindings Alpine, coberturas, cálculo readonly, validación
  asíncrona y `pol_save` con su navegación HTMX se mantienen. Los controles del
  pie usan `ui_button_classes('secondary', 'md')` y `ui_button_classes('primary',
  'md')`; se retienen href/HTMX, submit, icono y texto condicional.
- Verificado: test focal, lint PHP, guards UI de campos y botones, y
  `git diff --check`. Vista: 23 campos y 2 botones → 0; módulo 1709 → 1676
  (177 campos, 54 botones, 42 insignias, 7 seleccionados, 1396 paletas).
  Baseline intacta. No hubo smoke autenticado.
- Siguiente paso exacto: clasificar los 21 controles de
  `views/cliente_form.php` por elemento, binding, consumidor, validación y
  geometría antes de migrar un lote pequeño. Mantener fuera `modules_lab/` y
  `docker/`.

## Relevo 2026-09-23 — variantes UI de Comunicaciones

- Hecho: `views/comunicaciones.php` adopta variantes correctas para 28 campos
  con caja entre los filtros y los formularios de registro, planificación,
  plantillas y automatizaciones. El enlace iconográfico Editar adopta además la
  primitiva `ghost` compacta. Se mantienen filtros, nombres/valores, roles,
  validaciones, selección inicial, `FormData`, handlers y swaps/rutas HTMX.
- El único campo que el auditor aún señala es `cs-auto-toggle`, checkbox
  `sr-only` cuyo hermano visual recibe el estado. Se deja sin clase de `choice`
  conforme a la excepción explícita de `STACK_CORE_UI.md` § «Cuando NO migrar».
- Verificado: test focal, lint de vista/prueba, auditor de módulo (1760 → 1728;
  201 campos, 61 botones, 42 insignias, 7 seleccionados, 1417 paletas), y luego
  las cinco acciones; resultado final 1713 (201 campos, 56 botones, 42
  insignias, 7 seleccionados, 1407 paletas). El input visible de
  `cs_client_combobox()` también migra a `text/sm`, preservando espacio de lupa,
  hidden `client_id`, búsqueda delegada y selección; total final 1709 (200
  campos, 56 botones, 42 insignias, 7 seleccionados, 1404 paletas). Baseline
  intacta. Pasan prueba focal, guards de primitivas, lint y `git diff --check`;
  smoke autenticado pendiente.
- Siguiente paso exacto: clasificar los 23 campos restantes de
  `views/poliza_form.php` por elemento, binding, endpoint y geometría antes de
  migrarlos por un lote pequeño. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-23 — variantes UI de Comisiones

- Hecho: `views/comisiones.php` adopta `ui_field_classes()` para las 16 cajas
  detectadas, con variante `choice`/`text`/`select` por elemento. Se corrigió el
  campo mensual que usaba clases de etiqueta, y el enlace Editar que llevaba
  una primitive de campo. Cinco acciones consumen `ui_button_classes()`.
- Se mantienen nombres/valores, anchos de columnas inline, filtros/debounce,
  checkboxes y su selección, `x-model`/`x-for` de tramos, acciones, URLs,
  permisos y comportamiento de swap.
- Verificado: esta vista 16 → 0 campos, cinco → 0 botones y paleta 45 → 32;
  módulo 1794 → 1760 (229 campos, 61 botones, 42 insignias, 7 seleccionados,
  1421 paletas). Sin rebaseline. Contrato focal, PHP lint, guards de primitivas
  y `git diff --check` pasan. Sin smoke autenticado.
- Siguiente paso exacto: clasificar los 29 campos de
  `views/comunicaciones.php` por elemento, binding, endpoint y geometría; migrar
  solo los que conserven sus contratos. Mantener fuera `modules_lab/` y `docker/`.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php correduria_seguros`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
