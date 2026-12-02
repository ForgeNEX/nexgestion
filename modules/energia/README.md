# Modulo Energia

Módulo sectorial independiente para gestionar operaciones comerciales de energía/telecom dentro del CRM.

## Documentacion local del modulo

- Estado tecnico y alcance: `modules/energia/README.md`
- Hitos del modulo: `modules/energia/CHANGELOG.md`
- Continuidad inmediata del modulo: `modules/energia/BITACORA.md`
- Equivalencia para la futura carga Iberlux: `modules/energia/MIGRACION_IBERLUX_CONTRATOS.md`

## Objetivo
`energia` modela un mini-CRM especializado con:
- contratos como entidad central
- contratos vinculables al CRM de clientes desde el 360 del cliente
- gestión de comercializadoras y gerencias
- estados operativos (lista + kanban)
- liquidaciones y exportes
- permisos granulares por grupos
- configuración dinámica de campos técnicos por tipo de contrato
- base de contratos para casos duales, CAES y seguimiento comercial
- timeline básica de actividad por contrato
- calculadora modular de ahorro configurable por JSON
- dashboard operativo para pipeline, bajas y actividad reciente
- catálogo de informes integrado en el Centro de Informes, con subzonas de contratos, operaciones y liquidaciones

No modifica el core: se integra por `manifest`, vistas, acciones y tablas `mod_energia_*`.

### Contrato UIX v2

Las superficies staff consumen las primitives del framework sin duplicar su
runtime: CoreHero en entradas de menú y formularios, CorePines en diálogos,
CoreSelect como contrato único para todos los selects y atributos semánticos
Theme V2 en tablas, estados e indicadores. Los enums, estados y dependencias
conservan el motor nativo. PineUI buscable se reserva para clientes,
representantes, usuarios, responsables, gerencias y otros catálogos extensos
dentro de formularios dedicados; filtros, toolbars y listados compactos siguen
siendo nativos. Ambos motores operan sobre el mismo `<select>`, sin dropdowns
locales ni otra fuente de `FormData`. La cola de desbloqueos es el piloto
CoreList v2 completo del módulo.

Se preservan tres fronteras deliberadas. La bandeja principal mantiene su
adaptador CoreList v1 porque carga `table.php` como fragmento lazy; Renovaciones
y Vencimientos conservan sus filtros HTMX sin push de URL —automáticos en el
segundo caso—; y el expediente contractual conserva su cabecera de entidad y
tabs Alpine locales. Estas excepciones evitan cambiar rutas, filtros,
paginación, permisos o semántica de swap durante el barrido visual.

El expediente (`views/contract_detail.php`) conserva su cabecera de entidad y
tabs Alpine locales, pero sus campos, acciones y estados visuales consumen las
primitives oficiales; incidencias y cronología usan tonos semánticos Theme V2.
Los colores configurables de estados/etiquetas siguen siendo datos de dominio
validados y las etiquetas usan la identidad cromática compartida. Esta vista
queda en cero hallazgos UIX sin cambiar rutas, permisos, payloads ni swaps.

La normalización estricta de piel está en curso. En `views/operaciones.php`,
los cinco filtros y trece acciones con chrome consumen las primitivas
`ui_field_classes()` / `ui_button_classes()`; los contadores de desbloqueos y
renovación conservan severidad mediante `ui_render_badge()`. Se mantienen IDs,
selección inicial, fechas CoreDatepicker, parámetros `hx-vals`, destinos HTMX y
condiciones de visibilidad. El modal «Crear cliente» normaliza además sus 18
controles visibles con `ui_field_classes()` (13 text, cuatro select y un IBAN
mono). Antes de normalizar el detalle de liquidaciones, la auditoría estricta
marcaba 814 desvíos (284 campos, 146 botones, 63 insignias, 12 estados
seleccionados, 308 paletas y una interpolación). No se altera la baseline.
Cuatro
botones HTMX que envuelven títulos multilínea quedan en triage: CoreAction no
admite markup interno rico y aplicarles una caja estándar deformaría las filas.

El detalle de liquidación también adopta las primitivas: doce campos, 53
acciones, siete pieles semánticas de badge y el estado de página mediante
`aria-current`/`ui_selectable_classes()`. Se mantienen consulta, filtros,
parámetros, destinos y métodos HTMX, permisos, formularios de revisión, seis
acciones del manifiesto, tabla y geometría local de los indicadores. La prueba
de contrato UIX verifica conteos y bindings; la vista queda sin hallazgos
estrictos de campo, botón o insignia (55 → 0 fuera de paleta), y el módulo baja
814 → 757 sin tocar la baseline. Permanecen paletas de comparativas, avisos y
feedback pendientes de clasificación semántica; smoke autenticado/visual
pendiente.

El formulario contractual principal también adopta las primitivas: sus 41
controles usan `ui_field_classes()`, sus acciones y enlaces pasan por
`ui_button_classes()` y las insignias de cambios conservan geometría con
`ui_badge_skin_classes()`. La cobertura UIX protege el despacho create/save,
los campos de solicitudes dinámicas, scroll por fases, CoreSelect, fechas,
FilePond y el envío HTMX multipart. La vista queda en cero hallazgos estrictos
de controles/acciones/insignias; se mantienen para triage las paletas de avisos
y los colores dinámicos de mensajes de alcance comercial. Smoke visual
autenticado pendiente.

