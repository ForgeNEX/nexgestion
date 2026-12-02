# Changelog

## 2026-09-24 — CoreForm en tarifas

- Crear/Editar migran campos, checks y etiquetas a CoreForm/CoreChoice; los
  filtros compactos usan CoreForm y mantienen CoreSelect. Comercializadora
  conserva PineUI buscable, tabs y comportamiento por suministro.
- Un render SQLite protege nombres POST, IDs, action/target HTMX y los ocho
  triggers de pestaña. Vista normalizada; Energía 557 → 524 sin rebaseline.
  PHP lint, test focal, auditoría de JS/Alpine y diff-check pasan. Smoke
  autenticado/visual pendiente.

## 2026-09-24 — Expediente contractual con primitives Core

- `views/contract_detail.php` normaliza los campos visibles, acciones,
  insignias, estados, incidencias, etiquetas y pieles cromáticas con
  `ui_field_classes()`, `ui_button_classes()`, badges semánticos y roles Theme
  V2. Los colores configurables de estados y etiquetas se conservan como datos
  validados; los tags usan la identidad cromática Core.
- El expediente queda sin hallazgos UIX; el censo de Energía baja 641 → 557,
  sin rebaseline. Pasan contrato UIX, PHP lint, guardia JS y diff-check; el test
  `tests/energia_catalog_contract_test.php` sigue fallando con error interno no
  controlado (`74a24ac8b8ac279d`), igual que en la línea base previa. Smoke
  autenticado/visual pendiente.

## 2026-09-24 — Normalización Core del panel de contratos

- El panel usa primitives Core para sus controles visibles, acciones, badges,
  estados segmentados y filtros KPI; sus seis métricas componen CoreKpiCard con
  tonos Theme V2. Avisos, filtro de carrier y papelera adoptan piel semántica
  Core. Se conservan filtros, selección, rutas/targets HTMX, CoreList v1 y
  montajes CoreSelect/Datepicker.
- Contrato UIX, PHP lint, guardia JS y diff-check pasan. La vista queda sin
  hallazgos UIX; el censo del módulo baja 699 → 641, sin rebaseline. El test
  `tests/energia_catalog_contract_test.php` continúa fallando con error interno
  no controlado y un ID de solicitud; smoke autenticado/visual pendiente.

## 2026-09-24 — Primitivas Core en el formulario contractual

- Los 41 controles visibles del formulario principal usan `ui_field_classes()`;
  acciones y enlaces usan `ui_button_classes()` y la insignia de cambios deriva
  su color de `ui_badge_skin_classes()`. Se mantiene la plantilla de cinco
  solicitudes dinámicas, IBAN mono, navegación por scroll, permisos, rutas,
  payloads, CoreSelect/FilePond/Datepicker y semántica HTMX multipart.
- El contrato UIX cubre los controles, acciones y bindings preservados. PHP
  lint, test focal, auditoría y diff-check pasan; vista sin hallazgos estrictos
  de campos, botones e insignias, módulo 757 → 699, sin rebaseline. Paletas de
  avisos y estados dinámicos permanecen en triage; smoke autenticado/visual
  pendiente.

## 2026-09-24 — Primitivas UIX en detalle de liquidaciones

- El detalle migra doce campos, 53 botones, siete pieles de badge y el estado
  de página a primitives oficiales. Se conservan rutas, permisos, payloads,
  filtros HTMX, destinos y geometría de los chips de preflight.
- El contrato UIX cubre sus bindings y cantidades de primitives. El detalle
  queda sin hallazgos estrictos de campo/botón/insignia (55 → 0 fuera de
  paleta); auditoría del módulo 814 → 757. Baseline intacta. Pendiente revisar
  colores restantes y ejecutar smoke autenticado/visual.

## 2026-09-23 — Modal Crear cliente y campos oficiales

- Los 18 controles visibles del modal de alta CRM consumen
  `ui_field_classes()` con la variante correspondiente; el IBAN usa familia
  mono. Se preservan nombres, atributos, ocultación por tipo de cliente,
  PineUI buscable, máscara IBAN y payload. El campo `country` sigue oculto.
- Auditoría estricta de Energía: 832 → 814 (campos 302 → 284). Baseline
  intacta; el resto de vistas continúa pendiente de clasificación.

