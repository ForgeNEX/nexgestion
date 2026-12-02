# gestion_prospectos_clientes — Guía técnica del módulo

Módulo NEXGestión para captación, clasificación y conversión de prospectos
con Kanban, seguimiento por etapas, campañas y promoción a clientes.

> **Estado:** v0.1.0 (Fase 1 entregada). Esqueleto completo navegable + CRUD
> de prospectos, clientes, sectores/subsectores, etapas Kanban y Seguimiento,
> plantillas, campos personalizados, reglas y settings. Drag&drop de Kanban
> activo. Importación CSV con vista previa de duplicados. Mapa Leaflet activo.

## Estructura del módulo

```
sistema_seguimientos/
├── manifest.json
├── README.md
├── PROMPT_IA.md
├── views/
│   ├── _helpers.php            # Bootstrap de schema + helpers compartidos
│   ├── dashboard.php           # KPIs + Apache ECharts + bloque IA opcional
│   ├── prospects.php           # Lista agrupada por sector + filtros
│   ├── _prospect_form.php      # Alta/edición con Enter-to-next
│   ├── _prospect_import.php    # Asistente importación
│   ├── _prospect_map.php       # Vista Leaflet
│   ├── kanban.php              # Tablero con drag&drop nativo
│   ├── followup.php            # Etapas de seguimiento + segmentos
│   ├── clients.php             # Cartera oficial (tabla)
│   └── config.php              # Tabs internos (sectores, tags, etapas, IA…)
├── actions/                    # 30+ acciones HTMX-safe
│   ├── _common.php             # Utilidades (validación email, normalize phone)
│   ├── prospect_create.php · prospect_update.php · prospect_delete.php
│   ├── prospect_move.php · prospect_bulk.php · prospect_history.php
│   ├── prospect_import_preview.php · prospect_import_commit.php (stub)
│   ├── prospect_export.php · prospect_template_csv.php · prospect_map_data.php
│   ├── sector_save.php · sector_delete.php
│   ├── tag_save.php   · tag_delete.php
│   ├── kanban_stage_save.php · kanban_stage_delete.php · kanban_move.php
│   ├── kanban_note.php · kanban_date.php · kanban_delete_stageless.php
│   ├── followup_stage_save.php · followup_stage_delete.php · followup_move.php
│   ├── segment_save.php · segment_delete.php · segment_feed.php
│   ├── client_create.php · client_update.php · client_delete.php · client_export.php
│   ├── template_save.php · template_delete.php
│   ├── custom_field_save.php · custom_field_delete.php
│   ├── rule_save.php · rule_delete.php · settings_save.php
│   ├── ai_summary.php · ai_classify.php · ai_draft_message.php
│   └── ping.php
├── mounts/
│   ├── sidebar_link.php        # Enlace al panel desde sidebar del shell
│   ├── dashboard_widget.php    # KPI compacto en dashboard del CRM
│   ├── config_button.php       # Botón en admin.settings.modules
│   └── client_panel.php        # Bloque "origen prospecto" en ficha cliente
├── hooks/
│   ├── ai_prospect_block.php   # Hook ai.context.prospect (contexto para IA)
│   └── dashboard_hook.php      # Hook dashboard_widgets
├── public/
│   └── capture.php             # Endpoint público leads/captura (form externo)
└── db/
    ├── install.mysql.sql · install.sqlite.sql
    └── uninstall.mysql.sql · uninstall.sqlite.sql
```

## Convenciones técnicas

- **Slug del módulo:** `gestion_prospectos_clientes`. Prefijo de tablas: `mod_gpc_`.
- **Vistas:** `gpc_dashboard`, `gpc_prospects`, `gpc_kanban`, `gpc_followup`,
  `gpc_clients`, `gpc_config`. Router: `router.php?view=<id>`.
- **Acciones:** `router.php?view=<id>&action=<id>`. Devuelven `['ok'=>bool,'error'|'message'=>string]`
  para que el router las trate como flash y re-renderice la vista (HTMX-safe).
  Los exports y endpoints JSON cierran con `exit` y `Content-Type` propio.