El panel de contratos viste los filtros con CoreForm, las acciones con
CoreButton, los modos y filtros métricos con UISelectable, y sus seis métricas
con CoreKpiCard y tonos Theme V2. Avisos, filtro de carrier y papelera derivan
el color de pieles semánticas Core. Mantiene CoreList v1 porque `table.php` es
un fragmento lazy; filtros, IDs, paginación, permisos, targets y swaps HTMX
conservan su contrato. La vista ya no tiene hallazgos en el auditor UIX; el
censo del módulo es 641, sin rebaseline. Falta smoke autenticado/visual.

`views/tarifas.php` adopta CoreForm/CoreSelect/CoreChoice en los campos de Crear
y Editar, conserva el catálogo de comercializadoras en PineUI buscable y usa
CoreForm compacto para los filtros de listado. El test de render SQLite protege
los nombres POST, los IDs ocultos, acciones/targets HTMX y las cuatro pestañas
de ambos formularios. La vista conserva su lógica de suministro; Energía baja
557 → 524 hallazgos sin modificar la baseline. Falta smoke autenticado/visual.

### Informes publicados

El mount `reports.catalog` publica en `Informes > Módulos > Energía` cuatro lecturas separadas:

- `Contratos`: contratos por estado y por servicio.
- `Operaciones`: incidencias abiertas por prioridad.
- `Liquidaciones`: periodos por estado, con permiso económico independiente.

Los informes de contratos e incidencias reutilizan el alcance jerárquico del módulo (`director -> gerente -> comercial`) y excluyen contratos archivados. Todos admiten exportación CSV, XLSX y PDF mediante el servicio común del CRM, sin duplicar las vistas operativas existentes.

El módulo consume directamente los perfiles core de cliente y prospecto. La identidad (`document_type`, `dni`, `nationality`) y el IBAN habitual pertenecen al CRM porque son datos reutilizables por cualquier módulo; los datos propios de cada suministro o contratación permanecen en `mod_energia_contratos`.

La migración core `20260810_000142_add_core_identity_profile.sql` consolida en `clients` y `prospects` el tipo documental, la nacionalidad y el IBAN habitual, incluyendo backfill de instalaciones que usaron las definiciones históricas de Energia. El módulo conserva como único custom field propio `clasificacion_energia`; el ciclo de desinstalación elimina ese campo y sus valores. El formulario contractual solo usa el IBAN del perfil como precarga: `iban_contrato` es la cuenta de domiciliación propia del suministro.

Desde el alta contractual se puede buscar y seleccionar un cliente CRM o abrir una ficha rápida de titular. Esta ficha crea el cliente core y guarda la clasificación energética mediante el servicio de custom fields; identidad e IBAN se guardan en las columnas core. Al volver al contrato queda seleccionado automáticamente.

La dirección de suministro usa el autocompletado core y conserva sus coordenadas cuando están disponibles. El expediente las presenta con Leaflet y OpenStreetMap; los contratos históricos sin coordenadas mantienen la dirección y un enlace de consulta externo.

---

## Cobertura funcional

### 1. Contratos
- Alta/edición/archivado lógico de contratos.
- Alta nueva también iniciable como `renovación` desde un contrato previo, con precarga de titular, suministro y condiciones base.
- Las renovaciones pueden persistir vínculo estructural con el contrato origen mediante `renewed_from_contract_id`.
- Papelera visible por alternancia `Activos / Papelera` en la bandeja principal.
- La papelera permite `Restaurar` y `Purgar` solo cuando el contrato archivado no rompe histórico económico.
- Vista `lista` y `kanban` con refresco live.
- Calendario FullCalendar de altas, activaciones, bajas y renovaciones, conectado a filtros y expediente del contrato.
- Bloqueo preventivo por posible duplicado de suministro (CUPS/CUPS gas) al dar de alta contratos nuevos.
- Filtros jerárquicos en bandeja principal por director, gerente y comercial.
- Estado configurable (`mod_energia_estados`) y cambio de estado en kanban, con color visible en tabla/columnas y trazabilidad en cronología.
- La vista avanzada y el Kanban se actualizan continuamente cada 8 segundos, incluso después de cada refresco parcial.
- El estado contractual no queda limitado a un enum técnico: se valida contra el catálogo configurable y admite el pipeline real (`Pendiente comprobación`, `Scoring`, `Incidencia`, `En trámite`, documentación, bajas, etc.).
- Soporte por servicio:
  - `electricidad`
  - `gas`
  - `caes`
  - `movil`
  - `fibra`
  - `alarmas`
  - `mixto`
- Formulario dinámico por tipo de contrato con campos técnicos configurables.
- Contrato extendido para operaciones energéticas:
  - `referencia_externa`
  - `referencia_comercializadora`
  - `cups_gas`
  - `comercializadora_gas_id`
  - `tarifa_gas`
  - `potencia_gas`
  - `fecha_activacion`
  - `fecha_cancelacion`
  - `comision_pagada_comercializadora`
  - `fecha_pago_comercializadora`
  - campos operativos fieles de suministro Iberlux: referencia fibra/alarma, dirección de gas diferenciada, retrocomisión por suministro, marca Sevilla Energía y fechas de entrada/urgencia.

### 2. Comercializadoras
- CRUD inline en vista dedicada.
- Soporte de cuentas contables (`cuenta_ingreso`, `cuenta_empresa`, `cuenta_gerencia`, `cuenta_comercial`).
- Asociación posterior en contratos y en configuración de gerencias.
- Configuración operativa por compañía: modo y ventana de retrocomisión, proporcionalidad, correo requerido, buzón operativo, coste de mantenimiento, documentación obligatoria y logo.

