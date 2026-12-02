# CORECONS · CRM para Construcción y Reformas

Módulo instalable de NEXGESTION (slug `crm_gestion_obras`) que cubre el ciclo
completo de una empresa de construcción y reformas: del lead comercial a la
postventa, con un **motor de presupuestos con IA** en el centro que consolida
en vivo los precios reales que ya viven en el resto del CRM (tarifas de
proveedor, coste/hora real de RRHH, catálogo propio, histórico de obras y
bancos externos) — **sin inventar cifras**: cada partida muestra la fuente de su
precio.

- **Slug:** `crm_gestion_obras` · **Versión:** 1.0.0 · **Prefijos:** vistas `obras_`, tablas `go_`, funciones `go_`
- **44 vistas (38 de negocio + 6 mosaicos de navegación) · 192 entradas de acción (182 ficheros declarados) · 48 tablas**
- UI en español, formatos es-ES (fechas DD/MM/YYYY, dinero `1.500,00 €`, `12,50%`).
- Roles, permisos, seguridad, backup y cifrado los aporta el core NEXGESTION;
  **este módulo no los reimplementa** (solo declara sus permisos en el manifest).

## Navegación: mosaicos por objetivo

El menú lateral del CRM muestra **9 entradas**, no las 37 vistas. Seis son
**mosaicos**: una rejilla de tarjetas (icono, descripción y un dato vivo) que
abre las pantallas de ese objetivo. Las otras tres son pantallas únicas que
cuelgan directamente del menú.

| Entrada del menú | Tipo | Contenido |
|---|---|---|
| Seguimiento comercial | mosaico | Seguimientos · Preventas y reservas · Clientes 360° |
| Presupuestos | mosaico | Presupuestos IA · Banco de precios · Catálogo de precios · Plantillas |
| Obras y proyectos | vista | — |
| Control financiero | mosaico | Desviaciones · Certificaciones · Facturación · Tesorería |
| RRHH y partes | mosaico | Trabajadores · Fichajes · Partes diarios · Coste/hora real · Ausencias · EPIs y PRL |
| Compras y proveedores | mosaico | Proveedores · Tarifas · Comparador · Pedidos · Facturas de proveedor |
| Postventa y garantías | mosaico | Incidencias de postventa · Garantías |
| IA y Analítica | vista | — |
| Configuración | vista | — |

La agrupación vive **en un solo sitio**, `includes/hubs.php`:

- `go_hubs()` — definición de los mosaicos y sus tarjetas (única fuente de la verdad).
- `go_hub_stats($hubId)` — el dato vivo de cada tarjeta; cada cifra va en su propio
  try/catch, así que una tabla ausente deja la tarjeta sin número pero nunca rompe
  el mosaico.
- `go_puede_ver($viewId)` — oculta las tarjetas que el grupo del usuario no podría
  abrir (delega en `GestorModulos::tienePermiso`; fuera del core, acceso total).
- `go_hub_de_vista()` / `go_hub_back()` — el mosaico al que pertenece una pantalla.
  `go_page_header()` los usa para poner el breadcrumb **«← Volver a <mosaico>»**
  automáticamente en las 24 pantallas agrupadas, sin tocarlas una a una; las vistas
  de detalle que ya pasan su propio `backUrl` conservan el suyo.

Las pantallas agrupadas **no han cambiado**: conservan id, fichero, acciones y
permisos, y solo llevan `"menu": false` en el manifest (igual que las 10 vistas de
detalle que el módulo ya tenía así). Siguen siendo enrutables por su URL de siempre,
así que todos los enlaces cruzados entre dominios siguen funcionando.

Para añadir una pantalla a un mosaico: crear la vista como siempre, declararla en el
manifest con `"menu": false` y añadir su tarjeta al array de `go_hubs()`. No hay que
tocar ni el menú ni los breadcrumbs.

## Dominios

