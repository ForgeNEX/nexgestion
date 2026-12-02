# NEX Obras · Seguimientos comerciales (`gob_seguimientos`)

Pipeline comercial de la suite **NEX Obras** (troceo del monolito CORECONS
`gestion_obras`): leads con clasificación IA, kanban de oportunidades con
etapas configurables y flujo de cierre («ganada» → presupuesto/preventa).

## Qué incluye

- **Vista `gobs_pipeline`** — kanban por etapas con drag&drop (fetch JSON a
  `gobs_opp_move`, revierte si falla), toggle kanban/tabla (Alpine), filtros
  por agente/tipo/importe mínimo, KPIs (valor abierto, abiertas, estancadas
  >21 días, ratio de conversión), export CSV/XLS/PDF y modales de
  alta/edición de oportunidad y de etapa.
- **Leads** (9 acciones `gobs_lead_*`) — alta/edición con validación
  (nombre + teléfono o email), scoring IA `gobs_lead_score` (presupuesto,
  canal, tipo, engagement, contacto completo → caliente/templado/frío y
  probabilidad de cierre), cambio de estado, descarte con motivo, acciones en
  bloque, conversión a oportunidad, email IA por temperatura y export.
- **Oportunidades** (7 acciones `gobs_opp_*`) — guardar, mover de etapa,
  ganar/perder/reabrir (perdida exige motivo), tarea de seguimiento (tarea
  real del CRM vía `gob_core_task_create`), presupuesto borrador ligado y
  export.
- **Etapas** (2 acciones `gobs_etapa_*`) — gestión de columnas del kanban
  (color, icono, orden humano 1..N, clave inmutable) con etapas de serie
  Contacto → Visita/Medición → Presupuesto → Negociación → Firma.
- **Job diario** `gobs_run_daily_jobs` — cuellos de botella (>21 días en la
  misma etapa) con aviso al agente; sentinela `gobs_last_daily_run` en
  `gob_settings`.

## Tablas propias (uninstall dropea SOLO estas)

`gob_leads` · `gob_oportunidades` · `gob_etapas`

## Dependencias e integración (degradación garantizada)

- Requiere `crm_core` y `gob_base` (lib compartida `../gob_base/lib.php`).
- **Presupuestos IA** (`gob_presupuestos`): «Crear presupuesto borrador» desde
  una oportunidad ganada. Sin el módulo, el botón se oculta y la acción
  responde con aviso de instalación.
- **Clientes 360°** (`gob_clientes360`): apuntes en el timeline
  `gob_interacciones`. Sin el módulo se omiten sin error (el registro de
  interacciones desde el lead pide instalarlo).
- **Reservas** (`gob_reservas`): botón «Registrar preventa con señal» del
  flujo ganada, oculto si el módulo no está.

Convive con el monolito CORECONS en la misma instalación (tablas `gob_*` vs
`go_*`, índices renombrados, vistas `gobs_*` vs `obras_*`).

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 33 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (21 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 33 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **21** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_seguimientos`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_seguimientos`.