### 2.1 Tarifas y condiciones
- Catálogo propio por comercializadora y tipo de suministro (`electricidad`, `gas`, `alarmas`, `fibra`, `movil`, `caes`).
- Cada tarifa conserva código, número de períodos, precios y condiciones estructuradas, permanencia, renovación automática, vigencia y estado.
- La ficha adapta sus secciones al suministro: electricidad y gas muestran sólo
  sus magnitudes técnicas; alarmas, fibra, móvil y CAES conservan condiciones
  generales y datos avanzados sin exponer ni persistir ajustes energéticos.
- Para fidelidad con Iberlux, los precios de potencia (`pp1`…`pp6`), energía (`pe1`…`pe6`), gas (`gas_termino_fijo`, `gas_tv1`…`gas_tv3`), terminalización, indexación, liquidación MWh y valor se almacenan también en columnas específicas; `precios_json` y `condiciones_json` quedan como extensión, no como sustituto.
- El contrato guarda la referencia de tarifa y conserva además el texto histórico de la tarifa seleccionada, para no perder lectura al desactivar o cambiar el catálogo.

### 3. Gerencias (Centro de control)
- Lista de gerencias con métricas.
- Alta de gerencia desde el CTA del CoreHero mediante Modal CorePines, con los
  mismos campos, permiso y acción staff del flujo existente.
- Soporte de jerarquía operativa por gerencia:
  - `director`
  - `gerente`
  - `lider`
  - `miembro`
- Detalle de gerencia con:
  - KPIs (miembros, total, activos, trámite, conversión)
  - miembros (rol `lider` / `miembro`)
  - rendimiento por miembro
  - alta rápida de usuario desde la propia gerencia
  - configuración de tipo de pago, contratos mínimos y distribución
  - comercializadoras permitidas por gerencia

### 4. Liquidaciones
- Flujo: `borrador -> cerrada -> aprobada -> pagada`.
- Reapertura controlada disponible solo para estados no pagados:
  - `cerrada -> borrador`
  - `aprobada -> cerrada`
  - `pagada` no admite reapertura para no deshacer recoveries ya aplicadas ni contaminar histórico económico.
- Preflight operativo al cerrar:
  - bloqueo si hay `comerciales_sin_cobertura` dentro de la liquidación,
  - bloqueo si hay descuadres económicos entre cabecera, líneas o preview de asiento,
  - bloqueo si faltan asignaciones contables de comercializadora para exportar/cerrar con seguridad,
  - avisos de contratos sin gerencia/comercial,
  - avisos de gerencias sin gerente/director,
  - avisos operativos de `recoveries` pendientes y contratos pendientes de pago por carrier,
  - versión lógica y firma de dataset visibles en el detalle.
- Cálculo por porcentajes (`empresa`, `gerencia`, `comercial`).
- La tabla histórica de Iberlux `contratos_comisiones` tiene destino propio (`mod_energia_comisiones_historicas`) para conservar beneficiario, importe, regla, período y pago sin contaminar la recalculación de liquidaciones nuevas.
- Reparto avanzado inicial:
  - bucket de gerencia desdoblado en `director` + `gerente`,
  - separación auditable de la parte del gerente entre `venta_propia` y `equipo`,
  - recuperaciones automáticas por baja anticipada si el contrato cae dentro de la ventana de retrocomisión,
  - líneas de liquidación marcadas como `comision` o `recuperacion`,
  - estado auditable de recuperación (`pendiente|aplicada|condonada`).
- Exportación CSV (liquidación y asientos contables).
- Exportación estructurada `.xls` del período con seis bloques:
  - cabecera y metadata de cálculo,
  - resumen global,
  - liquidación por comercial,
  - detalle de contratos,
  - resumen por comercializadora,
  - resumen histórico asistido,
  - resoluciones persistidas de incidencia con contexto actual/anterior,
  - integridad y preview contable.
- Vista de detalle de liquidación con resumen por comercial y control manual de recuperaciones.
- El detalle del período soporta además búsqueda y paginación de líneas sin recalcular el resumen global del dataset.
- El detalle incorpora además una lectura contable avanzada:
  - neto por comercial con separación entre comisiones y recoveries,
  - estado agregado de recoveries por comercial,
  - resumen por comercializadora con pendientes de pago y cobertura de cuentas antes de exportar asientos,
  - navegación contextual desde esos resúmenes para refinar la misma liquidación por `comercial`, `comercializadora` o `recoveries` sin salir del detalle,
  - comparativa por comercial frente a la liquidación materializada anterior para contrastar `comercial`, `neto`, `recoveries` y volumen de líneas sin abandonar el período actual,
  - comparativa paralela por comercializadora para detectar cambios de `neto`, `contracts`, `recoveries` y `pending carrier` entre cierres consecutivos,
  - comparativa adicional por cuenta contable en el preview de asientos para revisar cómo cambia el balance por cuenta entre cierres consecutivos,
  - bloque guiado de mayores desvíos históricos en preflight para señalar automáticamente el principal foco por comercial, carrier y cuenta antes de bajar al detalle,
  - y esas mismas pistas históricas se proyectan ya dentro de incidencias clave (`recoveries`, `pending carrier`, cuentas contables) para sugerir contexto accionable también durante la resolución.
  - El resumen estructurado `.xls` incorpora además un bloque de síntesis histórica con el mayor desvío por comercial, carrier y cuenta frente al cierre anterior.
  - Ese mismo `.xls` lista ya también las resoluciones persistidas de incidencia con estado, notas y contexto actual/anterior regenerado desde el contrato semántico común del módulo.
  - El `summary_snapshot` auditable de ejecuciones/exportes conserva también esa síntesis histórica y añade ya un agregado de resoluciones persistidas (`issue_resolution_summary`) para no recalcular su lectura básica en historial o auditoría,
  - dentro de ese agregado, cada entrada de `issue_resolution_summary.items` conserva ya `current_context` y `previous_context` con `label`, `url` y foco semántico (`focus_type`, `focus_value`, `focus_aux`) para que otras superficies consuman el contexto sin volver a mapear la incidencia,
  - y el `Historial operativo` muestra ya no solo sus conteos, sino también una muestra corta de incidencias agregadas con su estado resumido y CTA al contexto actual/anterior cuando existe.