- **Encapsulado visual:** todo el HTML va dentro de
  `<div data-module-root="gestion_prospectos_clientes">`. Sin CSS global.
- **Formularios:** clase `gpc-form`. El listener global de `router.php`
  (registrado tanto para `di-form` como `gpc-form`) hace:
  - Enter en input/select → avanza al siguiente campo.
  - Enter en el último campo → submit.
  - Ctrl+Enter en textarea → submit (Enter normal mantiene salto de línea).
- **Kanban:** `kanban_delete_stageless` es una acción POST declarada y protegida
  por `gpc_kanban.eliminar`; las vistas no ejecutan DML directamente.
- **Campañas:** la lista y ficha usan CoreForm/CoreSelect/CoreButton,
  CoreBadge, CoreKpiCard y la rampa oficial de ECharts. Crear, editar,
  eliminar y despachar mutaciones sólo se muestran con el permiso de acción
  correspondiente; manifiesto, payloads y swaps HTMX se conservan.
- **Cartera:** `views/clients.php` asocia etiquetas, usa variantes CoreForm,
  CoreSelect, CoreSelectable/CoreButton y CoreBadge. Alta, edición, borrado y
  exportación se limitan a los permisos de sus acciones declaradas.
- **Importador CSV/Sheets:** `_prospect_import.php` usa CoreFilePond y CoreForm;
  el límite visual sigue `upload_max_filesize`/`post_max_size`. El caller sólo
  publica `mode=import` con `gpc_prospects.importar`; el progreso sigue local.
- **Stack UI:** Tailwind, Alpine, HTMX, Lucide, Apache ECharts (`data-crm-chart="echarts"`),
  Leaflet (mapa), AutoAnimate (`data-auto-animate="1"`), Motion (`data-motion-pop`,
  `data-motion-reveal`), Confetti (`crm:celebrate`). Todo del shell, sin CDN nuevos.

## Modelo de datos (resumen)

| Tabla                       | Propósito                                                       |
| --------------------------- | --------------------------------------------------------------- |
| `mod_gpc_sectors`           | Sectores y subsectores (parent_id = NULL para sector raíz).      |
| `mod_gpc_tags`              | Etiquetas con color por prospecto.                              |
| `mod_gpc_kanban_stages`     | Etapas (globales o por sector) del tablero.                     |
| `mod_gpc_followup_stages`   | Etapas de la sección Seguimiento.                               |
| `mod_gpc_prospects`         | Fila principal del prospecto. `section` define dónde está:      |
|                             | `PROSPECTS · KANBAN · FOLLOWUP · CLIENTS · DISCARDED`.          |
| `mod_gpc_prospect_tags`     | N‑M con tags.                                                   |
| `mod_gpc_custom_fields`     | Campos extra configurables desde UI.                            |
| `mod_gpc_custom_values`     | Valores por prospecto.                                          |
| `mod_gpc_history`           | Timeline: created, section_changed, stage_changed, note, etc.  |
| `mod_gpc_templates`         | Plantillas WhatsApp / Email / guion de llamada.                 |
| `mod_gpc_clients`           | Cartera. Se materializa al mover prospecto a CLIENTS.           |
| `mod_gpc_segments`          | Filtros guardados para enviar a Email Campaigns.                |
| `mod_gpc_rules`             | Reglas de automatización (`conditions_json`, `actions_json`).   |
| `mod_gpc_notifications`     | Buzón propio del módulo (campana CRM + WhatsApp configurable).  |
| `mod_gpc_settings`          | Clave/valor: prefijo telefónico, flags IA, endpoint WhatsApp…   |

## Endpoints públicos

| Alias canónico    | Archivo                | Tipo  |
| ----------------- | ---------------------- | ----- |
| `leads/captura`   | `public/capture.php`   | HTML  |

## Capa IA (apagada por defecto)

Cada función se enciende individualmente en Configuración → IA:

- `ai_classify_enabled` — clasificación por sector en la importación.
- `ai_draft_enabled` — redacción del primer contacto (WhatsApp/Email).
- `ai_summary_enabled` — resumen narrativo del periodo en Dashboard.
- `ai_enrichment_enabled` — completar datos desde web/nombre.
- `ai_best_channel_enabled` — mejor hora/canal por prospecto.

