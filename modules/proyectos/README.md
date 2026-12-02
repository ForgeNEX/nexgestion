# Proyectos · Gestión de proyectos de clientes

Módulo NEXGESTION para gestionar proyectos de clientes en **dos niveles conectados**:
una **Hoja de Ruta (Roadmap)** de alto nivel (objetivo, iniciativas/andariveles,
entregas e hitos sobre una línea temporal) y un **Cronograma / Plan** detallado
con tareas asignables, dependencias, responsables y fechas. Incluye registro de
riesgos, revisiones de estado, control interno de horas y presupuesto, sección de
Equipo con distribución de carga, plantillas reutilizables y una capa de IA que
genera automáticamente el roadmap y el cronograma a partir de una descripción en
lenguaje natural y estima la duración de desarrollo.

- **slug**: `proyectos` · **prefijo vistas**: `proyectos_` · **prefijo tablas**: `pj_`
- **UI**: 100% español, formatos es-ES (fechas DD/MM/YYYY, horas `12,5 h`).
- **BD**: SQLite (preview) y MySQL (producción). Todo el SQL de fechas es portable
  (helpers `pj_sql_*`), según las reglas aprendidas en otros módulos NEXGESTION.

## Mapa de archivos

```
proyectos/
├── manifest.json            9 vistas · 57 acciones · 6 mounts · 2 hooks IA · 1 público
├── BUILD_SPEC.md            Contrato de generación (spec por vista, API, jobs, seed)
├── README.md · CHANGELOG.md · BITACORA.md
├── includes/
│   ├── helpers.php          Formatos, catálogos, portabilidad SQL, integraciones core
│   ├── permissions.php      pj_require / pj_can (stub que delega en el core)
│   ├── ui.php               Componentes pj_* (header, kpis, tabs, badges, barras…)
│   ├── export.php           CSV/XLS/PDF + periodos
│   ├── plan.php             Motor: camino crítico, replan cascada, carga equipo, salud, baseline
│   ├── ai.php               Generador de plan (heurístico + LLM), iterar NL, resumen, chat
│   └── jobs.php             pj_run_daily_jobs (recordatorios, salud, revisiones)
├── views/                   dashboard, roadmap, proyecto_form, detalle, cronograma,
│                            equipo, plantillas, ia_generador, config
├── actions/                 57 acciones staff (todas tras _guard.php)
├── mounts/                  sidebar, dashboard_widget, reports_catalog, config_button, client_panel, calendar_provider
├── hooks/                   ai_customer_block, ai_ticket_block
├── public/                  status.php (JSON de salud, autocontenido)
├── db/                      install/uninstall (sqlite + mysql) · seed.preview.php
└── tools/                   render_view.php (harness CLI de render aislado por proceso)
```

## Informes del Centro de Informes

El mount `reports.catalog` publica tres informes en la familia Proyectos:

- **Carga del equipo**: resumen de tareas y horas asignadas/registradas por persona.
- **Proyectos por fase**: una fila por proyecto activo con cliente, fase, salud, responsable, avance y fechas.
- **Horas registradas**: una fila por registro del timesheet con proyecto, tarea, persona, horas, origen y nota.

Todos admiten rango temporal, búsqueda, paginación y exportación CSV/XLSX/PDF.
Los gráficos son agregados para lectura rápida, mientras que las tablas y
exportaciones conservan el dato operativo y enlazan al detalle del proyecto.

## Modelo de datos (tablas `pj_`)

`pj_proyectos` (cabecera: cliente, objetivo, fase, salud, responsable, decisor,
fechas, presupuesto, cadencia de revisión, baseline activa) → `pj_iniciativas`
(andariveles del roadmap: nombre, color, responsable) → `pj_listas` → `pj_tareas`
(subtareas por `parent_id`; asignado, seguidores JSON, estado, prioridad, fechas,
horas estimadas/reales, % avance) con `pj_dependencias` (grafo, validación de
ciclos). Además: `pj_hitos` (entregas e hitos), `pj_documentos` (vínculo a
`core_media`), `pj_riesgos` (nivel = probabilidad × impacto), `pj_revisiones`
(actas y decisiones), `pj_horas` (timesheet interno), `pj_baselines` (snapshot
del plan), `pj_plantillas` y `pj_ia_drafts` (estructura JSON con offsets de días),
`pj_ticket_links`, `pj_notas`, `pj_auditoria`, `pj_notificaciones`, `pj_settings`.

**Clientes** = tabla core `clients` (selector/búsqueda por nombre).
**Equipo** = tabla core `users` (avatares e iniciales).

## Permisos (matriz view.permiso)

Cada vista declara `permissions` en el manifest y cada acción su `permission`
granular (`ver`, `crear`, `editar`, `eliminar`, `gestionar`). El módulo **no
implementa roles ni seguridad propios**: los provee el core. Las vistas llaman
`pj_require('ver')` y las acciones pasan por `actions/_guard.php`
(`proyectos_action_bootstrap`), que valida método HTTP, Same-Origin en mutaciones,
usuario autenticado, módulo habilitado, acceso del grupo y permiso del manifest.
En el preview standalone (sin core) el guard **degrada a modo preview** (solo
valida método), igual que `email_studio`.

## Integraciones con otros módulos del CRM