- El detalle expone además preview de asientos con:
  - totales `debe/haber`,
  - diferencia de cuadre,
  - agregado por cuenta contable,
  - foco opcional por cuenta vía `account_focus` para revisar solo los movimientos previstos de una cuenta concreta sin salir de la liquidación,
  - misma lógica exacta que usa la exportación CSV de asientos.
- El detalle añade además controles de integridad del período:
  - diferencia entre totales de cabecera y suma real de líneas,
  - diferencia de cuadre del preview contable,
  - recoveries pendientes/aplicadas/condonadas,
  - contratos pendientes de pago por comercializadora,
  - recuento de asignaciones contables ausentes,
  - última revisión económica persistida en cabecera,
  - historial reciente de revisiones con snapshot del preflight y `summary_snapshot` en el momento de cada anotación,
  - ese `summary_snapshot` de revisión conserva también el agregado `issue_resolution_summary`, incluidos sus contextos embebidos actual/anterior, para que el histórico de revisiones no quede por detrás del runtime auditable del período,
  - y el historial de revisiones puede enseñar además una muestra corta navegable de esas incidencias agregadas, reabriendo el contexto actual o anterior desde el propio snapshot persistido,
  - resoluciones operativas por incidencia (`resuelta|asumida|pendiente`) para bloqueos y avisos relevantes,
  - contexto accionable para incidencias de cuentas carrier, pagos carrier pendientes y recoveries pendientes con CTA directo a comercializadoras o contratos afectados,
  - contexto accionable para `asiento_difference`, con cuentas desbalanceadas y CTA que reabren el mismo detalle enfocando la cuenta contable afectada.
  - foco contextual sobre la comercializadora afectada al entrar desde una incidencia de cuentas contables pendientes,
  - apertura directa de `Contratos` ya prefiltrados por `pago carrier pendiente` y comercializadora cuando la incidencia lo requiere.
  - historial operativo de cierre/aprobación/pago, reapertura controlada, recalculado, resoluciones de incidencia y exportes clave (`csv`, `asientos`, `resumen xls`) con actor, resultado (`ok|blocked|error`), versión lógica, snapshot del preflight y resumen económico del dataset en el momento de cada evento.
  - esas resoluciones persistidas reutilizan además el mismo `summary_snapshot` histórico ya auditado para no perder el principal desvío por comercial, carrier y cuenta al dejar trazada la decisión,
  - y cada evento auditable conserva dentro de `summary_snapshot.issue_resolution` el `issue_code`, `scope`, `label`, estado exacto (`pendiente|asumida|resuelta`) y un contexto navegable (`context_url`, `context_label`), además de la referencia alternativa al período anterior cuando existe (`previous_context_url`, `previous_context_label`),
  - junto a metadatos semánticos del foco (`context_focus_type`, `context_focus_value`, `context_focus_aux` y sus equivalentes `previous_*`) para poder regenerar CTA aunque cambie el contrato de rutas,
  - esa regeneración y el mapeo de incidencias viven ya en helpers comunes (`energia_liquidacion_issue_history_context`, `energia_liquidacion_issue_context_from_focus`) dentro de `_common.php`, no solo en la vista,
  - sin depender de parsear la nota libre del usuario.
- Las liquidaciones ya materializadas (`cerrada|aprobada|pagada`) pueden recalcularse sin duplicar período:
  - reconstruyen líneas y totales sobre el mismo `id`,
  - preservan el estado final de la liquidación,
  - reutilizan los porcentajes ya guardados en líneas previas,
  - conservan recoveries ya revisadas/aplicadas cuando siguen existiendo,
  - bloquean el commit si el nuevo preflight deja la liquidación inconsistente.
- El listado soporta además recalculado global por lote sobre las liquidaciones visibles materializadas:
  - ejecuta el mismo recalculado puntual una a una,
  - devuelve resumen de `ok/bloqueadas/error`,
  - mantiene auditoría por liquidación dentro de `mod_energia_liquidacion_ejecuciones`,
  - y `Recalcular visibles` queda limitado a la página renderizada actual, no al conjunto completo del filtro.
- Tanto el listado como el detalle de liquidaciones muestran además el calendario operativo del período (`corte` + `pago previsto`) configurado para el tercer viernes.
- El detalle y las exportaciones reflejan además:
  - `gerente_scope`
  - `importe_gerente_venta_propia`
  - `importe_gerente_equipo`
- La vista `Energia · Liquidaciones` incorpora además preview del período abierto actual:
  - reutiliza la misma lógica de cálculo del módulo antes de persistir,
  - muestra contratos, recoveries y reparto estimado por comercial,
  - adelanta también lectura previa por comercial y por comercializadora con neto, recoveries y contratos pendientes de pago de comercializadora,
  - si la bandeja tiene filtro activo por `comercial` o `comercializadora`, el preview hereda ese mismo recorte económico para no mezclar previsión general y lista segmentada,
  - añade comparativa rápida contra la última liquidación materializada del mismo scope para contrastar `bruto`, `empresa`, `directores`, `gerentes`, `comerciales`, `recuperación BA`, `contratos`, `recoveries` y `pending carrier`,
  - esa comparativa ya permite además saltar al detalle actual/anterior del período y enfocar recoveries cuando la métrica comparada pertenece a recuperación,
  - permite generar la liquidación del mes actual con los porcentajes base detectados del último período o con defaults `40/20/40` si aún no hay histórico.
