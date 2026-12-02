# CORECONS · CRM vertical para empresas de construcción y reformas
## BUILD SPEC — contrato de generación (leer ANTES de escribir código)

Módulo NEXGESTION slug `crm_gestion_obras`, prefijo de vistas `obras_`, prefijo de
tablas `go_`, prefijo de funciones `go_`. UI 100% en español. Formatos es-ES:
fechas `DD/MM/YYYY` (`go_date_es`), dinero `1.500,00 €` (`go_money`),
porcentajes `12,50%` (`go_pct`). En BD siempre ISO (`Y-m-d`) y decimales con punto.

**Referencia de patrones (LEER estos ficheros como plantilla, son el estándar):**
- `/workspace/correduria_seguros/views/renovaciones.php` (listado con filtros+export+partial)
- `/workspace/correduria_seguros/views/dashboard.php` (KPIs + charts + auto-refresh)
- `/workspace/correduria_seguros/actions/` (cualquier acción: bootstrap, validación, retorno)
- `/workspace/crm_gestion_obras/includes/ui.php` (componentes go_* ya creados: úsalos SIEMPRE)
- `/workspace/crm_gestion_obras/includes/helpers.php` (catálogos y utilidades; NO redefinir)
- `/workspace/crm_gestion_obras/includes/engine.php` (motor de precios e integraciones)
- `/workspace/EXTERNAL_DEV_GUIDE.md` y `/workspace/STACK_CORE_UI.md`

## Reglas duras

1. **NO implementar roles/permisos/seguridad propios**: el core NEXGESTION ya los
   provee. Las vistas llaman `go_require('ver')` (stub en `includes/permissions.php`)
   y las acciones quedan cubiertas por el bootstrap de `helpers.php` (patrón
   correduria: solo actúa bajo `/modules/crm_gestion_obras/actions/` en producción).
   No crear pantallas de usuarios/roles/backup/cifrado.
2. **Contrato de acciones del router** (`/workspace/router.php`):
   - Acción que devuelve `array` → con HX-Request o Accept:text/html se usa como
     flash `$module_action_result` y se re-renderiza la vista; con fetch JSON
     (Accept: application/json) el router lo emite como JSON y sale.
   - Acción que emite su propio body (PDF/CSV/HX-Redirect) → `return;` (no-array)
     tras emitir. NUNCA `echo json_encode(...)` + `return array` (doble JSON).
   - Éxito de formulario de página completa → `header('HX-Redirect: router.php?view=...&saved=1'); return;`
     Errores de validación → `return ['errors'=>[campo=>msg], 'old'=>$_POST]` y la
     vista pinta errores inline con `go_field_error()` + repobla con `old`.
3. **Vistas**: empiezan con docblock explicando qué hacen, luego
   `require_once __DIR__ . '/../includes/ui.php';` (+ `export.php`, `engine.php`
   si aplica), `go_require('ver');`, `$flash = $module_action_result ?? null;`.
   Sin `require db.php` (el router ya lo cargó; `$pdo` es global de scope).
   Root: `<div data-module-root="crm_gestion_obras" ...>`.
4. **Listados**: búsqueda en tiempo real sin perder foco → el form de filtros vive
   FUERA de la región y dispara
   `hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"`
   sobre `router.php?view=X&partial=table`, target la región `#go-<x>-region`
   swap outerHTML. La vista, si `($_GET['partial']??'')==='table'`, renderiza SOLO
   la región y `return;`. Paginación 25/pág con `go_pagination()`. Orden por
   columna con `go_th()`. Chips de filtros activos `go_chips()`. KPIs clicables.
5. **JS**: delegación de eventos en `document` (HTMX reemplaza el DOM), guards
   `if (window.__goXInit) return; window.__goXInit = true;` y
   `<script data-fragment-script="go-...">`. Alpine para estado local. Charts:
   `<div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfg)) ?>" style="min-height:240px">`
   (el shell auto-monta). Iconos lucide `<i data-lucide="...">` (no bindear con :data-lucide).
6. **Exports**: menú `go_export_menu()` → acción con `go_export_emit($formato, $nombre, $cabecera, $filas, $meta)`
   (CSV/XLS/PDF-print) + periodos mes/año/rango/filtrado con `go_export_period()`.
   Form POST target=_blank. La acción de export NO devuelve array (emite y `return;`).