Estas integraciones **conectan** con módulos existentes del sistema; Proyectos no
los reimplementa. Se resuelven por **detección de la tabla real del core** en
runtime y degradan con honestidad si no está disponible (la UI lo indica).

| Módulo | Cómo se conecta |
|---|---|
| **Clientes** | Cada proyecto se vincula a `client_id`; selector con búsqueda por nombre. Panel `client.profile.panels` muestra los proyectos del cliente en su ficha. |
| **Calendario** | `calendar.providers` proyecta hitos/entregas, revisiones y fechas límite en el rango pedido. Programar revisión o crear proyecto intenta crear evento vía `pj_core_event_create`. |
| **Tareas** | Al asignar/reasignar una tarea se crea una **tarea real del CRM** (`pj_core_task_create`), para que aparezca en el módulo Tareas del responsable. |
| **Tickets** | El detalle lista los tickets del cliente (`pj_core_tickets`) y permite **vincular/desvincular** (`pj_ticket_links`). El hook `ai.context.ticket` aporta el estado del proyecto vinculado. |
| **Medios** | Los documentos de entregas referencian `core_media` (`pj_media_*`); sin ese módulo se admite URL externa. |
| **Notas** | Notas internas por proyecto con timestamp y autor (`pj_notas`). |
| **Facturas** | **Sin conexión, por diseño.** Las horas se guardan solo como registro interno (`pj_horas`) y **nunca** se envían a Facturas. La UI lo advierte. |
| **Notificaciones** | `core_notify()` (si existe) además de `pj_notificaciones`, para avisos accionables. |
| **IA (contexto)** | Hooks `ai.context.customer` y `ai.context.ticket` con bloques de negocio compactos. |

## Automatizaciones (`pj_run_daily_jobs`)

Idempotentes por clave única en `pj_notificaciones`:
- tarea que llega a su fecha límite hoy → recordatorio al asignado + aviso al responsable;
- tarea vencida sin completar → notificación al responsable + aviso en dashboard;
- hito próximo (X días antes, configurable) → aviso al responsable;
- revisión de estado hoy → recordatorio al decisor;
- recálculo de la salud (semáforo) de los proyectos activos;
- reprogramación de la siguiente revisión según la cadencia.
- (el salto de un riesgo a nivel alto lo notifica `riesgo_save` en el momento).

## Funciones de IA

El motor vive en `includes/ai.php`. Usa el LLM del core (`\App\AI\AIEngine`,
DeepSeek) cuando hay API key y saldo; si no, un **planificador heurístico** que
produce siempre un plan válido (la UI indica con honestidad qué motor se usó).

```
Acción: ia_generar (Generador de proyecto con IA — función principal)
Objetivo: crear roadmap + cronograma + estimación desde texto libre
Entrada: descripcion (lenguaje natural), params opcionales
Salida: ok, draft_id, draft (iniciativas, tareas, hitos, estimacion_semanas, avisos, motor)
Efecto: persiste un borrador editable (pj_ia_drafts); NO crea proyecto todavía
Permiso: proyectos_ia.crear

Acción: ia_iterar    → itera el plan en lenguaje natural ("añade una fase de pruebas", "acórtalo a 4 semanas")
Acción: ia_confirmar → vuelca el draft editado como proyecto real con tareas asignables
Acción: ia_plantilla → guarda el draft como plantilla reutilizable
Acción: ia_resumen / ia_chat / ia_prediccion / ia_replan / revision_ia (asistentes sobre datos reales)
```

Otras capacidades IA: resumen de estado en lenguaje natural, detección de tareas
retrasadas o sin responsable, detección de bloqueos y dependencias críticas,
alertas de desajuste plan (baseline) vs ejecutado, borrador automático de acta de
revisión, predicción de fecha de fin según el ritmo real, asistente conversacional
y sugerencia de re-planificación cuando un retraso arrastra dependencias.

## Endpoint público

`router.php?public=proyectos/status` → JSON de salud (versión, nº de vistas/acciones,
tablas instaladas, recuentos). Autocontenido, solo GET, datos agregados no sensibles.

## Validación

```
php -l  en views/ actions/ mounts/ hooks/ includes/ public/
php proyectos/tools/render_view.php <view_id> [k=v ...]   # render aislado por proceso
php scripts/validate_module_manifests.php
php scripts/audit_public_endpoints.php
php scripts/audit_public_aliases.php
```

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 62 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (161 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

**Continuación 2026-09-24 — `views/detalle.php`:** la vista de detalle queda
sin hallazgos estrictos de campos, botones, insignias o paleta tras adoptar
variantes correctas de `ui_field_classes()`, `ui_button_classes()` y
`ui_badge_classes()` y tokens/roles Theme V2. `pj_input_cls()` ahora acepta
explícitamente `text`, `select`, `textarea` y `choice` (por defecto conserva
`text`), y `pj_label()` admite un `for` opcional escapado. No se alteraron rutas,
permisos, nombres de campo, acciones, parámetros, swaps HTMX ni estado Alpine.
El censo del módulo baja de 880 a 601 sin regrabar la baseline. Siguen fuera de
este corte otras vistas, el helper compartido `pj_progress_bar()` /
`pj_semaforo()` y el overlay/modal local de IA; requieren sus propios contratos
y pruebas antes de migrarse.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`, `hooks/ai_ticket_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`pj_btn`, `pj_input_cls`, `pj_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 62 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **161** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php proyectos`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php proyectos`.