- El listado de liquidaciones soporta además filtros operativos propios:
  - `estado`
  - `preflight`
  - `periodo desde`
  - `periodo hasta`
  - `comercial`
  - `comercializadora`
  - orden configurable por `periodo`, `bruto`, `importe visible` y `recoveries`
  - paginación real por `página` y `por página`
  - KPI superiores diferenciando total del conjunto filtrado frente a total de la página actual
  - manteniendo el mismo scope jerárquico automático del módulo para no mezclar visibilidad global con visibilidad por responsable.
  - la preferencia personal de `orden` y `por página` puede persistirse en `user_settings` bajo `energia_liquidaciones_view_v1`.

### 5. Informes
- KPIs globales (contratos, activos, ingreso estimado).
- Métricas por servicio:
  - total
  - activos
  - fichas completas
  - % completitud
- Filtros por jerarquía comercial:
  - director
  - gerente
  - comercial
- Lectura económica resumida por responsable.

### 6. Calculadora de ahorro
- Vista `energia_calculadora` accesible desde menú, panel y ficha de contrato.
- Reutiliza datos del contrato cuando existe contexto (`potencia`, consumos, servicio y cliente).
- Permite una primera simulación modular:
  - por potencia + consumo eléctrico,
  - por término fijo + consumo gas,
  - por cuota objetivo en móvil/fibra,
  - o por porcentaje de ahorro de referencia cuando faltan datos.

### 7. Timeline de actividad
- La ficha de contrato muestra eventos recientes de `mod_energia_eventos`.
- Los eventos ya resuelven actor legible desde `users` cuando existe (`actor_user_id -> nombre`).
- El guardado ya registra, además de la actualización general:
  - cambio de estado,
  - cambio de gerencia,
  - actualización de fecha de activación,
  - actualización de fecha de cancelación,
  - seguimiento del pago de comercializadora.
- La timeline ya incorpora además:
  - archivado del contrato,
  - restauración desde papelera,
  - creación de renovación desde contrato origen,
  - cambios de recovery y aplicación automática de recuperaciones al pagar liquidaciones.

### 7.1. Documentación del contrato
- Cada contrato tiene una carpeta contextual de Medios: `contract/<id>`.
- Durante el alta, FilePond permite adjuntar la documentación inicial antes de que exista el ID; al guardar, los archivos se registran en esa carpeta y en `core_media`.
- Después del alta y en edición, el expediente abre Elfinder directamente en su carpeta para concentrar mandatos, facturas, contratos firmados y cualquier evidencia adicional.
- La ficha mantiene visibles los registros `core_media` y las rutas en `datos_json.documentos` anteriores, para no perder documentación legacy durante la transición.

### 8. Operaciones
- Vista `energia_operaciones` con KPIs rápidos de:
  - contratos,
  - activos,
  - pendientes,
  - incidencias operativas,
  - bajas/cancelaciones del mes,
  - pagos de comercializadora pendientes.
- Incluye:
  - distribución por estado,
  - distribución por servicio,
  - actividad reciente del módulo,
  - bandeja rápida de renovaciones pendientes dentro de la ventana operativa,
  - ranking resumido por gerencia,
  - bandeja de bajas/cancelaciones,
  - monitor de recoveries pendientes/aplicadas,
  - tablas económicas por director, gerente y comercial.

### 8.3. Vencimientos y renovaciones
- Nueva vista `energia_vencimientos` para vigilar vencimientos comerciales y renovaciones pendientes.
- Nueva vista `energia_renovaciones` como bandeja específica de trabajo para contratos `pendientes de renovar`, reutilizando el mismo scope jerárquico por director, gerente o comercial.
- Si existe `fecha_vencimiento_comercial` en el expediente, es la fuente de verdad; el cálculo por `retrocomision` + `fecha_activacion` (o `fecha_alta`) se mantiene como fallback del histórico.
- El monitor distingue:
  - `vencidos`
  - `vencen en 30 días`
  - `vencen en 60 días`
  - `ya renovados`
  - `pendientes de renovar`
- Cada fila permite:
  - abrir el expediente actual,
  - iniciar una renovación con `renew_from={id}` para precargar el nuevo contrato.
- El expediente del contrato ya muestra:
  - contrato origen si nació como renovación,
  - renovaciones hijas creadas desde ese expediente.
- Si el contrato ya tiene una renovación hija activa, el monitor reemplaza `Renovar` por `Ver renovación` para evitar trabajo duplicado.
- El módulo expone además un provider `module.lifecycle.collect` para cron unificado del core:
  - emite alertas solo para contratos `pendientes de renovar`,
  - reutiliza la misma lógica de vencimientos para deduplicar trabajo ya renovado,
  - puede generar notificación y tarea automática por contrato vencido o dentro de la ventana configurada.

### 8.4. Expediente de contrato
- `energia_contrato_detalle` separa la consulta diaria del formulario de edición.
- La ficha organiza resumen económico, suministro, cliente, documentos y cronología en pestañas, respeta los permisos de datos sensibles y reutiliza el vínculo CRM existente.

### 8.1. Bandeja de contratos
- La vista principal de contratos ya puede filtrarse por:
  - director
  - gerente
  - comercial