## 2026-09-23 — Normalización estricta de primitivas en Operaciones

- Los tres filtros CoreSelect nativos, los dos filtros CoreDatepicker y trece
  acciones con chrome usan las primitivas oficiales de campos, botones e
  insignias. Se conservan IDs, valores, filtros jerárquicos, fechas,
  parámetros y destinos HTMX, y la visibilidad condicional de Desbloqueos.
- Auditoría estricta del módulo: 844 → 832 desvíos. Pendientes actuales:
  302 campos, 146 botones, 63 insignias, 12 seleccionados, 308 paletas y una
  interpolación. Baseline intacta. Smoke visual autenticado pendiente.
- Cuatro botones HTMX con títulos multilínea permanecen en triage: el partial
  CoreAction no admite contenido interno personalizado.

## 2026-08-11

### CoreSelect por semántica y tamaño

- Todos los `<select>` de producción quedan bajo el contrato CoreSelect; los
  enums y catálogos cortos permanecen nativos.
- Clientes, representantes, comerciales, directores, gerentes, miembros,
  gerencias, grupos y demás catálogos potencialmente extensos activan PineUI
  buscable en formularios dedicados. Los filtros y toolbars compactos conservan
  el motor nativo para no alterar su anchura ni el flujo del listado.
- El alta contractual reemplaza su dropdown local de clientes por un `<select>`
  PineUI que conserva `client_id`, campos espejo, precarga de IBAN y el flujo
  «Crear y seleccionar». La proyección por gerencia mantiene además el catálogo
  maestro de comerciales y deja de vaciar el control inicial.
- `tools/uix_v2_contract_test.php` inventaría el módulo e impide reintroducir
  selects fuera de CoreSelect, degradar los catálogos extensos de formularios o
  montar PineUI dentro de filtros compactos.
- Las fases del alta permiten que el menú PineUI sobresalga y elevan únicamente
  la sección abierta, evitando que la lista del comercial quede recortada.

## 2026-08-10

### Barrido UIX v2

- Todos los selects staff adoptan el motor nativo de CoreSelect y las tablas
  locales publican intención Theme V2.
- Comercializadoras, Tarifas y Comisiones usan tabs accesibles y diálogos
  CorePines; el formulario contractual, el expediente y la configuración de
  estados sustituyen también sus overlays locales por la fachada compartida.
- El formulario contractual y el detalle de liquidación componen CoreHero sin
  cambiar sus acciones. Desbloqueos adopta el compositor CoreList v2 completo.
- La bandeja principal, Renovaciones y Vencimientos conservan sus adaptadores
  actuales para no alterar carga lazy, actualización automática ni
  `HX-Push-Url`; las excepciones quedan descritas en README y en el plan activo.
- Se añade `tools/uix_v2_contract_test.php` para impedir regresiones a overlays
  vanilla, CoreSelect legacy o tablas sin semántica de tema.
- El primer smoke autenticado detectó diálogos sin la composición interna de
  CorePines. Todos los formularios modales usan ahora cuerpo desplazable y pie
  fijo, evitando recortes y manteniendo siempre visibles sus acciones.
- Comercializadoras y Tarifas remontan sus tabs al abrir cada modal y los tres
  catálogos usan las clases visuales canónicas. Se corrige además el contrato
  compartido para que `hidden` prevalezca sobre utilidades `grid`/`flex`; al
  cambiar de tab sólo permanece visible su panel y el indicador activo sigue
  `aria-selected`. El formulario inline de Nueva Gerencia pasa a un Modal
  CorePines abierto desde el CoreHero.
- La ficha de Tarifa deriva sus secciones del suministro: Electricidad y Gas
  activan exclusivamente sus parámetros técnicos; Fibra, Móvil, Alarmas y CAEs
  muestran condiciones generales y datos avanzados. El guardado neutraliza
  magnitudes energéticas ajenas al suministro y la ficha de consulta respeta la
  misma separación. La escucha del selector pertenece al formulario para seguir
  activa cuando CorePines portaliza el modal a `document.body`.

## 2026-08-03

