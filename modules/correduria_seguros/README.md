# Correduría de Seguros · CRM (módulo externo NEXGestión)

CRM completo para corredurías de seguros: cartera de clientes, pólizas, renovaciones,
multicotización, siniestros, comisiones, pipeline comercial (prospectos), gestión documental,
comunicaciones, calendario/tareas, facturación, compañías, agentes, informes, cumplimiento
DGSFP, tickets, campañas, portal del cliente e importación/exportación. Extensión instalable
de NEXGestión construida sobre el contrato estándar de módulos (`manifest.json` + `views/` +
`actions/` + `mounts/` + `hooks/` + `db/`), sin tocar el core. `depends_on: crm_core`.

`conflicts_with: polizas` — el módulo `polizas` (standalone, tabla `mod_polizas` sobre
`clients` del core) implementa su propia cartera de pólizas y solapa por completo con la
gestión de pólizas de este CRM (`cs_polizas` + `cs_clients`, modelo de datos independiente).
No deben activarse ambos a la vez para el mismo cliente/tenant.

## Estructura

- `manifest.json` — 38 vistas, 127 acciones, mounts (sidebar, dashboard widget, settings,
  client panel), public endpoints (`portal`, `status`), permisos por vista.
- `views/` — 38 vistas (panel + detalle + formulario por entidad principal).
- `actions/` — 127 acciones + `_guard.php` (bootstrap común: auth, permiso, método, CSRF/Same-Origin).
- `includes/` — capa compartida: `helpers.php`, `ui.php`, `permissions.php`, `export.php`,
  `jobs.php`, `mod_importacion.php` (motor del asistente de importación).
- `mounts/` — `sidebar_link.php`, `dashboard_widget.php` (KPIs en el dashboard del core),
  `config_button.php` (admin.settings.modules), `client_panel.php` (client.profile.panels),
  `reports_catalog.php` (10 informes publicados en el directorio core de Informes).
- `hooks/` — bloques de contexto IA `ai.context.customer|prospect|ticket` (ver sección Hooks IA).
- `public/` — `portal.php` (área privada del cliente final), `status.php` (healthcheck JSON).
- `db/` — `install.sqlite.sql` / `install.mysql.sql` (+ `uninstall.*`), `seed.preview.php`
  (datos de ejemplo para el entorno de preview).

## Vistas principales

| Área | Vista(s) | Notas |
|---|---|---|
| Panel | `correduria_dashboard` | KPIs con auto-refresh (`dashboard_data`), 2 gráficas Apache ECharts, alertas, notificaciones |
| Clientes | `correduria_clientes` / `_cliente_detalle` / `_cliente_form` | Ficha 360°, búsqueda (`cli_search`), export |
| Pólizas | `correduria_polizas` / `_poliza_detalle` / `_poliza_form` | Estado, duplicado, PDF, unicidad de número (`pol_check_number`) |
| Renovaciones | `correduria_renovaciones` | Contacto, renovar, cancelar |
| Multicotización | `correduria_cotizaciones` / `_cotizacion_detalle` / `_cotizacion_form` | Opciones por compañía, envío, conversión a póliza |
| Siniestros | `correduria_siniestros` / `_siniestro_detalle` / `_siniestro_form` | Gestiones, perito, parte de siniestro |
| Comisiones | `correduria_comisiones` | Estructuras por agente/ramo, recibo de liquidación PDF, recálculo |
| Prospectos | `correduria_prospectos` / `_prospecto_detalle` | Pipeline (mover fase, convertir, perder) |
| Documentos | `correduria_documentos` | Subida/versión/descarga, visibilidad portal |
| Comunicaciones | `correduria_comunicaciones` | Log, plantillas, automatizaciones |
| Calendario/Tareas | `correduria_calendario` / `correduria_tareas` | Feed de eventos (`cal_feed`) |
| Facturación | `correduria_facturacion` / `_factura_detalle` / `_factura_form` | Plazos/cuotas, PDF |
| Compañías / Agentes | `correduria_companias`(+detalle) / `correduria_agentes`(+detalle) | Objetivos, ranking PDF |
| Informes | `correduria_informes` | Vista propia compatible + 10 informes publicados también en el directorio core, con exportación |
| Cumplimiento DGSFP | `correduria_cumplimiento` | Firma, envío, plantillas, RGPD en bloque |
| Tickets | `correduria_tickets` / `_ticket_detalle` | Respuesta, asignación, vínculo a póliza/siniestro |
| Campañas | `correduria_campanas` / `_campana_form` / `_campana_detalle` | Segmentación, envío/pausa/reenvío |
| Portal cliente | `correduria_portal_gestion` | Alta/reset de acceso de portal |
| Importación | `correduria_importacion` | Asistente subir → previsualizar → confirmar (`includes/mod_importacion.php`) |
| Ajustes | `correduria_ajustes` | Config del módulo, papelera (`trash_restore`) |