- Tanto `lista` como `kanban` aplican el mismo recorte jerárquico.
- La lista y las tarjetas muestran además la capa de responsables para operar sin cambiar de vista.
- Los contratos archivados por `deleted_at` salen de listados, dashboards, cliente 360, cálculos y liquidaciones nuevas, pero siguen disponibles para histórico de liquidaciones ya emitidas.
- La papelera expone contratos archivados en lista, con fecha de archivado y acción de restauración.
- La purga permanente queda bloqueada si el contrato ya participa en `liquidaciones`, para no borrar histórico auditable por cascada.
- Los contratos bloqueados por duplicado muestran badge operativo en lista/kanban y pueden revisarse desde `Energia · Desbloqueos`.
- La cabecera de contratos y el dashboard `Energia · Operaciones` muestran contador visible de desbloqueos pendientes para no ocultar trabajo bloqueado.
- Los contratos activos sin `client_id` muestran estado `Sin cliente CRM` y pueden lanzar una relink manual desde lista, kanban o expediente.

### 8.2. Desbloqueos por duplicado
- Nueva cola `Energia · Desbloqueos` para revisar contratos bloqueados por posible duplicado de suministro.
- El alta nueva detecta coincidencias activas por `CUPS luz`, `CUPS gas` o `Documento titular`.
- La edición también revalida duplicados cuando cambian `CUPS luz`, `CUPS gas` o `Documento titular`.
- Si hay coincidencia:
  - el contrato se guarda,
  - queda marcado como `bloqueado`,
  - se genera una revisión en `mod_energia_desbloqueos`,
  - el expediente muestra el motivo de bloqueo.
- Si una edición corrige el suministro y elimina el conflicto:
  - se cierran revisiones pendientes del mismo contrato,
  - el expediente se desbloquea automáticamente.
- La revisión permite:
  - `aprobar` para desbloquear el contrato,
  - `rechazar` para mantener el bloqueo.
- `Energia · Operaciones` expone además una mini bandeja de revisiones pendientes con acceso directo a la cola.

### 9. Configuración técnica
- Países para autocompletado de direcciones (Nominatim + caché).
- Campos técnicos por servicio vía JSON editable en admin.
- Parámetros de calculadora por servicio vía JSON editable en admin.
- Alertas automáticas de renovación:
  - `mod_energia_renewal_alerts_enabled`
  - `mod_energia_renewal_alert_days`
  - `mod_energia_renewal_alert_escalation_days` (por defecto `30,7,1`; el umbral de 1 día usa correo crítico)
  - `mod_energia_renewal_alert_create_task`
- Automatización inmediata por eventos de contrato:
  - `mod_energia_contract_events_enabled`
  - `mod_energia_contract_events_create_task`
  - `mod_energia_contract_events_create_note`
  - `mod_energia_contract_events_fire_webhook`
  - cuando está activa, `energia` puede disparar acciones core inmediatas al crear contrato y al entrar en activación o baja/cancelación.
  - la campana se entrega al comercial responsable, director y gerente de su gerencia y, si procede, a administradores; los destinatarios se deduplican.
  - bajas/cancelaciones, incidencias críticas y el primer vencimiento automático se marcan como entrega `urgent`: conservan la campana y usan el correo transaccional core para cada destinatario con email válido.
  - el vencimiento automático es una ampliación de Nexgestión respecto a la bandeja calculada de Iberlux. Sólo convierte a `vencido` contratos `activo`, `contratado` o `contratado_cae` sin renovación hija activa. Deja evento de cronología y puede desactivarse o apuntar a otro estado del catálogo.
  - ajustes adicionales:
    - `mod_energia_contract_notifications_hierarchy_enabled`
    - `mod_energia_contract_notifications_admins_enabled`
    - `mod_energia_contract_notifications_email_critical`
    - `mod_energia_contract_auto_expire_enabled`
    - `mod_energia_contract_auto_expire_status`
  - si se activa webhook, emite eventos salientes:
    - `energia.contract.created`
    - `energia.contract.activated`
    - `energia.contract.dropped`
    - `energia.contract.state_changed`

### 10. Integración con ficha de cliente
- Mount en `client.profile.panels` para mostrar contratos energéticos dentro del 360 del cliente.
- Mount adicional en `layout.widgets` para reutilizar el mismo bloque como widget configurable del perfil.
- Si al guardar un contrato no se selecciona `client_id`, el módulo intenta enlazar o crear cliente CRM mínimo por documento/nombre para no dejar el expediente aislado del 360.
- Si un contrato heredado quedó sin `client_id`, la acción `sync_contract_client` permite reintentar manualmente la vinculación o autocreación compatible sin editar el expediente completo.
- El formulario acepta además `renew_from={id}` para levantar una renovación desde un contrato activo existente.
- Tabla y expediente del contrato ofrecen acceso directo al `360` del cliente CRM cuando existe vínculo.
- Desde la ficha del cliente se puede:
  - ver resumen de contratos,
  - abrir contratos existentes,
  - crear contrato nuevo ya preasignado al cliente CRM.

### 10.1 Portal móvil del cliente
- `portal_mobile` v1 publica lectura nativa de `contracts` y `contract` a
  través del dispatcher `/api/v1/portal/modules/energia/{operation}`.
- El adaptador toma el cliente exclusivamente de `PortalSession`; nunca acepta
  un `client_id` del dispositivo y responde 404 ante contratos ajenos.
- El DTO expone referencia, servicio, estado, comercializadora y fechas de
  activación/cancelación/renovación. Excluye CUPS, IBAN, comisiones,
  liquidaciones, `datos_json`, responsables, notas y documentos.

### 10.2 Companion staff
- `staff_mobile` publica `energy_contracts_v1` con `board` y `detail`.
- Ambas operaciones reutilizan el alcance contractual existente por comercial,
  gerente, director o permiso `ver_todos`; no incluyen liquidaciones, CUPS,
  IBAN ni comisiones en este primer lote móvil.