| # | Dominio | Vistas principales |
|---|---------|--------------------|
| 1 | **Presupuestos IA** (núcleo) | `obras_presupuestos`, `obras_presupuesto_form` (asistente 5 pasos), `obras_presupuesto_detalle`, `obras_banco_precios` |
| 2 | **CRM Comercial** | `obras_pipeline` (kanban), `obras_preventas`, `obras_clientes`, `obras_cliente_detalle` (360°) — el panel global y la captación de leads los provee el core |
| 3 | **Proyectos y Obras** | `obras_proyectos`, `obras_proyecto_form`, `obras_proyecto_detalle` (cronograma Gantt, tareas, subcontratas, documentos, incidencias, costes) |
| 4 | **Control Financiero** | `obras_finanzas` (desviaciones), `obras_certificaciones`, `obras_facturas`, `obras_factura_form`, `obras_tesoreria` |
| 5 | **RRHH y Partes** | `obras_trabajadores`, `obras_trabajador_detalle`, `obras_fichajes`, `obras_partes`, `obras_costes_mo`, `obras_ausencias`, `obras_prl` |
| 6 | **Compras y Proveedores** | `obras_proveedores`, `obras_proveedor_detalle`, `obras_tarifas`, `obras_comparador`, `obras_pedidos`, `obras_pedido_detalle`, `obras_facturas_proveedor` |
| 7 | **Postventa y Garantías** | `obras_postventa`, `obras_postventa_detalle`, `obras_garantias` |
| 8 | **IA y Analítica** | `obras_ia_paneles` (un único módulo con pestañas: KPIs, Riesgos, Mercado, Sentimiento; el asistente de chat lo provee el ecosistema) |
| 9 | **Configuración** | `obras_config`, `obras_catalogo`, `obras_plantillas` |

## La columna vertebral: el motor de precios y la integración entre dominios

Todo gira en torno a `includes/engine.php`. El flujo estrella:

```
Lead → (scoring IA go_lead_score) → Oportunidad → Presupuesto
  │  go_consolidar_presupuesto(): por partida, precio de material por cascada de
  │  fuentes REALES → 1º tarifa de proveedor (preferida/más reciente), 2º catálogo
  │  propio, 3º histórico de presupuestos aceptados, 4º banco externo, si no 0 y
  │  fuente 'manual'. Mano de obra = horas × coste/hora real de la categoría
  │  (recalculado desde fichajes) o convenio. Cada partida guarda su fuente_precio.
  ▼
Aceptar (go_presupuesto_aceptar) → crea OBRA (importe_contratado = PEC baseline)
  + pedidos de compra borrador agrupados por proveedor + notificación
  ▼
Ejecución: partes/fichajes (mano_obra), pedidos recibidos y facturas de proveedor
  (materiales), hitos de subcontrata (subcontratas) → todos imputan al LIBRO MAYOR
  go_costes (go_coste_add, idempotente por origen+origen_id → sin doble imputación)
  ▼
Financiero: desviación = coste real acumulado vs baseline (go_desviacion_obra);
  al superar el umbral genera alerta y riesgo. Certificación por hito → factura
  parcial → tesorería.
  ▼
Postventa: obra entregada → garantías LOE (acabados 1a, instalaciones 3a,
  estructural 10a). Incidencias reabren el 360° del cliente.
  ▼
IA: riesgos (retraso/sobrecoste/calidad) por reglas sobre datos reales; asistente
  conversacional que responde consultas SQL en lenguaje natural; sentimiento;
  informe de salud financiera en lenguaje natural.
```

## Estructura de ficheros