Ámbito por rol: `cs_role()==='agente'` limita listados/KPIs a `agent_id` propio
(`includes/permissions.php`).

## Modelo de datos

31 tablas `cs_*` (ver `db/install.sqlite.sql` / `install.mysql.sql`): `cs_clients`,
`cs_polizas`, `cs_cotizaciones`+`cs_cotizacion_opciones`, `cs_siniestros`+`cs_siniestro_gestiones`,
`cs_comisiones`+`cs_commission_structures`, `cs_renovaciones`, `cs_prospectos`, `cs_documents`+
`cs_files`, `cs_communications`+`cs_communication_templates`, `cs_automation_rules`+
`cs_automation_log`, `cs_tasks`, `cs_facturas`+`cs_factura_pagos`, `cs_companies`, `cs_agents`,
`cs_compliance_docs`, `cs_tickets`+`cs_ticket_responses`, `cs_campaigns`+`cs_campaign_recipients`,
`cs_portal_users`, `cs_notifications`, `cs_import_logs`, `cs_audit_log`, `cs_settings`,
`cs_modules`.

Detalles no obvios:
- El "título" de un documento vive en `cs_files.original_name` (`cs_documents` no tiene
  `title`); `is_client_visible` vive en `cs_files`.
- `cs_renovaciones` no tiene `last_contact` — se deriva de `cs_communications` por `policy_id`.
- La auditoría de facturación usa `cs_audit_log.module = 'facturacion'`.
- `cs_prospectos` usa `score` / `won_client_id` / `expected_close_date` / `insurance_type`.
- `pro_convert` deja el NIF del cliente creado a `NULL` y dispara el email de bienvenida.
- `cs_nif_valid()` valida solo formato (8 dígitos + letra), no el dígito de control real.

## Contrato de acciones

Igual que el resto de módulos NEXGestión: una acción **devuelve** el array del resultado
(`['ok'=>bool, ...]`) sin echar nada al body — el router del core lo emite como JSON (fetch
sin `HX-Request`) o lo usa como flash y re-renderiza la vista (`HX-Request`/`Accept:text/html`).
Las acciones que emiten su propio body (CSV/XLS/PDF/descarga) hacen `return;` sin array.

Gráficas Apache ECharts: `<div data-crm-chart="echarts" data-chart-config="<?=s(json_encode($cfg))?>" style="min-height:Npx">`
— el shell del core las monta solo (`DOMContentLoaded` + `htmx:afterSettle`).

## Capacidades del core consumidas (`consumes`)

| Capacidad | Uso en este módulo |
|---|---|
| `crm_core.clients` | Panel «Pólizas y siniestros» en la ficha de cliente del core (mount `client.profile.panels`); el id de cliente del core se corresponde con `cs_clients.id`. |
| `crm_core.ai.context` | Hooks `ai.context.customer` / `ai.context.prospect` / `ai.context.ticket` (ver abajo). |
| `crm_core.mail_runtime` | Salida de comunicaciones (plantillas, automatizaciones, campañas, invitaciones de portal). Ver «Correo y comunicaciones». |

`depends_on: crm_core` · `provides: correduria_seguros.capability.crm` ·
`conflicts_with: polizas` (ver arriba).