En esta fase los stubs son heurísticos y deterministas; al conectar un
proveedor (Anthropic / OpenAI / Gemini) las funciones reemplazan la
heurística sin tocar la UI.

## Checklist de pruebas mínimas

1. Activar el módulo → aparece en sidebar.
2. Crear un sector y un subsector en Configuración → Sectores.
3. Crear un prospecto manualmente: comprobar que aparece agrupado por sector.
4. Mover el prospecto a Kanban → confirmar entrada de historial y que la
   tarjeta cae en la primera etapa.
5. Arrastrar la tarjeta a otra etapa → log + persistencia.
6. Mover a Seguimiento y luego a Clientes → confirmar que se materializa
   en `mod_gpc_clients`.
7. Importar el CSV de plantilla → vista previa con duplicados marcados.
8. Probar formularios con Enter → debe pasar al siguiente campo.

## Pendiente (fases siguientes)

- **F2:** commit definitivo del import con dedupe interactivo + geocodificación.
- **F3:** modal de templates WhatsApp/email pre-rellenadas desde Kanban.
- **F4:** segmentos avanzados con builder visual + envío a Email Campaigns.
- **F5:** motor de reglas en cron + notificaciones reales a campana / WhatsApp.
- **F6:** integración con proveedor IA real.

## Validación

- `php -l views/*.php actions/*.php mounts/*.php hooks/*.php public/*.php`
- Cargar las 6 vistas en preview y comprobar ausencia de warnings.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 144 controles de vistas y kits compartidos (migración del 2026-09-11); `views/config.php`, `dashboard.php`, `prospects.php`, `_prospect_import.php`, `clients.php`, `campaigns.php`, `kanban.php`, `followup.php`, `forecast.php`, `_prospect_detail.php`, `_prospect_import_review.php`, `_prospect_form.php` y renderers de `views/_helpers.php` consumen primitivas de campos, elecciones, acciones, insignias, estados y KPI. El resto del módulo se normaliza por vistas bajo el trinquete, sin rebaseline.
- Selectores: adopted en `views/config.php`, `prospects.php`, `clients.php`, `campaigns.php`, `kanban.php`, `_prospect_import_review.php` y `_prospect_form.php` con `data-core-select`; los catálogos dependientes actualizan opciones vía `CoreSelect.setOptions()` y sincronizan wrappers tras cambios programáticos.
- Uploads: `views/_prospect_import.php` usa CoreFilePond con `storeAsFile` y multipart; subida CSV, fuentes URL y progreso mantienen sus contratos actuales.
- Overlays y confirmaciones: `CorePines` Modal/Toast adopted en `prospects.php`, `kanban.php` y formulario; `nxConfirm()` conserva su fallback accesible invocado por vistas del módulo. No se usa `window.confirm()`.
- Estados e insignias: adopted en listado, Kanban, seguimiento, ficha y renderers compartidos con tonos Theme V2 y geometría local conservada donde ya existe. Los tonos de SLA/lead/ticket delegan en el core; `gpc_color_palette()` sigue siendo dato de dominio para etapas y etiquetas.
- Colecciones: CoreList queda `compatible` con las listas existentes agrupadas por sector/subsector y por etapa Kanban; no se fuerzan tabla plana, paginación o búsqueda que cambiarían el flujo de dominio.
- Excepciones: gráficas (ECharts vía `CRMECharts`), mapas Leaflet (`CRMAssetLoader.load('geo')`), Tabulator, editor rico y arrastrar/soltar como interacción de dominio. Kanban y Seguimiento montan drag/drop en la raíz idempotente del fragmento y entregan mutaciones a formularios HTMX con rutas declaradas; no instalan listeners globales ni reconstruyen `#main-content`. `public/*.php` y acciones HTML standalone (`prospect_present`, `prospects_pdf`) son documentos propios fuera del shell staff. Las clases de sus CSS embebidos se emiten desde un mapeo finito (`gpc_lead_score_output_class()`), nunca concatenadas desde datos.
- `views/forecast.php` (2026-09-24): las cuatro métricas usan CoreKpiCard neutral; la acción de snapshot usa CoreButton. Se mantienen cálculo/formato, permiso `gpc_forecast.ver`, POST, `#main-content`/`innerHTML` y paletas de series ECharts. La prueba focal renderiza con SQLite `:memory:`; la auditoría del módulo baja 36 → 29, sin rebaseline.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **6 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/prospects.php`, `views/_prospect_form.php`, `views/kanban.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 144 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **157** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gestion_prospectos_clientes`.

## Corrección de rutas de recuperación (2026-09-24)

Las acciones de recuperación se declaran por par exacto `view + action`, como
las despacha el router core. El dashboard usa sus acciones con permiso
`gpc_dashboard.ver`; la pestaña General usa aliases únicos con
`gpc_config.gestionar`, que apuntan a los mismos handlers. La recuperación de
archivo acepta ambos permisos en su guard local y el dispatcher/guard común
siguen exigiendo el permiso declarado para la ruta solicitada. El contrato
`tools/config_uix_contract_test.php` comprueba esos pares y renderiza los 17
tabs con SQLite en memoria, sin depender de la base preview. También verifica
que el popup del dashboard invoque las acciones JSON `prospect_reply` y
`prospect_services` de `gpc_prospects` con permiso `editar`.

`tools/prospect_detail_uix_contract_test.php` protege nombres/cantidad de
campos, pares vista/acción, edición Alpine de contactos y render de detalle,
errores, fechas, timeline, tickets y presupuesto con SQLite en memoria. La
auditoría focal de `views/_prospect_detail.php` no registra hallazgos UIX;
los colores hexadecimales de tags siguen siendo datos configurables del
dominio.

`tools/shared_helpers_uix_contract_test.php` renderiza cabecera, campana,
búsqueda, timeline y modal en SQLite `:memory:`; verifica primitivas, eventos
Alpine con lifecycle, acciones del manifiesto y refresco de CoreSelect después
de regenerar opciones. Los listeners de búsqueda/timeline/plantillas usan
`@...window` y no se registran manualmente sobre `window` en cada fragmento.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gestion_prospectos_clientes`.