```
crm_gestion_obras/
├── manifest.json            # 37 views, 178 actions, 4 mounts, 2 hooks, 2 public_endpoints
├── includes/
│   ├── helpers.php          # catálogos, formato es-ES, numeración, notify, audit, filtros
│   ├── engine.php           # motor de precios + integraciones entre dominios
│   ├── jobs.php             # go_run_daily_jobs(): caducidades, desviaciones, riesgos, avisos
│   ├── ui.php               # componentes HTML (badges, KPIs, tabs, tablas, paginación…)
│   ├── export.php           # go_export_emit (CSV/XLS), go_pdf_shell, periodos
│   ├── dash.php             # go_dash_metrics() compartida por dashboard + dash_data/pdf
│   └── permissions.php      # stub: delega en el core; en preview da acceso total
├── views/                   # 37 vistas (una por pantalla)
├── actions/                 # 178 acciones (mutaciones, exports, JSON) + _guard.php
├── mounts/                  # sidebar_link, dashboard_widget, config_button, client_panel
├── hooks/                   # dashboard_hook, ai_customer_block (contexto para el asistente del core)
├── public/                  # portal.php (área privada del cliente), status.php (salud JSON)
├── db/                      # install/uninstall .sqlite.sql y .mysql.sql + seed.preview.php
├── BUILD_SPEC.md            # especificación funcional por dominio (referencia de desarrollo)
├── PATTERNS.md              # esqueletos de vista/acción e inventario de funciones go_*
└── CHANGELOG.md             # hitos y cambios del módulo
```

## Contrato de acciones (router)

- La acción que **devuelve un array** se usa como flash (`$module_action_result`)
  y se re-renderiza la vista si viene por HTMX; con `Accept: application/json`
  (fetch) el router lo emite como JSON. Validación → `['errors'=>[...],'old'=>$_POST]`.
- La acción que **emite su propio cuerpo** (PDF, CSV, `HX-Redirect`) hace `return;`
  (nunca devuelve array ni imprime doble JSON).

## Exportaciones

`includes/export.php` es el único punto de salida de ficheros (`go_export_emit`):

- **CSV** — separador `;`, UTF-8 con BOM, `fputcsv` con `$escape` explícito.
- **Excel** — **XLSX real (OOXML)**, no una tabla HTML renombrada: `go_xlsx_emit()`
  monta las seis partes del paquete y `go_zip_build()` el contenedor ZIP a mano con
  zlib (el entorno no tiene ZipArchive ni PhpSpreadsheet). Cabecera en negrita e
  inmovilizada, anchos de columna al contenido, y las cifras en formato es-ES
  (`1.500,00 €`, `12,50%`) se escriben como **número** con su formato —
  `go_xlsx_numero()` — para que sumen y ordenen; los códigos, fechas, NIF y
  teléfonos se quedan como texto. Los formatos `xls` y `excel` son alias de `xlsx`,
  así que los enlaces antiguos siguen funcionando.
- **PDF** — documento HTML imprimible con la marca de la empresa y `window.print()`.
  Los enlaces que lo abren llevan siempre `hx-boost="false" target="_blank"`.

## Endpoints públicos

Declarados en `public_endpoints` del manifest; el contrato canónico es el alias
(`app_public_url('<alias>')` en el código — nunca rutas hardcodeadas ni
`router.php?public_alias=...` construido a mano):

- Alias `obras/portal` — Portal del cliente (obras, presupuestos con aceptación
  digital, facturas, garantías, incidencias postventa). Autocontenido (hace su
  propio `require` de `db.php` si no entra por el router), Same-Origin forzado
  en todos los POST, patrón PRG.
  **Autenticación: email + código de acceso del cliente.** El código lo genera
  `go_portal_codigo($clientId)`: 8 caracteres derivados por HMAC-SHA256 del
  secreto del módulo (ajuste `go_portal_secret`, autogenerado en el primer uso)
  y el id del cliente, con alfabeto sin caracteres confundibles. No hay tabla de
  credenciales: rotar `go_portal_secret` invalida todos los códigos a la vez. El
  staff ve y copia el código en la ficha 360° del cliente y en el panel del
  módulo dentro del perfil de cliente del core. La sesión vive en
  `$_SESSION['go_portal_client_id']` y no pisa la del CRM. El portal responde lo
  mismo ante un email desconocido que ante un código erróneo (no revela qué
  correos son clientes), compara en tiempo constante y limita los intentos
  (8/minuto por IP vía `app_rate_limit_allow()` del core, 10 por sesión).
  **Modo demostración:** el acceso antiguo sin contraseña (selector con todos
  los clientes) sigue disponible con el ajuste `go_portal_demo = 1` —casilla en
  Configuración → Parámetros—, **desactivado por defecto**; úsalo solo para
  enseñar el producto.