### 11. Dashboard principal
- El mount `dashboard.widgets` deja de ser un contador plano y pasa a mostrar una mini bandeja de trabajo:
  - renovaciones pendientes,
  - recoveries pendientes,
  - desbloqueos,
  - actividad reciente.
- El widget intenta priorizar la cartera del usuario actual:
  - director -> gerencias bajo su dirección,
  - gerente -> gerencias que dirige,
  - comercial -> `owner_user_id`,
  - si no hay scope sectorial detectado, mantiene vista global.
- El bruto estimado solo se muestra cuando el usuario dispone de `energia_contratos.ver_comisiones`.
- Si el usuario sí tiene permiso económico, el widget añade además una lectura de liquidaciones pendientes:
  - periodos `cerrados` todavía sin aprobar,
  - periodos `aprobados` todavía sin pagar,
  - importe pendiente calculado según el scope visible del usuario actual (comercial, gerente, director o global).
- Las vistas `Energia · Contratos`, `Energia · Vencimientos` y `Energia · Operaciones` reutilizan el mismo scope por defecto cuando el usuario entra sin filtros explícitos.
- `Energia · Informes` y `Energia · Liquidaciones` reutilizan también ese scope:
  - `Informes` arranca filtrado por dirección/gerencia/cartera si el usuario encaja en esa jerarquía.
  - `Liquidaciones` limita la lista a periodos con importe visible para ese scope y muestra la cifra visible por liquidación sin confundirla con el total global del periodo.

---

## Vistas del módulo
Definidas en `modules/energia/manifest.json`.

- `energia_contratos` (menú)
- `energia_liquidaciones` (menú)
- `energia_operaciones` (menú)
- `energia_gerencias` (menú)
- `energia_comercializadoras` (menú)
- `energia_informes` (menú)
- `energia_calculadora` (menú)
- `energia_vencimientos` (menú)
- `energia_renovaciones` (menú)
- `energia_contrato_form`
- `energia_admin`
- `energia_estados`
- `energia_contratos_table`
- `energia_contratos_kanban`
- `mounts/client_panel.php`

---

## Permisos principales

### Contratos
- `energia_contratos.ver`
- `energia_contratos.crear`
- `energia_contratos.editar`
- `energia_contratos.eliminar`
- `energia_contratos.exportar`
- `energia_contratos.live`
- `energia_contratos.ver_comisiones`
- `energia_contratos.editar_estado`
- `energia_contratos.reasignar_gerencia`
- `energia_contratos.ver_datos_sensibles`
- `energia_contratos.liquidar`

### Liquidaciones
- `energia_liquidaciones.ver`
- `energia_liquidaciones.crear`
- `energia_liquidaciones.cerrar`
- `energia_liquidaciones.aprobar`
- `energia_liquidaciones.pagar`
- `energia_liquidaciones.exportar`

### Gerencias / Comercializadoras / Admin
- `energia_gerencias.ver`
- `energia_gerencias.gestionar`
- `energia_comercializadoras.ver`
- `energia_comercializadoras.gestionar`
- `energia_admin.ver`
- `energia_admin.gestionar`

---

## Acciones relevantes

### Contratos
- `save_contract`
- `delete_contract`
- `restore_contract`
- `sync_contract_client`
- `update_contract_status`
- `review_duplicate_contract`

### Gerencias
- `save_gerencia`
- `delete_gerencia`
- `add_gerencia_miembro`
- `remove_gerencia_miembro`
- `save_gerencia_config`

### Comercializadoras
- `save_comercializadora`
- `delete_comercializadora`

### Estados / Admin
- `upsert_estado`
- `update_estado_layout`
- `save_settings`

### Liquidaciones
- `create_liquidacion`
- `close_liquidacion`
- `approve_liquidacion`
- `reopen_liquidacion`
- `pay_liquidacion`
- `recalculate_liquidacion`
- `recalculate_liquidaciones_batch`
- `export_liquidacion_csv`
- `export_liquidacion_asientos_csv`
- `export_liquidacion_resumen_xls`
- `save_liquidacion_integrity_review`
- `save_liquidacion_issue_resolution`

---

## Esquema de datos

### Tablas core del módulo
- `mod_energia_comercializadoras`
- `mod_energia_gerencias`
- `mod_energia_contratos`
- `mod_energia_eventos`
- `mod_energia_estados`
- `mod_energia_liquidaciones`
- `mod_energia_liquidacion_items`

### Tablas de control de gerencias
- `mod_energia_gerencia_miembros`
- `mod_energia_gerencia_comercializadoras`

### Campos destacados
- `mod_energia_gerencias.tipo_pago` (`fijo|variable|mixto`)
- `mod_energia_gerencias.contratos_min`
- `mod_energia_gerencias.distribucion_json`
- `mod_energia_contratos.datos_json`
  - almacena datos de formulario extensibles
  - incluye `service_fields` por servicio

---

## Instalación y migración

### Instalación limpia
Usa:
- `db/install.mysql.sql`
- `db/install.sqlite.sql`

### Instancias existentes
Aplicar migraciones nuevas de gerencias:
- `db/migrations/mysql/20260430_000003_add_gerencias_control.sql`
- `db/migrations/sqlite/20260430_000003_add_gerencias_control.sql`

Migración de campos avanzados de contrato:
- `db/migrations/mysql/20260702_000005_add_energy_contract_fields.sql`
- `db/migrations/sqlite/20260702_000005_add_energy_contract_fields.sql`

Migración de jerarquía comercial:
- `db/migrations/mysql/20260702_000006_add_gerencia_hierarchy.sql`
- `db/migrations/sqlite/20260702_000006_add_gerencia_hierarchy.sql`