7. **Confirmaciones** antes de eliminar/descartar (Alpine `confirm()` o modal),
   toasts vía `window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg,type}}))`
   o `go_saved_toast()` con `&saved=1`.
8. **Nada inventado**: todo precio que muestre el motor lleva su `fuente_precio`
   visible (proveedor/rrhh/catalogo/historial/banco/manual). Si no hay dato real,
   el precio queda 0 y fuente 'manual' — jamás un número mágico.
9. **php -l limpio** en todo fichero. El PHP del sandbox NO tiene mbstring
   (db.php trae polyfill) ni permite `php -S` (probar con harness CLI).
10. Auditoría: mutaciones relevantes llaman `go_audit($modulo, $entidad, $id, $accion, $campo, $old, $new)`.
11. Notificaciones: `go_notify($userId, $tipo, $titulo, $mensaje, $link)`.

## Arquitectura de integración (la columna vertebral)

**El módulo estrella es Presupuestos IA**: consolida en vivo precios reales del
resto de dominios. El resto de módulos ALIMENTAN el motor:

```
Leads → Oportunidad → [pre_save] Presupuesto (partidas con precio consolidado en vivo)
                         │ go_consolidar_presupuesto(): por partida
                         │   material → go_precio_material(): 1º tarifa proveedor preferida/más
                         │       reciente (go_tarifas), 2º catálogo propio (go_catalogo),
                         │       3º histórico de presupuestos aceptados (media por código),
                         │       4º banco externo (go_precios). Devuelve [precio, fuente, proveedor_id]
                         │   mano de obra → go_coste_hora(categoria): coste_hora_real de
                         │       go_categorias (recalculado desde fichajes/partes) o convenio
                         ▼
   [pre_aceptar] → go_presupuesto_aceptar(): crea go_obras (OBR-…, importe_contratado=PEC)
                   + baseline financiero + pedidos borrador agrupados por proveedor
                   (líneas de material del presupuesto) + notifica
                         ▼
   Ejecución: partes/fichajes → go_coste_add(obra, 'mano_obra', …)
              pedidos recibidos / facturas proveedor → go_coste_add(obra, 'materiales', …)
              hitos subcontrata pagados → go_coste_add(obra, 'subcontratas', …)
                         ▼
   go_costes = libro mayor del coste real por obra/partida/categoría
   Financiero: desviación = coste real acumulado vs baseline (umbral → alerta+riesgo)
   Certificación por hito → factura parcial → tesorería
   Postventa: obra entregada → garantías activas; incidencias reabren 360 del cliente
   IA: riesgos (retraso/sobrecoste/calidad) por reglas sobre datos reales
```

Funciones del motor (en `includes/engine.php`, ya definidas — usarlas, no duplicar):
`go_precio_material`, `go_coste_hora`, `go_consolidar_partida`,
`go_consolidar_presupuesto`, `go_calc_totales`, `go_recalc_presupuesto`,
`go_presupuesto_aceptar`, `go_coste_add`, `go_coste_real_obra`,
`go_desviacion_obra`, `go_obra_progreso`, `go_recalcular_coste_hora`,
`go_riesgos_calcular`, `go_lead_score`, `go_resumen_ia_presupuesto`.

## Esquema de datos

El esquema completo vive en `db/install.sqlite.sql` (leerlo; es la verdad).
Tablas: go_settings, go_notificaciones, go_auditoria, go_leads, go_interacciones,
go_oportunidades, go_preventas, go_presupuestos, go_presupuesto_capitulos,
go_presupuesto_partidas, go_precios, go_obras, go_crono_tareas, go_tareas,
go_subcontratas, go_subcontrata_hitos, go_documentos, go_incidencias,
go_incidencia_acciones, go_certificaciones, go_facturas, go_tesoreria, go_avales,
go_costes, go_trabajadores, go_categorias, go_fichajes, go_partes, go_ausencias,
go_epis, go_prl, go_proveedores, go_materiales, go_tarifas, go_tarifa_historial,
go_pedidos, go_pedido_lineas, go_riesgos, go_paneles, go_mercado, go_sentimientos,
go_catalogo, go_plantillas, go_plantilla_partidas.
Clientes = tabla core `clients` (id, name, phone, email, address, nif).
Numeración: `go_next_number($pdo,'PRE'|'OBR'|'CERT'|'FAC'|'OC'|'INC')` → `PRE-2026-0001`.

## Especificación por dominio (vistas → acciones)