- Alias `obras/status` — JSON de salud del módulo (solo GET, solo agregados no
  sensibles, sin autenticación).

Las acciones staff (`actions/*.php`) van protegidas por el guard común
`actions/_guard.php` (método, Same-Origin, usuario autenticado, módulo
habilitado, acceso de grupo y permiso granular) y nunca se usan como endpoint
público.

## Capacidades del core consumidas

Declaradas en `manifest.json` (`depends_on` / `consumes` / `provides`):

- `crm_core.clients` — los clientes son la tabla core `clients` (el módulo no
  duplica la entidad; añade columnas `nif`/`zona` vía migración idempotente y
  monta panel en `client.profile.panels`).
- `crm_core.ai.context` — hook `ai.context.customer`
  (`hooks/ai_customer_block.php`): bloque compacto de negocio (obras,
  presupuestos, incidencias postventa abiertas del cliente), sin dumps de
  columnas.

**Capacidad requerida no catalogada:** el hook `dashboard_widgets`
(`hooks/dashboard_hook.php`) registra el widget de KPIs en el catálogo de
widgets del dashboard; este anchor no figura en
`modules/HOOKS_AND_MOUNTS_CATALOG.md` (el mount `dashboard.widgets` sí, y el
módulo también lo declara). Si el core retira el evento, basta el mount.

**Dominios propios vs. core (justificación):** presupuestos, certificaciones,
facturas (`go_facturas`) y contratos de preventa son entidades verticales del
sector construcción (capítulos/partidas, certificación por hito, retención de
garantía, LOE) que el dominio genérico `crm_core.proposals_budgets` /
`crm_core.billing` no modela; las notificaciones internas usan
`go_notificaciones` propia. Si el core expone estas superficies para módulos,
la migración se evaluará aquí.

## Acciones IA del módulo

El asistente conversacional lo provee el ecosistema (este módulo solo aporta
contexto vía `ai.context.customer`). Acciones IA propias:

```text
Accion: ia_recalcular
Objetivo: recalcular riesgos de obra (retraso/sobrecoste/calidad) y sentimiento
          por reglas sobre datos reales del módulo
Entrada:  (sin parámetros; opera sobre toda la BD del módulo)
Salida:   ok, msg (nº de riesgos/paneles recalculados)
Efecto:   escribe en go_riesgos / go_sentimientos (idempotente)
Permiso:  obras_ia_paneles.gestionar

Accion: ia_informe
Objetivo: informe de salud financiera en lenguaje natural (desviaciones,
          tesorería, facturas vencidas) como documento imprimible
Entrada:  (GET; filtros opcionales de periodo)
Salida:   HTML standalone vía go_pdf_shell (la acción emite cuerpo propio)
Efecto:   no persiste
Permiso:  obras_ia_paneles.ver
```

El scoring de leads (`go_lead_score`) es una función interna del motor
(`includes/engine.php`), determinista y por reglas; no llama a proveedores
externos.

## Correo y comunicaciones

El módulo **no envía ni recibe correo** (no consume `crm_core.mail_runtime`).
Los avisos operativos (presupuesto aceptado, incidencia del portal, alertas de
desviación y caducidades de los jobs) son notificaciones internas
(`go_notify()` → `go_notificaciones`). Si en el futuro se añade aviso por email
al cliente, se integrará con el runtime de correo del core, no con SMTP propio.

## Permisos (declarados en el manifest, resueltos por el core)

Por vista: `ver`, `crear`, `editar`, `eliminar`, `exportar`, `bulk` y algunos
específicos (`duplicar`, `enviar`, `aceptar`, `importar`, `gestionar`). El core
asigna estos permisos por grupo; el módulo solo los declara.

## Instalación / pruebas

1. Instalar desde Configuración → Módulos (ejecuta `db/install.<motor>.sql`).
2. Asignar permisos por grupo.
3. En el entorno de preview standalone: `db.php` instala el esquema, siembra la
   demo (`db/seed.preview.php`) y ejecuta los jobs diarios.