### Centro de Informes
- Se añade el mount `reports.catalog` con informes de contratos por estado/servicio, incidencias abiertas por prioridad y liquidaciones por estado.
- Los informes contractuales y operativos reutilizan el scope jerárquico y los permisos granulares de Energía; las liquidaciones conservan su permiso económico separado.

## 2026-08-01

### Datos de demostración
- Se incorpora `tools/seed_energia_demo.php --apply`, un cargador idempotente y explícito para navegar una instalación de desarrollo con contratos, catálogo, incidencias, desbloqueos y liquidación de prueba, sin modificar registros ya existentes.

## 2026-07-31

### Ciclo de vida del módulo
- La desinstalación MySQL/SQLite elimina también `mod_energia_comisiones_historicas` y `mod_energia_tarifas` en orden inverso a sus claves foráneas, evitando instalaciones parcialmente purgadas por errores de integridad.
- Se añade una prueba de contrato que mantiene alineadas las tablas creadas y eliminadas y ejecuta el desmontaje SQLite con relaciones activas.

### Catálogo comercial y tarifas
- Se incorpora `energia_tarifas`: catálogo editable por comercializadora con suministro, código, períodos, precios JSON, condiciones, permanencia, vigencia y renovación automática.
- Las comercializadoras amplían su configuración operativa con retrocomisión, proporcionalidad, requisitos documentales y canal de notificación.
- El editor contractual puede seleccionar tarifa de luz o gas desde el catálogo filtrado por comercializadora, manteniendo el valor textual histórico del contrato.
- La gestión de comercializadoras deja las filas-formulario: se convierte en fichas visuales con CTA a tarifas y editor modal por pestañas (`General`, `Comisiones y cuentas`, `Operativa`).
- La migración `20260731_000020_tarifa_legacy_fields` incorpora las columnas tarifarias reales de Iberlux y el editor las presenta en pestañas de electricidad, gas, condiciones y datos avanzados.
- La migración `20260731_000021_contract_legacy_operational_fields` incorpora al contrato los campos operativos de suministro que Iberlux guardaba de manera independiente; el editor expone los relevantes de forma contextual por servicio.
- El expediente visual incorpora dichos campos en el tab de suministro y el editor agrupa las fechas internas/urgencia en un bloque avanzado para preservar información sin degradar la experiencia de alta.
- El resumen del expediente muestra ahora el histórico de liquidaciones materializadas del contrato, con periodo, estado e importe neto visible según permiso económico.
- La migración `20260731_000022_contract_status_catalog` elimina el enum cerrado de estados en MySQL y precarga las etapas operativas que ya existen en Iberlux para vista avanzada y Kanban.
- La bandeja avanzada y el Kanban conservan ahora el refresco automático tras cada respuesta HTMX; el control en vivo se mantiene activo cada ocho segundos.
- Los colores configurados en el catálogo de estados se proyectan en tabla y Kanban. Solo los estados activos pueden asignarse a contratos y cada cambio rápido deja evento en la cronología.
- `alarmas` pasa a ser un tipo contractual completo (además de tarifa), con su referencia operativa y migración para instalaciones MySQL existentes.
- La identidad del cliente (tipo documental, nacionalidad e IBAN) pasa a ser contrato core compartido; Energia sólo conserva como custom field su clasificación energética y no convierte esos datos en requisitos para otros tenants.
- Se prepara el historial de `contratos_comisiones` en una tabla auditable independiente y el expediente muestra sus últimas comisiones cuando existen, separadas de las liquidaciones recalculadas del CRM.
- Se añade `energia_calendario`, una vista FullCalendar de hitos contractuales que abre el expediente desde cada evento y evita perder la lectura temporal disponible en Iberlux.
- El alta de contrato incorpora una ficha rápida de cliente CRM: identificación, contacto, domicilio y datos sectoriales reutilizables. Al crearla, se selecciona el titular sin abandonar el expediente y se mantiene separado el IBAN del cliente del IBAN del suministro.

### Expediente visual del contrato
- Se añade `energia_contrato_detalle`, una ficha de consulta separada del editor con resumen, suministro, cliente, documentos y cronología en pestañas.
- Tabla, Kanban, vencimientos, desbloqueos y perfil de cliente abren ahora el expediente; editar es una acción explícita.