## Continuación 2026-09-24 — formulario de prospecto UIX

- `_prospect_form.php` adopta CoreForm/CoreChoice/CoreSelect/CoreButton y CorePines Modal para etiquetas e IA; el subsector dependiente usa `CoreSelect.setOptions()` y crea opciones con `textContent`.
- El estado Alpine de etiquetas vive en la propia raíz modal porque CorePines la porta a `body`. Los chips e inputs ocultos se sincronizan preservando `tag_ids[]`; endpoints, payloads, permisos, campos, acciones y swaps HTMX no cambian. Se elimina el listener global de teclado del modal IA.
- Test focal de creación/edición con SQLite `:memory:`, pruebas UIX vecinas, auditor JS/Alpine, runtimes CoreSelect/CorePines/HTMX y `git diff --check` pasan. La vista no registra hallazgos UIX; censo del módulo 232, sin rebaseline. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: leer callers, contratos y prueba de `views/prospects.php` (8 campos, 5 botones y 2 insignias en el censo), clasificar filtros/listado y navegación antes de editar. Excluir `modules_lab/` y `docker/`.

## Continuación 2026-09-24 — listado de prospectos UIX/lifecycle

- `views/prospects.php` usa CoreForm/CoreSelect en filtros, CoreChoice/CoreButton en controles/acciones y tonos Theme V2 para score, SLA, status y avisos. La colección agrupada por sector/subsector se conserva como diseño de dominio: CoreList queda `compatible`, sin conversión forzada a tabla.
- La respuesta usa Modal/Toast CorePines; el modal ya no acumula un listener Escape por swap. El toast de asignación usa CorePines. El borrado masivo mantiene `op=delete`, `ids[]`, route y swap HTMX, mediante formulario en vez de asignar manualmente `#main-content.innerHTML`.
- Test de contrato/render SQLite, tests vecinos, PHP lint, guard JS/Alpine, runtime CorePines Modal, test contractual del modal y diff-check pasan. Auditoría del módulo: 217 → 188, sin rebaseline. Falta smoke autenticado/visual; los popovers de mover/asignar y algunos tonos de la vista quedan bajo el trinquete.
- Siguiente paso exacto: auditar `views/kanban.php` (principal deuda visual restante) con su test y contrato de drag/drop antes de tocar eventos o layout. Excluir `modules_lab/` y `docker/`.