## Hooks IA (`ai.context.*`)

Bloques de contexto de negocio (texto plano compacto, `''` si la entidad no pertenece al
módulo) declarados en `manifest.json → hooks`:

| Hook | Anchor | Aporta |
|---|---|---|
| `correduria_ai_customer_context` | `ai.context.customer` | Pólizas activas + prima anual, vencimientos ≤60 días, siniestros abiertos, recibos pendientes y acción recomendada. Solo lee, no persiste. |
| `correduria_ai_prospect_context` | `ai.context.prospect` | Fase del pipeline, probabilidad/score, prima estimada, cierre previsto, días en fase y siguiente paso comercial. Solo lee. |
| `correduria_ai_ticket_context` | `ai.context.ticket` | Estado/prioridad del ticket, asegurado y póliza/siniestro vinculados, riesgo de primera respuesta pendiente. Solo lee. |

No hay acciones IA mutables en el módulo (nada escribe por decisión de IA).

## Correo y comunicaciones (contrato)

- **Dirección de flujo: saliente** (SMTP transaccional sobre `crm_core.mail_runtime`). La
  entrada (`direction = 'entrante'`) solo se registra manualmente por el staff en el log.
- **Desencadenantes:** automatizaciones por evento (`cs_automation_rules` + plantillas
  `cs_communication_templates` vía `cs_send_template()`: bienvenida, renovación, siniestro…),
  campañas (`cs_campaigns`), invitación/reset del portal (`por_invite`/`por_reset`) y envíos
  manuales desde Comunicaciones.
- **Entidades vinculadas:** todo envío queda en `cs_communications` ligado a `client_id`
  (y opcionalmente `policy_id`); las automatizaciones dejan rastro en `cs_automation_log`.
- **Runtime:** el módulo NO gestiona credenciales SMTP/IMAP propias; en preview el envío es
  simulado (log). En producción la salida real debe delegarse al runtime común del core.
- **Permisos:** enviar requiere `correduria_comunicaciones.crear` (campañas:
  `correduria_campanas.enviar`).

## Endpoints públicos y autenticación

URLs públicas siempre vía `app_public_url('<alias>', [...])` — nunca rutas físicas ni
`router.php?public_alias=` construido a mano (regla de plataforma).

- **`correduria/portal`** (`public/portal.php`) — área privada del asegurado. Autenticación
  propia: sesión PHP bajo `cs_portal_user_id` (no pisa la del CRM), login email+contraseña
  (`password_hash`), activación/reset por token de un solo uso (`activation_token`).
  `Same-Origin` obligatorio en todo POST (`app_verify_same_origin_request`), patrón PRG,
  descargas de documentos con hash. Autocontenido: carga `includes/helpers.php`, que hace el
  bootstrap de `db.php`/`helpers.php` del core por sí mismo (no depende del router).
- **`correduria/status`** (`public/status.php`) — healthcheck JSON máquina-a-máquina, solo
  GET. Política de autenticación: si el ajuste `cs_settings.status_token` está definido exige
  `?token=` (comparación `hash_equals`); sin él es público y solo expone agregados no
  sensibles (contadores y versión).

## Pruebas mínimas de regresión

1. Activar el módulo (`crm_core` como dependencia) y comprobar que las 20 entradas de
   sidebar cargan sin error.
2. Panel: KPIs, gráficas, alertas, notificaciones (marcar leída/todas).
3. Alta de cliente → póliza → siniestro → comisión → renovación (flujo cruzado completo).
4. Multicotización → convertir a póliza.
5. Prospecto → convertir a cliente (revisar NIF `NULL` y email de bienvenida).
6. Exportar CSV/XLS/PDF desde al menos 3 listados distintos.
7. Importación: plantilla → previsualizar (con duplicado/error a propósito) → confirmar →
   exportar errores.
8. Portal cliente: invitar, resetear acceso, entrar por `public/portal.php`.
9. Papelera (`correduria_ajustes`): eliminar un registro y restaurarlo.
10. Widget del dashboard del core y panel en ficha de cliente (mount `client.profile.panels`).