**Barrido de salud** (sin socket, el sandbox no permite `php -S`):
`php crm_gestion_obras/tools/render_view.php <view_id> [k=v ...]` renderiza una vista
sobre una copia aislada de la BD. La afirmación histórica de 37 vistas sin
warnings y el flujo estrella end-to-end corresponde a la última verificación
documentada, no al estado actual del harness: la llamada CLI ahora falla antes
de incluir la vista (`no such table: groups`) porque módulos preview y core
intentan bootstraps incompatibles sobre la misma conexión. No regenerar ni
borrar la BD compartida para sortearlo. El contrato de render aislado de
Presupuesto detalle usa SQLite in-memory:
`php modules/crm_gestion_obras/tools/presupuesto_detalle_render_contract_test.php`.

## Datos demo (seed)

Constructora ficticia "Reformas Guadalquivir SL" (Sevilla): 10 leads, 6
oportunidades, 5 presupuestos (2 aceptados con obra), 4 obras (una **desviada
+15,5%**, una entregada con garantías LOE y postventa), 8 trabajadores, 5
proveedores con 25 tarifas, catálogo y plantillas, facturas/certificaciones/
tesorería, riesgos, sentimiento y mercado por zonas.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): el corte histórico del 2026-09-11 migró 339 controles y dejó 336 con clases condicionales o de dominio. El auditor reconoce adaptadores sólo si llevan `@ui-field-adapter` y su cuerpo retorna `ui_field_classes()`. `go_input_cls()` cumple ese contrato: 105 llamadas ya no se confunden con markup manual. No aumentar el ratchet ni regrabar su baseline para ocultar deuda.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays: adopted con CorePines en `views/proyecto_detalle.php` (2), `views/presupuesto_detalle.php` (4), `views/pedido_detalle.php` (1), `views/tesoreria.php` (2), `views/tarifas.php` (2), `views/plantillas.php` (2), `views/certificaciones.php` (1), `views/prl.php` (2), `views/banco_precios.php` (3), `views/proveedor_detalle.php` (1), `views/ausencias.php` (1), `views/proveedores.php` (1), `views/facturas_proveedor.php` (1), `views/clientes.php` (1), `views/trabajadores.php` (1), `views/catalogo.php` (3), `views/partes.php` (1) y `views/pedidos.php` (1). Siguen legacy, entre otras, `fichajes`, `pipeline`, `costes_mo`, `postventa`, `garantias` y `preventas`; no usan `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).
- `views/trabajador_detalle.php`: CoreKpiCard para las cuatro métricas; estados de dominio conservan `go_badge()` y los botones de borrado usan CoreButton con nombre accesible. Superficies e iconos consumen tokens Theme V2 en vez de colores físicos.
- `views/cliente_detalle.php`: CoreKpiCard enlazables conserva HTMX/push URL; actividad e incidencias usan tonos semánticos, progreso usa el rol Theme V2 y copia del código de portal delega en `CorePines.copyText()`.
- `views/tarifas.php`: CoreKpiCard muestra métricas sin color decorativo; variaciones conservan el umbral de alerta >5% con tonos Theme V2. Los formularios de tarifa/material usan CorePines Modal, campos/botones oficiales y errores semánticos, manteniendo su payload y refresco HTMX.
- `views/plantillas.php`: la selección maestro-detalle usa `ui_selectable`/`aria-current`; los modelos Alpine pertenecen a cada root CorePines para sobrevivir al portal, sin booleanos de visibilidad duplicados.
- `views/certificaciones.php`: KPI Core, progreso accesible limitado a 0–100, tokens Theme V2 y formulario CorePines; la rama facturada sigue bloqueando edición/borrado y conserva el PDF.
- `views/prl.php`: KPI semánticos, Theme V2, acciones CoreButton y ambos formularios CorePines; caducidades, filtros, estado derivado y payload permanecen en el dominio.
- `views/proveedor_detalle.php`: cuatro CoreKpiCard neutrales, pestañas CorePines, valoración CorePines Rating renderizada desde servidor, Theme V2 y modal CorePines; se conserva la navegación HTMX, `prov_save`, payload y semántica de tarifas/facturas.
- `views/ausencias.php`: KPI Core neutrales, botones y controles de fila por primitive, calendario Theme V2, modal CorePines y acciones mostradas según permiso. Alta (`aus_create`) exige `crear`; actualización (`aus_save`) exige `editar`; ambas comparten persistencia y conservan los campos y el flujo POST.
- `views/config.php`: las tres subpestañas conservan rutas y navegación HTMX; los formularios sólo son editables con `obras_config.gestionar`. Los controles se deshabilitan para sólo lectura y el preview PDF conserva sus colores documentales intencionales.
- `views/partes.php`: modal CorePines, acciones CoreButton y superficies Theme V2; refleja los guards `editar`, `eliminar` y `exportar`, con payload mínimo y `JSON_HEX_*`. Render SQLite contractual: vista 26 → 0, sin cambios de rutas, estados, sync idempotente ni HTMX.
- `views/pedidos.php`: alta CorePines, CoreButton y Theme V2; la UI refleja `editar`, `eliminar` y `exportar`, el número se serializa con `JSON_HEX_*` y la búsqueda usa sólo primitives. Render SQLite contractual: vista 25 → 0, se preservan estado de compra, costes al recibir, acciones y HTMX.
- `views/proveedores.php`: CoreKpiCard, CorePines Rating y modal CorePines sustituyen KPI/estrellas/overlay manuales; CoreButton y Theme V2 normalizan la tabla y sus acciones. Se conservan filtros, puntuaciones 0–5, campos, `prov_*` y el transporte HTMX; el nombre de borrado viaja como literal JSON seguro.
- `views/facturas_proveedor.php`: CoreKpiCard compartido, CoreButton, Theme V2 y CorePines Modal sustituyen la piel manual; números de factura se serializan con `JSON_HEX_*` en los handlers. Los controles de alta, edición/pago, borrado y exportación reflejan los permisos declarados; el guard del servidor sigue siendo la autoridad. Prueba SQLite preserva campos, filtros, estados, pagos, costes y transporte HTMX.
- `views/clientes.php`: CoreKpiCard compartido, CoreButton, Theme V2 y CorePines Modal normalizan la lista y el formulario; filtro Alpine conserva checkboxes nativos, estados accesibles y cierre Escape. Alta/edición, eliminación, export y reactivación reflejan los permisos de sus guards. Los argumentos con nombres de cliente usan `JSON_HEX_*`. Queda anotado el desajuste pendiente: `cliente_save` usa permiso `editar` tanto para alta como edición, aunque la vista declare `crear` por separado.
- `views/trabajadores.php`: CoreButton/Theme V2 y modal CorePines; edición, borrado, exportación y bulk siguen permisos efectivos. El handler de edición limita y serializa sus datos con `JSON_HEX_*`; el nombre para confirmar borrado se escapa. `trab_save` requiere `editar` al crear aunque el permiso de la vista incluya `crear`; queda documentado sin cambio de ruta/manifest.
- `views/catalogo.php`: tabla/callout usan Theme V2 y sus modales de partida, CSV y categorías usan CorePines. Estado Alpine queda en el root portalizado; visibilidad sigue `editar`, `eliminar`, `importar`, `exportar`. Códigos/etiquetas se serializan seguros; los colores guardados por categoría siguen siendo datos de dominio. `cat_save` exige `editar` también para alta, pese al permiso de vista `crear`.
- `views/facturas.php`: tabla y acciones usan Theme V2/CoreButton, reflejan los permisos efectivos y serializan de forma segura los números de factura que pasan a JavaScript; se conservan filtros, cobros/pagos, costes, rectificaciones y HTMX. `fac_save` aún requiere `editar` al crear aunque la vista declare `crear`; la UI refleja el guard actual, pendiente de decisión contractual.
- `includes/ui.php`: los 22 consumidores de `go_kpis()` delegan ahora en `CoreKpiCard`; `color` e `icon` se aceptan por compatibilidad pero no pintan métricas. Tabs, paginación, filtros y errores usan primitives/tokens core, y `goConfirm()` monta CorePines con contenido DOM seguro. `goIcons()` queda como alias de `CoreIcons.mount()` y el runtime del módulo no duplica el listener core de `htmx:responseError`.

El helper `go_input_cls($errors, $key, $variant = 'text')` conserva el estado
`go-invalid` y delega la caja en `ui_field_classes($variant, 'sm')`. La variante
debe coincidir con el elemento: `text` para controles de una línea, `select`
para listas y `textarea` para áreas. `obras_config?tab=marca` ya declara
`textarea` en sus dos áreas; las superficies visibles de configuración ya usan
Theme V2 y sus acciones `gestionar` quedan reflejadas también en la interfaz.
El resto de llamadas heredadas se está clasificando vista a vista antes de
migrarse.

Contrato focal del adaptador: `php modules/crm_gestion_obras/tools/ui_field_contract_test.php`.

**Estado actual medido 2026-09-23:** el ratchet conserva la línea histórica bajo
`gestion_obras` (2666 hallazgos; 417 campos, 88 botones, 66 insignias, 6 estados
seleccionados y 2089 tonos de paleta), pero `crm_gestion_obras` se evalúa como
paquete nuevo y aún no tiene baseline. No se copia ni eleva esa línea. Auditoría
actual: 1004 desvíos (0 campos, 0 botones, 38 insignias, 0 estados
seleccionados y 966 paletas). `views/pipeline.php` pasa de 57 a 15 hallazgos:
la piel genérica consume Theme V2/primitivas oficiales y conserva la paleta
configurable de color de cada etapa como dato de dominio. No se cambian el
drag-and-drop ni sus acciones. `pipeline_render_contract_test.php` verifica el
render con SQLite in-memory y los contratos de formulario. `views/presupuesto_form.php` queda en 0 tras
normalizar botones, superficies y tonos semánticos. Las 105 llamadas a
`go_input_cls()` reconocidas
delegan en la primitiva anotada. `go_export_menu()` y los formularios de
Ausencias, Banco de precios, Catálogo, Certificaciones, Comparador, Fichajes,
Facturas, Finanzas, Pedidos, Pipeline, Preventas, Presupuestos, Proyecto, PRL,
Tarifas, Tesorería, ficha de trabajador, Postventa, Garantías, Paneles IA,
Clientes y listados/detalles ya usan variantes oficiales en los lotes verificados;
los uploads montan `CoreFilePond` sin estilos redundantes en el input fuente
oculto.
`views/presupuesto_detalle.php` delega sus seis acciones de cabecera en
`ui_button_classes()`/`go_btn()`, su piel en Theme V2 y sus cuatro overlays en
CorePines. Los nodos de modal mantienen `x-data` propio para conservar el stack
Alpine tras el portal; test contractual y render en memoria:
`php modules/crm_gestion_obras/tools/presupuesto_detalle_uix_contract_test.php`
y `php modules/crm_gestion_obras/tools/presupuesto_detalle_render_contract_test.php`.
`views/pedido_detalle.php` usa Theme V2, botones/campos/badges del core y un
modal CorePines para editar líneas. El contrato estático y el render aislado
verifican foco, formulario, acciones y fallback PDF; no cambia la lógica de
transición, permisos ni rutas.
**Actualización 2026-09-24:** `views/trabajador_detalle.php` queda sin detecciones
de paleta: sus cuatro KPI componen CoreKpiCard neutral y las acciones destructivas
CoreButton. `tools/trabajador_detalle_uix_contract_test.php` renderiza sus cuatro
pestañas en SQLite in-memory y verifica datos, feedback accesible, manifest y
acciones POST. El módulo baja de 1004 a 952 detecciones, sin rebaseline.
**Actualización 2026-09-24:** `views/tesoreria.php` adopta CoreKpiCard y dos
modales CorePines; importe neto futuro expresa éxito/déficit semánticamente,
mientras cobros, pagos e importes de fila permanecen neutrales con su signo
visible. La serie de cash-flow sigue en `CRMECharts`, diferenciando real y
previsto por color de serie. El render SQLite y el runtime CorePines verifican
formularios, foco, cierre, filtros y permisos. Vista 51 → 0; módulo 952 → 901,
sin rebaseline.
**Actualización 2026-09-24:** `views/cliente_detalle.php` adopta cuatro KPI
CoreKpiCard enlazables con target/push URL existentes, estado de inactividad y
tipos del timeline semánticos, CorePines Copy y progreso Theme V2 accesible.
Render SQLite cubre cinco pestañas, estado activo/inactivo, datos, formulario,
payloads, rutas y manifest. La vista baja de 50 a 0; módulo 901 → 851, sin
rebaseline.
**Actualización 2026-09-24:** `views/tarifas.php` adopta CoreKpiCard, tonos
semánticos para variaciones/preferido y dos diálogos CorePines. El render SQLite
protege tarifas, materiales, variaciones y contratos de acción/permisos; filtros,
payloads y HTMX permanecen. Vista 50 → 0; módulo 851 → 801, sin rebaseline.
**Actualización 2026-09-24:** `views/plantillas.php` usa la primitive de
selección `row` para el maestro y migra los formularios de plantilla/partida a
CorePines Modal con estado Alpine local, foco, Escape/cierre y markup accesible.
Render SQLite verifica selección, capítulos, partidas, parcial, payload y
permisos. Vista 39 → 0; módulo 801 → 762, sin rebaseline.
**Actualización 2026-09-24:** `views/certificaciones.php` adopta CoreKpiCard,
Theme V2, CoreButton y un formulario CorePines accesible. El progreso declara
`progressbar` y limita sólo la presentación al rango 0–100; se conservan los
estados de dominio y la prohibición de mutar certificaciones facturadas. Render
SQLite verifica filtros, acciones por estado, datos, factura, PDF, payload,
parcial y manifest. Vista 35 → 0; módulo 762 → 727, sin rebaseline.
**Actualización 2026-09-24:** `views/prl.php` adopta CoreKpiCard con tonos
semánticos para formación vigente/por caducar/caducada, Theme V2, CoreButton y
dos roots CorePines Modal. El test SQLite verifica lista, filtros, formularios,
campos/fechas, lifecycle, acciones y permisos del manifest. Vista 35 → 0;
módulo 727 → 692, sin rebaseline.
`views/ia_paneles.php` normaliza superficies y estados en las cuatro pestañas y
el comparador: riesgo, desviación, tendencias y progreso consumen roles Theme
V2; las acciones usan botones oficiales. Los colores de series ECharts quedan
como excepción de visualización. El render in-memory cubre las cuatro pestañas y
el comparador; la vista pasa de 62 hallazgos estrictos a 0.
En `views/pipeline.php`, tarjetas, columnas, tabla, feedback, diálogos y botones
usan primitivas/Theme V2; el overlay local de oportunidad ganada recibe los
botones oficiales. Se mantienen las 15 opciones cromáticas de etapas, el
arrastrar/soltar, acciones, payloads y navegación. La vista queda solo con esas
15 excepciones de color configurado; render aislado:
`php modules/crm_gestion_obras/tools/pipeline_render_contract_test.php`.
Las 46 insignias incluyen estados/colores de dominio. En `views/proyecto_detalle.php`
quedan 15 detecciones de paleta: colores funcionales de hitos, vencimientos,
progreso, pago, evaluación y advertencias. Los dos overlays consumen CorePines;
los iconos y enlaces decorativos usan tokens de tema. No regrabar la línea
histórica.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/portal.php`, `public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`go_btn`, `go_input_cls`, `go_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- `hooks/dashboard_hook.php` devuelve ahora el callable que exige el core (`(array $stats, array $activeWidgetIds, array $widgetCatalog): void`) con anclaje `dashboard_widgets`, como la referencia `modulo-prueba`; si el widget `obras_kpis` ya está activo por su mount no se repite.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 339 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **336** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php crm_gestion_obras`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php crm_gestion_obras`.