### D1 · Presupuestos IA (el módulo potenciado)
- `presupuestos.php` (obras_presupuestos): listado Nº, cliente, tipo obra, PEC,
  estado (borrador/enviado/aceptado/rechazado/caducado), válido hasta, versión,
  fecha. KPIs: generados mes, importe PEC total, ratio aceptación, ticket medio.
  Filtros estado/tipo/cliente/importe/fechas. Bulk estado/export. Acciones fila:
  ver, editar, duplicar (nueva versión), enviar, eliminar. Export completo.
- `presupuesto_form.php` (obras_presupuesto_form): asistente 5 pasos (Alpine,
  pasos client-side; un único pre_save al final o guardado borrador):
  1 datos generales (cliente, tipo obra, origen, validez, plantilla opcional) ·
  2 memoria de calidades opcional (pre_memoria: sube fichero y auto-extrae
  capítulos/partidas — extracción por palabras clave del texto, honesta: si no
  reconoce nada lo dice) · 3 capítulos y partidas (cada partida llega con precio
  consolidado y su fuente visible) · 4 márgenes GG% (def 13), BI% (def 6),
  indirectos%, margen → PEM/PEC recalculan en vivo (JS + go_calc_totales) ·
  5 revisión y generar.
- `presupuesto_detalle.php` (obras_presupuesto_detalle): cabecera (nº, cliente,
  estado, PEM/GG/BI/PEC), editor de partidas por capítulos (añadir capítulo/
  partida, editar inline, reordenar, eliminar), botones [Consolidar precios en
  vivo] (pre_consolidar → recalcula todo y muestra qué cambió), [Comparar
  proveedores] por material (pre_comparar JSON → modal), [Simulador what-if]
  (pre_simular: cambia cantidad/margen/proveedor y ve el PEC al vuelo, sin
  persistir), historial de versiones (parent_id), desviación vs real si tiene
  obra, log de cambios, [Enviar], [Aceptar] (pre_aceptar → crea obra+baseline+
  pedidos y redirige a la obra), [PDF], [Duplicar].
  Cada partida muestra badge de fuente de precio.
- `banco_precios.php` (obras_banco_precios): banco propio + importados
  (fuente propio/bc3/fiebdc/preoc). Import BC3 (parser simple de líneas ~C|~D o
  CSV; documentar formato aceptado), export, CRUD.

### D2 · CRM Comercial
- `leads.php`: listado (nombre, canal, tipo proyecto, zona, clasificación IA
  hot/warm/cold con badge, estado, agente, fecha). Alta/edición en modal o form
  inline. Validación: nombre + (teléfono o email). Descartar pide motivo.
  Bulk asignar agente/estado. Convertir → crea oportunidad y va al pipeline.
  Clasificación automática al guardar (go_lead_score: reglas sobre presupuesto
  estimado, canal, tipo, interacciones).
- `lead_detalle.php`: ficha + score + probabilidad, timeline de interacciones,
  notas, presupuestos solicitados, botones: convertir, solicitar presupuesto,
  redactar email IA (pre-rellena asunto/cuerpo desde plantilla + datos del lead),
  registrar llamada/visita.
- `pipeline.php`: kanban etapas Contacto→Visita/Medición→Presupuesto→Negociación→
  Firma. Drag&drop (fetch SIN cabecera HX-Request para recibir JSON y revertir
  con alert si error — patrón docuinmo). Card: cliente, tipo obra, importe,
  agente, días en etapa (alerta >21 días = cuello de botella, borde ámbar).
  Toggle kanban/tabla. Ganada → ofrece crear presupuesto/preventa; perdida pide
  motivo. Filtros agente/tipo/importe.
- `preventas.php`: reservas con señal: cliente, condiciones, importe señal,
  forma de pago, estado (pendiente/confirmada/cancelada), generar contrato
  preliminar (PDF con datos de empresa de go_settings), recordatorios.
- `clientes.php` + `cliente_detalle.php` (360°): unifica interacciones (llamadas,
  emails, visitas, whatsapp), obras pasadas, presupuestos, incidencias postventa,
  facturas. Detección de inactividad (>180 días sin interacción) → botón campaña
  reactivación (crea interacción tipo campaña + notificación al agente).

### D3 · Proyectos y Obras
- `proyectos.php`: listado nº OBR, nombre, cliente, tipo, fechas, % progreso
  (barra), estado (planificación/ejecución/parada/terminada/entregada), jefe de
  obra. KPIs: activas, % medio, retrasadas (fin previsto < hoy y no terminada),
  contratado total, incidencias abiertas.