### Contratos y renovaciones
- El expediente incorpora `fecha_vencimiento_comercial` como fecha explícita de renovación.
- Vencimientos prioriza esa fecha comercial y conserva `retrocomision + fecha de activación/alta` como fallback para contratos históricos.
- La bandeja identifica si una alerta procede de fecha comercial declarada o de estimación por retrocomisión.

### Perfil del titular y domiciliación
- La actualización `0.7.1` registró históricamente `iban_cliente`; la migración core `20260810_000142_add_core_identity_profile` lo incorpora a `clients` y `prospects`, normaliza los datos existentes y retira ese custom field legado.
- El IBAN del cliente solo sirve como precarga del formulario: el contrato conserva su propia cuenta de domiciliación en `iban_contrato`.

## 2026-07-05

### Documentacion y expediente contractual
- La gestión documental nueva pasa a Medios (Elfinder): cada contrato abre su carpeta contextual `contract/<id>`; FilePond queda limitado a los adjuntos iniciales previos a disponer de ID.
- Los documentos adjuntos del contrato pasan a persistirse tambien en `core_media` con `entity_type=energia_contract`.
- La ficha del contrato muestra `Ficheros del contrato` con lectura prioritaria desde `core_media` y fallback legacy.
- La timeline del expediente registra `documentos_adjuntados` y puede exponer CTA directos a los ficheros recien cargados.

## 2026-07-04

### Liquidaciones y conciliacion asistida
- Se endurece el detalle de liquidacion con comparativas por comercial, comercializadora y cuenta contable.
- El preflight incorpora controles de integridad economica, cuentas faltantes, recoveries y pagos carrier pendientes.
- `save_liquidacion_integrity_review` y `save_liquidacion_issue_resolution` dejan trazabilidad persistida y reutilizable.
- El resumen estructurado `.xls` incorpora lectura historica, incidencias persistidas y snapshot operativo exportable.

### Auditoria y snapshots
- `mod_energia_liquidacion_ejecuciones` consolida cierres, aprobaciones, pagos, recalculos y exportes.
- `summary_snapshot` e `issue_resolution_summary` pasan a ser el contrato comun para historial, revisiones y exportes.
- Los helpers comunes del modulo centralizan la regeneracion de contexto actual/anterior para incidencias auditables.

## 2026-07-03

### Automatizacion e integracion con el core
- El modulo publica renovaciones pendientes al hook core `module.lifecycle.collect`.
- `save_contract` puede disparar automatizacion modular inmediata y webhooks `energia.contract.*`.
- El dashboard, operaciones y vencimientos consumen un scope jerarquico comun (`director -> gerente -> comercial`).

### Renovaciones y vinculo CRM
- Se incorpora `energia_vencimientos` y despues `energia_renovaciones` como superficies operativas propias.
- Las renovaciones pueden enlazarse al contrato origen mediante `renewed_from_contract_id`.
- Los contratos pueden autovincularse o relinkearse con `clients`, reduciendo expedientes sin `client_id`.

### Contratos y operativa comercial
- El expediente gana timeline real, papelera operativa, duplicados controlados y trazabilidad de desbloqueos.
- Se amplian datos de contrato para casos duales, CAES y seguimiento comercial.
- `energia_operaciones` y `energia_informes` anaden lectura por jerarquia comercial.

### Gerencias y equipo
- Las gerencias pasan a modelar director, gerente, lider y miembro.
- El detalle de gerencia permite crear usuarios y asignarlos directamente al equipo.

### Liquidaciones
- `energia_liquidaciones` evoluciona desde reparto basico a lectura jerarquica con recoveries auditables.
- Se anaden preview de periodo abierto, filtros operativos, paginacion, recalculo puntual/lote y reapertura controlada.
- El detalle expone resumen por comercial/comercializadora, preview contable y calendario operativo del periodo.

## 2026-04-29 a 2026-04-30

### Base funcional del modulo
- Se consolidan contratos, estados, comercializadoras, gerencias y primeras liquidaciones.
- Se introducen permisos finos para datos sensibles y exportaciones.
- Se estabiliza la base de tablas `mod_energia_*` para instalaciones nuevas y migradas.