## Continuación 2026-09-24 — Kanban UIX/lifecycle

- `views/kanban.php` adopta CoreForm/CoreSelect, CoreButton, CoreSelectable y CoreBadge/States Theme V2. La tabla por etapa permanece compatible con CoreList, y los colores configurables de etapas conservan su semántica de dominio.
- Drag/drop queda en la raíz del fragmento, idempotente, con formulario `hx-post` a `kanban_move`, conservando `id`/`kanban_stage_id` y el target/swap; desaparece la reconstrucción manual del shell. Modal/Toast de respuesta delegan en CorePines; Escape deja de registrarse por swap; acordeón de etapas recibe botón y ARIA.
- Test de render SQLite `:memory:`, guarda JS/Alpine, runtime CorePines Modal/HTMX y diff-check pasan. Auditoría del módulo: 188 → 143 sin rebaseline; Kanban: 43 detecciones UIX iniciales → 0.
- Bloqueo de autorización detectado y no modificado: `delete_stageless` muta datos mediante POST a la propia vista `gpc_kanban`, cuya entrada declara `ver`; no existe acción equivalente en el manifiesto. Para formalizarla sin adivinar hace falta decidir entre añadir `gpc_kanban.eliminar` + acción declarada o autorizar `gpc_kanban.gestionar`.

## Continuación 2026-09-24 — Historial remoto UIX

- `actions/prospect_history.php` usa badges/acento Theme V2, CoreForm/CoreButton para responder notas y muestra el formulario sólo con `gpc_prospects.editar`; conserva JSON/HTML, nombres de campos, IDs y acción declarada.
- Frontera pendiente de lifecycle: `gpc_render_timeline_drawer()` inserta esta respuesta con `target.innerHTML` sin procesarla con HTMX. Aunque la respuesta incluye un formulario HTMX a `#main-content`, procesarlo activaría un POST cuyo URL no especifica modo/ID de vista y el fallback actual puede sustituir el shell con la lista. No se cambia URL, target ni procesamiento hasta definir explícitamente la respuesta/ruta correcta.
- `tools/prospect_history_uix_contract_test.php` protege respuesta y caller. Smoke autenticado pendiente; no reintroducir `htmx.process(target)` como parche local.

## Continuación 2026-09-24 — Seguimiento UIX/lifecycle

- `views/followup.php` usa CoreButton/CoreSelectable/CoreBadge y tonos Theme V2; la paleta configurable de las etapas continúa siendo dato de dominio. La conversión/reactivación sólo se muestra con `gpc_prospects.editar`, que es el permiso del handler `prospect_move`.
- El drag/drop monta listeners idempotentes en `data-gpc-followup-root` y envía `id`/`followup_stage_id` al `followup_move` declarado mediante un formulario HTMX a `#main-content`. Se conserva acción, target y swap; se retiran listeners globales y el refresco manual de `innerHTML`.
- `tools/followup_uix_contract_test.php` y `tests/sistema_seguimientos_followup_runtime_test.js` validan render SQLite, permiso, manifiesto/payload y dos montajes consecutivos. PHP lint, guarda JS/Alpine y `git diff --check` pasan; la vista queda en cero hallazgos estrictos. Smoke autenticado/visual pendiente.
- `_prospect_import_review.php` también queda en cero campos estrictos: se retiró `<select>` literal de un comentario JS que el auditor confundía con markup; su test focal fija la regresión sin cambiar comportamiento.
- Siguiente paso exacto: revisar el censo de `_helpers.php` contra `shared_helpers_uix_contract_test.php`, separando shims de preview y metadatos de dominio de HTML de insignias realmente emitido antes de tocar helpers compartidos. Mantener intactos `modules_lab/` y `docker/`.