- `proyecto_form.php`: alta/edición; si nace de presupuesto aceptado llega
  auto-rellenada. Validaciones: nombre+cliente+fecha inicio; fin > inicio.
- `proyecto_detalle.php`: panel con tabs (`?tab=`): resumen (cabecera, progreso,
  presupuesto origen y partidas), cronograma (Gantt CSS: filas=tareas, barras
  posicionadas por fecha con grid; drag simple opcional, edición por form;
  dependencias, hitos, alerta de desviación), tareas (CRUD, prioridad, estado,
  responsable), subcontratas (contratos, hitos de pago → al pagar imputa coste,
  evaluación puntualidad/calidad 1-5), documentos (subida a storage/, tipo,
  versión — versión = fila nueva con version+1, historial visible), incidencias
  (evidencias, geolocalización texto, responsable, estado), costes (planificado
  vs real por categoría, con chart y desglose del libro go_costes). Botón
  [Generar certificación] → cert_save prellenado. Todas las forms de tabs llevan
  `&tab=<tab>` en la URL de acción para no rebotar (patrón docuinmo).
- Lecciones aprendidas: informe agregado de incidencias por tipo/obra (inc_lecciones).

### D4 · Control Financiero
- `finanzas.php`: por obra: baseline (PEC), coste real acumulado (go_costes),
  desviación € y %, umbral editable, estado (en presupuesto/en riesgo/desviada).
  Detalle expandible: desglose por categoría, chart planificado-vs-real,
  simulador de escenarios (inflación % sobre materiales pendientes).
- `certificaciones.php`: CERT-…, obra, fase/hito, % completado, valor, evidencias,
  estado (emitida/facturada). [Certificado PDF], [Emitir factura parcial]
  (cert_facturar → crea go_facturas emitida ligada).
- `facturas.php` + `factura_form.php`: emitidas y recibidas (tab), nº FAC-…,
  cliente/proveedor, obra, base, IVA (10/21), total, forma pago, estado
  (emitida/pagada/vencida/rectificada), vencimiento. Rectificar crea factura R-
  negativa ligada. PDF con marca de empresa. Al pagar factura recibida → coste
  real si tiene obra y no vino ya de pedido (evitar doble imputación: si la
  factura referencia pedido ya recibido, no re-imputar).
- `tesoreria.php`: movimientos (pago/cobro/depósito) previstos y realizados,
  cash-flow chart mensual (realizado + previsto), avales y fianzas con
  vencimiento/renovación/liberación. Cobros pendientes desde facturas emitidas.

### D5 · RRHH y Partes
- `trabajadores.php` + `trabajador_detalle.php`: ficha, categoría/oficio, coste/
  hora, estado, historial de horas imputadas, ausencias, EPIs, formación PRL.
- `fichajes.php`: horas por trabajador y obra/partida, tipo normal/extra.
  Al guardar → go_coste_add mano_obra (horas × coste_hora de la categoría).
- `partes.php`: partes diarios (trabajador, obra, fecha, tareas, horas,
  materiales, observaciones), estado pendiente/validado. `parte_sync` simula la
  app de campo: idempotente por `sync_uid` (recibir el mismo uid dos veces NO
  duplica). Validar un parte genera el fichaje/coste si no existía.
- `costes_mo.php`: coste/hora real por categoría (convenio vs real calculado
  desde fichajes+partes), ajuste manual con justificación (auditado), botón
  recalcular. Es LA fuente del motor para mano de obra.
- `ausencias.php`: vacaciones/baja/permiso + calendario laboral mensual (grid).
- `prl.php`: EPIs entregados y formaciones PRL con caducidad (alerta ≤30 días).

### D6 · Compras y Proveedores
- `proveedores.php` + `proveedor_detalle.php`: ficha, condiciones pago,
  puntualidad y calidad (1-5 estrellas), tarifas vigentes, historial de precios,
  pedidos y facturas del proveedor.
- `tarifas.php`: tarifa vigente por material×proveedor + histórico (variación %
  con flecha), alerta de subida (>5% genera notificación — lo hace tarifa_save).
  ES la fuente en vivo del motor.
- `comparador.php`: por material, tarifas de todos los proveedores ordenadas,
  sugerencia óptima (precio + puntualidad + calidad ponderados — fórmula visible),
  marcar preferido.