## Estado

Módulo code-complete: 38/38 vistas y 127/127 acciones del manifest existen en disco, pasan
`php -l` y responden sin errores fatales (barrido completo por router real + acciones JSON/
export/escritura verificado). Ver `PROMPT_IA.md` solo como prompt histórico usado para generar
el andamiaje inicial del módulo — no describe este módulo, describe la plantilla genérica de
partida.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- KPI: CoreKpiCard adopted in `views/dashboard.php`, `clientes.php`, `polizas.php`, `documentos.php`, `tareas.php`, `campanas.php`, `siniestros.php`, `cotizaciones.php`, `facturacion.php`, `comisiones.php`, `cumplimiento.php`, `renovaciones.php`, `tickets.php`, `portal_gestion.php`, `comunicaciones.php` and `informes.php`; the domain owns metric calculation, semantic tone, filter URLs, fallback links and HTMX swaps. The two Cumplimiento groups remain separate because they target different HTMX regions. The dynamic report producer declares stable identities and tones; no `cs_kpis()` consumers remain in views.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adoptadas en el kit compartido y en las vistas migradas; Portal Gestión aplica campos Core UI también a las URL copiables de solo lectura. `views/importacion.php` usa `choice` para entidad y botones oficiales; el input CSV/TXT monta CoreFilePond con `storeAsFile`, un archivo y límite cliente de 16 MB. El auditor registra la deuda residual de `views/`/`mounts/` bajo `scripts/module_ui_primitives_baseline.json`, sin rebaseline.
- Selectores: CoreSelect adopted en filtros, catálogos y acciones masivas de `views/clientes.php`, `polizas.php`, `tickets.php`, `ticket_detalle.php`, `informes.php`, `siniestros.php`, `facturacion.php`, `factura_detalle.php`, `companias.php`, `portal_gestion.php`, `renovaciones.php`, `documentos.php`, `cumplimiento.php`, `ajustes.php`, `agentes.php` y Tareas; native para enums cortos, PineUI para catálogos largos. Ajustes conserva booleanos/rol native y Agentes monta filtros/selects de edición native.
- Fechas: `views/cotizaciones.php` conserva `input[type=date]` bajo auto-mount CoreDatepicker y usa la primitive de campo compacta; no carga un datepicker paralelo.
- Elecciones: Renovaciones usa CoreChoice para el resultado de cierre y la opción de cancelar también la póliza; Importación viste la elección nativa de entidad con `ui_field_classes('choice')`. Valores y semántica siguen siendo controles HTML nativos.
- Selección dinámica: `views/companias.php` compone `ui-selectable`/`aria-current` para alternar tarjetas/tabla y `ui-selectable`/`data-selected` para los chips de producto, con el checkbox nativo `sr-only` como fuente de valor.
- Listas de Agentes: tarjetas/tabla compone `ui-selectable--segment` con `aria-current`; los cambios de modo siguen siendo navegación HTMX.
- Ajustes: campos configurables con etiquetas asociadas e IDs estables, selects CoreSelect y botones oficiales; la activación de módulos usa `ui-selectable--toggle` con `aria-pressed`.
- Campañas: `views/campana_detalle.php` usa selectable chip/`aria-current` en los filtros de destinatario, sin alterar `rst` ni la navegación HTMX. Documentos conserva CoreFilePond/CoreSelect y sus submits componen botones core.
- Calendario: su navegación mensual usa enlaces/botones secundarios `sm` y conserva `y`, `m`, `partial=cal` y el swap de la región HTMX.
- El modal compartido de tarea en Calendario/Tareas viste eliminar, cancelar y guardar con primitivas; conserva `hidden`, permisos, confirmación, acciones y región de recarga.
- Las confirmaciones compartidas consumen `ui_button_classes()` para Cancelar y la acción contextual primaria/destructiva, conservando sus opciones y callbacks.
- Detalle de Cotización usa `choice` para la opción de conversión, Modal CorePines para foco/portal/cierre y variantes core para enviar/convertir/PDF/duplicar/rechazar; el estado visible sigue a `convertOption`.
- El motivo de cancelación de Póliza se crea dentro de la confirmación; `csConfirm()` monta su `data-core-select` dinámico con clases `select/sm`, sin alterar `cancel_reason`.
- Campañas: `views/campana_detalle.php` usa el contrato selectable chip/`aria-current` en los filtros de destinatario, sin alterar `rst` ni la navegación HTMX. Documentos conserva CoreFilePond/CoreSelect y sus tres submits componen la primitiva oficial de botón.
- Cotizaciones: `fd`/`fh` conservan `input[type=date]` con auto-mount CoreDatepicker y geometría `text/sm/auto`.
- Overlays y confirmaciones: CorePines adopted en `views/comunicaciones.php` y el modal de conversión de `cotizacion_detalle.php`; el root portaliza el modal, gestiona foco/retorno y cierres explícitos. El backdrop no lo descarta; Escape es opcional por contrato. Las confirmaciones compartidas usan botones core; no hay `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido); los chips de tipo documental/seguro, canales de Comunicación y contadores de `cs_tabs()` componen la primitiva, conservando catálogos, iconos, etiquetas y selección. El indicador de antigüedad de siniestros, contadores de Campañas/Tareas, número de línea de Importación y etiqueta de autor en Tickets delegan solo el color en `ui_badge_skin_classes()` para preservar geometría. `cs_color_classes()` deriva los badges de catálogo al skin core cuando está disponible; mantiene dot/text para iconos y fallback de paleta solo en preview aislado.
- Theme V2 en vistas: `cumplimiento.php`, `factura_detalle.php`, `campana_form.php`, `ticket_detalle.php`, `importacion.php` y `cotizacion_detalle.php` usan tokens de superficie y acentos semánticos para estados; los dominios conservan condiciones, etiquetas, prioridad/severidad, límites y catálogos.
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

Continuación 2026-09-23: `views/comisiones.php` ya migró 16 controles y cinco
acciones a variantes correctas de las primitivas. La auditoría estricta de esa
vista queda en 0 campos y 0 botones; se conservan el resto de hallazgos y la
línea base. Detalle y siguiente lote en `CHANGELOG.md` / `BITACORA.md`.

Continuación 2026-09-23: `views/comunicaciones.php` corrige 28 campos de caja
con variantes `text`, `select`, `textarea` y `choice`; fecha de filtro mantiene
su ancho automático, y el cuerpo de plantilla conserva su familia monoespaciada.
Filtros, valores, selects iniciales, roles, `FormData`, rutas, handlers y swaps
HTMX se conservan. El auditor deja un único control intencionalmente sin piel:
el checkbox `sr-only` que alimenta un switch visual hermano, excluido según
`STACK_CORE_UI.md`. También se corrige el enlace iconográfico Editar, que usaba
clases de etiqueta en vez de la primitiva de botón. Cinco acciones pasan a
botones `primary`/`secondary` `sm`. El combobox compartido conserva su hidden
`client_id`, búsqueda delegada y selección; su input visible usa `text/sm` con
espacio para la lupa. Módulo 1760 → 1709; baseline intacta. Prueba focal y
detalle en `CHANGELOG.md` / `BITACORA.md`.

Continuación 2026-09-23: `views/ajustes.php` asocia etiquetas y campos
dinámicos, monta CoreSelect en ajustes booleanos y rol (native) y catálogo de
agentes (PineUI desde 12 opciones), y normaliza cuatro acciones. El control de
activación usa el patrón oficial toggle con `aria-pressed`. Acciones, payloads,
confirmaciones, permisos y recargas HTMX permanecen iguales. Auditoría 1180 →
1160, baseline intacta; smoke autenticado pendiente. Detalle en `CHANGELOG.md`
y `BITACORA.md`.

Continuación 2026-09-23: `views/agentes.php` monta CoreSelect en cinco selects
cortos; el filtro mensual usa su primitive de campo y NIF conserva uppercase
con etiqueta enlazada. Tarjetas/tabla usan selectable segment con `aria-current`;
alta, edición, baja, impresión y guardado tienen semántica/nombres accesibles y
piel oficial. Alta/edición sincronizan los selects tras el tick de Alpine.
Acciones, permisos, payload y recargas HTMX siguen iguales. Auditoría 1160 →
1147, sin rebaseline; vista sin hallazgos estrictos. Smoke autenticado pendiente.

Continuación 2026-09-23: los filtros `fd`/`fh` de creación en
`views/cotizaciones.php` usan `ui_field_classes('text', 'sm', 'auto')` y
CoreDatepicker automático sobre `input[type=date]`. Names, valores ISO,
`change`, destino HTMX, helper/chips y exportación permanecen sin cambios.
Auditoría 1147 → 1143, baseline intacta; la vista queda sin hallazgos estrictos
de campo. Detalle en `CHANGELOG.md` y `BITACORA.md`.

Continuación 2026-09-23: `views/poliza_form.php` migra 23 controles a variantes
según elemento, conservando `cs-invalid`, repoblado, Alpine, cálculo readonly,
chequeo del número y contrato POST/HTMX. El número de póliza usa familia
monoespaciada por el eje oficial. Cancelar y Guardar/Crear adoptan los botones
oficiales `secondary/md` y `primary/md`; navegación HTMX y submit se conservan.
Auditoría acumulada 1709 → 1676; baseline intacta. La prueba focal y el detalle
de verificación están en `CHANGELOG.md` / `BITACORA.md`.

Continuación 2026-09-23: `views/cliente_form.php` migra 20 controles visibles
por tipo (14 `text/sm`, tres `select/sm`, un `textarea/sm` y dos `choice`), y
los botones del pie a `secondary/md` y `primary/md`. El display `inline-flex`
permanece fuera de la primitive; la fecha RGPD opcional usa `width=auto` para
mantener su ancho. Conserva validación inline, selección `peer` de tipo de
cliente, datos iniciales/`old`, bindings Alpine, validación on-blur y
`cli_save`/HTMX. El radio `client_type` se mantiene intencionalmente `sr-only`:
no tiene caja visible que unificar; el `<span>` hermano muestra la selección
con `peer-checked:*`, según «Cuando NO migrar» de `STACK_CORE_UI.md`. Auditoría
acumulada 1676 → 1646; baseline intacta. Ver `CHANGELOG.md` / `BITACORA.md`
para validación.

Continuación 2026-09-23: `views/campana_form.php` migra los diez controles con
caja a variantes por tipo y los cuatro botones a primitivas oficiales. Se
preservan segmentación, selecciones, errores, defaults/`old`, Alpine, contador
en vivo, programación y callbacks. Canal, tipos de póliza, estados y modo de
envío son inputs `sr-only`: su superficie son spans/cards hermanos con
`peer-checked`, así que no reciben piel `choice`, conforme a «Cuando NO
migrar» en `STACK_CORE_UI.md`; cada excepción está anotada junto al control.
Auditoría acumulada 1676 → 1617; baseline intacta. Ver `CHANGELOG.md` /
`BITACORA.md` para validación.

Theme V2 normaliza también su piel fija: las tarjetas `peer-checked` de canal,
segmento y envío marcan la selección con borde `tertiary`; superficies y preview usan tokens; el
contador y los bloqueos de campaña delegan sus tonos `info`/`warning` a roles
semánticos. No cambian catálogo, condición de edición ni markup de preview.

Continuación 2026-09-23: `views/factura_form.php` migra once cajas y los dos
botones del pie. Los campos readonly de IVA/total usan la primitive `text/sm`
con superficie neutral; se retira la clase de etiqueta que se había aplicado
al input Total. Se preservan formato decimal, valores de alta/edición/`old`,
filtros cliente-póliza, cálculo en vivo y envío/HTMX. El radio `invoice_type`
permanece `sr-only` y delega la selección en su tarjeta `peer-checked`; no
recibe `choice`, conforme a «Cuando NO migrar» en `STACK_CORE_UI.md`. Auditoría
acumulada 1617 → 1597; baseline intacta.

Continuación 2026-09-23: `views/siniestro_detalle.php` normaliza doce cajas
según tipo y ancho (dos selects, siete campos de texto/fecha y tres áreas de
texto); conserva diez claves `cs-invalid`, `old`, Alpine y los POST/HTMX de
gestión, estado y peritación. Las tres acciones auditadas y los botones
concatenados de Imprimir/Eliminar usan variantes oficiales. Auditoría acumulada
1597 → 1574, baseline intacta. Prueba y verificación en `CHANGELOG.md` /
`BITACORA.md`.

Continuación 2026-09-23: `views/cotizacion_form.php` normaliza diez cajas y
seis acciones de formulario/repetidor; el campo mensual readonly adopta la
primitive de texto con superficie neutral. Se preservan `cs-invalid`, el radio
Alpine `sr-only`, valores `old`, cálculo, payload y HTMX. Auditoría acumulada
1574 → 1540; baseline intacta. El buscador remoto después adoptó el select
fuente CoreSelect/PineUI, `setOptions()` y el endpoint `cli_search`, preservando
`client_id` único, accesibilidad, selecciones y HTMX. El modal compartido de
Tareas normalizó además sus diez campos; sus selectores de edición y acciones
masivas usan CoreSelect, con sincronización de valores, reset y error visible.
La fecha y checkbox de selección por fila adoptan primitivas; el checkbox
circular de completar conserva su señal de estado. Auditoría total 1502 sin
rebaseline. Pruebas y detalle en `CHANGELOG.md` y `BITACORA.md`.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Hooks IA (`hooks/ai_customer_block.php`, `hooks/ai_prospect_block.php`, `hooks/ai_ticket_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`cs_btn`, `cs_input_cls`, `cs_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Sin ficheros de negocio en el paquete:** `storage/` movida a `modules/_legacy_storage/correduria_seguros/` (reversible). El código ya escribía por `app_module_upload_dir('correduria_seguros', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 265 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **307** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php correduria_seguros`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php correduria_seguros`.

Continuación 2026-09-23: `views/documentos.php` adopta CoreSelect en filtros,
acciones masivas, tipo documental y vínculos de cliente/póliza/siniestro; los
dos inputs de subida usan CoreFilePond (`storeAsFile`, 20 MB y tipos
permitidos preservados). Se retira el drag-and-drop paralelo y el título se
prefija con `core:filepond:addfile`. La edición hidrata selects después del
reset asíncrono de CoreSelect. Filtros HTMX, campos, acciones, permisos y
payloads de upload/versionado/edición/bulk no cambian. Módulo 1502 → 1468,
baseline intacta; verificación y siguiente lote en `BITACORA.md`.

Continuación 2026-09-23: `views/cumplimiento.php` elimina los nueve hallazgos
de campo; todos sus selects montan CoreSelect (PineUI para asegurados/pólizas),
el adjunto usa CoreFilePond y las acciones adoptan primitivas oficiales. Se
conservan HTMX, permisos, endpoints y payloads; auditoría acumulada 1468 →
1421, baseline intacta. El detalle operativo y el siguiente lote están en
`BITACORA.md`.

Continuación 2026-09-23: la piel genérica de Cumplimiento migra superficies,
bordes, acentos y texto auxiliar a tokens Theme V2. Se mantienen los tonos
semánticos del checklist, la barra invertida de selección y los backdrops de
los modales locales. Contrato focal y lint pasan; el inventario del módulo baja
de 1065 a 1008, sin rebaseline. El siguiente triage está en `BITACORA.md`.

Continuación 2026-09-23: `views/factura_detalle.php` usa tokens Theme V2 en la
piel genérica, `data-ds-tone` para avisos de estado y botones core para PDF y
cobro de plazos. Se preservan el énfasis tenue de plazos pagados y los
backdrops locales. Prueba contractual, lint y auditoría pasan; acumulado 1008
→ 943, sin rebaseline. Siguiente triage en `BITACORA.md`.