Migración de liquidación avanzada:
- `db/migrations/mysql/20260702_000007_advanced_liquidaciones.sql`
- `db/migrations/sqlite/20260702_000007_advanced_liquidaciones.sql`

Migración de auditoría de recuperación:
- `db/migrations/mysql/20260702_000008_liquidacion_recovery_audit.sql`
- `db/migrations/sqlite/20260702_000008_liquidacion_recovery_audit.sql`

Migración de reparto de gerencia:
- `db/migrations/mysql/20260702_000009_manager_split_liquidaciones.sql`
- `db/migrations/sqlite/20260702_000009_manager_split_liquidaciones.sql`
- `db/migrations/mysql/20260703_000013_liquidacion_integrity_review.sql`
- `db/migrations/sqlite/20260703_000013_liquidacion_integrity_review.sql`
- `db/migrations/mysql/20260703_000014_liquidacion_integrity_review_history.sql`
- `db/migrations/sqlite/20260703_000014_liquidacion_integrity_review_history.sql`
- `db/migrations/mysql/20260703_000015_liquidacion_issue_resolutions.sql`
- `db/migrations/sqlite/20260703_000015_liquidacion_issue_resolutions.sql`
- `db/migrations/mysql/20260703_000016_liquidacion_execution_audit.sql`
- `db/migrations/sqlite/20260703_000016_liquidacion_execution_audit.sql`
- `db/migrations/mysql/20260704_000017_liquidacion_review_summary_snapshot.sql`
- `db/migrations/sqlite/20260704_000017_liquidacion_review_summary_snapshot.sql`

Migración de archivado lógico:
- `db/migrations/mysql/20260703_000010_contract_soft_delete.sql`
- `db/migrations/sqlite/20260703_000010_contract_soft_delete.sql`

Migración de revisión de duplicados:
- `db/migrations/mysql/20260703_000011_contract_duplicate_review.sql`
- `db/migrations/sqlite/20260703_000011_contract_duplicate_review.sql`

Migración de cadena de renovaciones:
- `db/migrations/mysql/20260703_000012_contract_renewal_links.sql`
- `db/migrations/sqlite/20260703_000012_contract_renewal_links.sql`

Si no se aplican, la vista avanzada de gerencias no tendrá todas las columnas/tablas requeridas.

---

## Configuración de campos técnicos por servicio
Se guarda en `settings` bajo:
- `mod_energia_service_fields_json`
- `mod_energia_calculator_json`
- `mod_energia_renewal_alerts_enabled`
- `mod_energia_renewal_alert_days`
- `mod_energia_renewal_alert_create_task`

Formato esperado (ejemplo abreviado):

```json
{
  "electricidad": [
    {"key":"tarifa_acceso","label":"Tarifa acceso","type":"text","required":true,"metric":true}
  ],
  "gas": [
    {"key":"peaje_gas","label":"Peaje gas","type":"text","required":true,"metric":true}
  ]
}
```

Reglas:
- `key`: `[a-z0-9_]`, 2..50 chars.
- `type`: `text|number|select|textarea|date`.
- `required`: obliga en formulario para ese servicio.
- `metric`: participa en métricas de completitud.
- `options`: solo para `select`.

La calculadora admite un JSON libre por servicio. Ejemplo:

```json
{
  "electricidad": {
    "saving_percent": 12,
    "power_price_year": 42,
    "energy_price_kwh": 0.145
  },
  "gas": {
    "saving_percent": 9,
    "fixed_price_year": 84,
    "energy_price_kwh": 0.071
  }
}
```

---

## Autocompletado de direcciones

- Endpoint core: `router.php?view=address_autocomplete&action=search`
- JS reusable: `assets/js/core-address-autocomplete.js`
- Configuración por módulo (`settings`):
  - `mod_energia_address_country_codes`

Comportamiento:
- sugerencias completas para validar dirección
- escritura en campo principal solo de calle/número
- reparto automático en CP, ciudad y provincia

---

## Datos de demostración navegables

Para poblar una instalación de desarrollo sin sobrescribir registros existentes:

```bash
php tools/seed_energia_demo.php --apply
```

El cargador es idempotente: identifica los registros por el prefijo `ENE-DEMO-2026-` y crea clientes, comercializadoras, tarifas, gerencia, contratos en distintos estados, incidencias, un desbloqueo y una liquidación de prueba. No se ejecuta durante la instalación del módulo ni elimina datos.

---

## Exportaciones

Se generan en:
- `uploads/exports/energia/`

Tipos:
- CSV liquidación
- CSV asientos contables

---

## Troubleshooting

### “No se pudo instalar el módulo… FK incorrectly formed”
Revisar orden/tipos de columnas en SQL y aplicar scripts actuales del módulo.

### “Referencia y cliente son obligatorios” al crear contrato
Corregido: el formulario envía `contrato_ref` hidden y valida cliente antes de enviar.

### No aparecen sugerencias de dirección
- comprobar carga de `assets/js/core-address-autocomplete.js`
- verificar `base href` y endpoint `address_autocomplete`
- revisar países activos en `energia_admin`

### Vista de gerencias incompleta en instalación antigua
Aplicar migraciones `20260430_000003_*`.

---

## Estado actual
Módulo operativo para flujo comercial completo (contratos -> seguimiento -> gerencias -> liquidación -> informe), con base extensible para reglas de negocio y KPIs específicos.
- Desinstalación: `mod_energia_desbloqueos` debe eliminarse antes de `mod_energia_contratos`; el orden es obligatorio por las FK de revisión de duplicados.