- `pedidos.php` + `pedido_detalle.php`: OC-…, proveedor, obra, líneas, estado
  borrador→enviado→recibido→facturado. [Generar desde presupuesto] (ya los crea
  pre_aceptar como borrador). Recibir → imputa coste materiales a la obra.
- `facturas_proveedor.php`: registro, condición de pago (a entrega/hito), ligada
  a pedido, marcar pagada → movimiento tesorería.

### D7 · Postventa y Garantías
- `postventa.php` + `postventa_detalle.php`: incidencias INC-… ambito postventa
  (cliente, obra origen, tipo defecto, evidencias, responsable, estado,
  vencimiento, resolución). Historial auditable de acciones. Cerrar → notifica
  (registro en interacciones del cliente 360).
- `garantias.php`: por obra: acabados (1 año), instalaciones (3), estructural
  (10, LOE) — se activan al entregar obra. Vencimientos próximos.
- Informe de quejas recurrentes (pv_informe): patrón por tipo/material sobre el
  histórico + propuestas.

### D8 · IA y Analítica (transversal, lee de todo)
- `ia_paneles.php`: panel personalizable: widgets seleccionables (ventas,
  costes por obra, avance, satisfacción/sentimiento), guardado por usuario en
  go_paneles.widgets_json, reordenar (arriba/abajo), auto-refresh (hx-trigger
  every 60s sobre partial), export.
- `ia_riesgos.php`: riesgos activos por obra (retraso/sobrecoste/calidad) con
  probabilidad y recomendación, generados por go_riesgos_calcular (reglas sobre
  datos reales: tareas vencidas, desviación, incidencias repetidas). Umbrales
  configurables, marcar gestionado.
- `ia_mercado.php`: datos de mercado por zona (go_mercado, sembrado como fuente
  externa simulada y etiquetado como tal): €/m², tendencia, demanda; comparador
  de zonas; export.
- `ia_asistente.php`: asistente interno de consultas en lenguaje natural sobre
  la BD (ia_chat): intents por patrón (estado de presupuesto X, cuándo se
  entrega obra Y, coste de obra Z, leads calientes…) con respuestas desde SQL
  real; si no entiende, lo dice y lista lo que sabe hacer. Config del chatbot
  externo (textos) en go_settings.
- `ia_sentimiento.php`: clasificación de comunicaciones/encuestas (léxico
  positivo/negativo es-ES sobre go_interacciones y go_sentimientos), temas
  recurrentes, tendencia temporal.
- Informe en lenguaje natural (ia_informe): salud financiera por obra en texto
  generado desde métricas reales.

### D9 · Configuración (capa base; SIN usuarios/roles/seguridad)
- `config.php`: datos de empresa (nombre, CIF, dirección, teléfono, email, logo
  URL, condiciones comerciales, textos legales) en go_settings; parámetros
  generales (GG/BI/indirectos por defecto, umbral desviación por defecto, IVA
  por defecto, días alerta). Vista previa de marca en documentos.
- `catalogo.php`: catálogo propio de precios (código, descripción, unidad,
  precio, categoría) + import CSV + export. Fuente del motor (prioridad 2).
- `plantillas.php`: plantillas de presupuesto por tipo de obra con capítulos/
  partidas predefinidos y márgenes por defecto; duplicar; usadas por el wizard.

### D0 · Dashboard global (obras_dashboard)
KPIs de todos los dominios (leads nuevos, pipeline €, ratio conversión,
presupuestos mes + ratio aceptación, obras activas y retrasadas, desviación
media, cobros pendientes, horas mes, incidencias abiertas, riesgos activos).
2-3 charts (funnel etapas, presupuestos/mes, cash-flow). Listas de alertas
(notificaciones recientes, vencimientos). Auto-refresh cada 60s vía dash_data
o partial. Selector de periodo (día/semana/mes/año/rango) que afecta a KPIs.

### Portal público (public/portal.php, alias obras/portal)
Acceso por email de cliente (demo: selector). Ve: estado y progreso de sus
obras, sus presupuestos (con aceptación digital simple: botón aceptar → llama
al mismo flujo pre_aceptar), sus facturas, sus garantías, y crear/consultar
incidencias postventa. Autocontenido: hace su propio require de db.php,
Same-Origin en POST. `public/status.php`: JSON de salud (tablas, versión).
