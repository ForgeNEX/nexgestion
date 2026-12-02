# Google Business · Fichas de Google Business Profile

Módulo NEXGESTION (slug `google_bussines`, v1.0.0) para gestionar de forma
centralizada **una o muchas fichas de Google Business Profile** (Google Maps /
Búsqueda) desde el CRM: datos del negocio, horarios, fotos y publicaciones,
respuesta a reseñas y preguntas, SEO local y un **radar continuo de
competencia y keywords**. Diseñado para **modo multi-cuenta** (agencia o
multi-sede) y con **conectividad flexible** tanto a Google Business como a
proveedores de IA.

## Estructura

- 11 vistas (prefijo `gb_`), 62 acciones, 20 tablas (prefijo `gb_`).
- `includes/helpers.php` — catálogos del dominio, completitud, ficha activa,
  tareas del modo manual, helpers SQL portables `gb_sql_*` (SQLite/MySQL).
- `includes/ai.php` — capa IA multi-proveedor (ver «IA»).
- `includes/radar.php` — motor del radar (ver «Radar»).
- `includes/ui.php` / `export.php` / `permissions.php` — componentes UI,
  exportación CSV/XLS/PDF y stub de permisos (los permisos reales los da el core).
- `BUILD_SPEC.md` — contrato de generación; `BITACORA.md` — decisiones y trampas.

## Vistas

| Vista | Qué hace |
|---|---|
| `gb_dashboard` | KPIs con delta vs periodo anterior, interacción diaria (vistas/clics/llamadas/rutas), evolución de ranking, comparativa entre fichas, resumen IA, tarjetas de salud. Filtros de periodo y cliente/ficha; `dash_data` (GET JSON) redibuja sin recargar. |
| `gb_cuentas` | Conexiones multi-cuenta: OAuth API / Administrador-Agencia / Manual. Wizard de alta, salud del token, reconectar, sincronizar, agrupado por cliente, export. |
| `gb_listings` | Todas las fichas: completitud %, salud (horarios/fotos/reseñas/posts), filtros, import/export CSV. |
| `gb_listing` | Detalle de ficha: datos NAP + categorías + atributos + tono IA (pestaña Datos), horarios semanales y especiales con aviso de festivos (Horarios), historial de cambios. |
| `gb_posts` | Publicaciones: lista y calendario mensual, editor con IA, CTA, programación, publicar en varias fichas (lote `grupo_uuid`), export. |
| `gb_fotos` | Fotos por categoría GBP, subida múltiple drag&drop, programación, sugerencias de otros módulos. |
| `gb_reviews` | Bandeja de reseñas (KPIs, filtros, respuesta manual/IA/automática 4-5★) y Q&A con FAQs propias. Reseña negativa → ticket CRM. |
| `gb_seo` | Keywords (volumen, tendencia, dificultad, posición + evolución 90 d), comparativa vs competidores, sugerencias IA. |
| `gb_radar` | Radar SEO: análisis periódico automático, oportunidades priorizadas (→ tarea / → post), alertas, «tú vs competencia», informes. |
| `gb_tareas` | Checklist «pendiente de aplicar en Google» (modo manual). |
| `gb_config` | Configuración: proveedor IA + claves + modelo por tarea, radar por defecto, marca. |

## Conectividad con Google (Sección «cuentas»)

Tres métodos por cuenta, seleccionables en el wizard:

1. **API oficial (OAuth)** — en el preview la autorización y la sincronización
   se **simulan**; el punto de enchufe real es `gb_sync_pull_listing()` en
   `actions/cuenta_sync.php` (y `cuenta_reconnect` para el refresh de token).
2. **Administrador / Agencia** — una cuenta central con grupo de ubicaciones;
   la vista agrupa por cliente CRM.
3. **Manual / asistida** — sin API: cada cambio (datos, horarios, posts,
   fotos, respuestas) genera una fila en `gb_tareas` con el checklist a
   aplicar a mano en Google, e import/export CSV.

La capa es modular: para añadir un método nuevo basta ampliar
`gb_metodos_conexion()` (helpers) y el wizard de `views/cuentas.php`.

## IA (Sección «configuración IA»)

Punto de entrada único: `gb_ai_generate($tarea, $prompt, $ctx)` con tareas
`posts` | `reviews` | `seo`. Proveedores: **IA de la plataforma** (si el core
expone `app_ai_generate`/`ai_generate`), **OpenAI**, **Anthropic**, **Gemini**,
**DeepSeek** (clave por proveedor en `gb_ia_key_*`), **plantillas locales**
(sin red ni coste — garantiza el funcionamiento sin configurar nada) y **off**
(las vistas ocultan los botones IA). Modelo configurable por tarea
(`gb_ia_model_*`). Si un proveedor externo falla (sin clave/saldo/red) se
degrada automáticamente a plantillas con aviso. Modo por ficha:
`sugerir y aprobar` (por defecto) o `automático` (solo reseñas 4-5★).

## Radar (Sección 9)

`gb_radar_run($listingId, $forzar)` en `includes/radar.php`:
frecuencia por ficha (diaria/semanal/manual, `gb_radar_config`), snapshots
semanales de competidores (`gb_competidor_historial`), detección de
competidores nuevos, keywords gap/estacionales, alertas por movimientos
relevantes, 3-6 recomendaciones priorizadas con puntuación («oportunidades
ahora mismo») y resumen en lenguaje natural (`gb_radar_runs`). Fuentes
enchufables en `gb_radar_fuentes()`: `api_google`, `api_seo` (clave
`gb_seo_api_key`), `ia_web`; en el preview el driver efectivo es una
simulación **determinista** (semillas por `crc32(nombre.semana)`).
En producción, el cron del core puede invocar `gb_radar_run()` directamente;
en el preview se auto-ejecuta al cargar la vista si la frecuencia venció.

## Contratos de acciones IA (formato Acción/Entrada/Salida/Efecto/Permiso)

- `post_ia_texto` · POST `listing_id, tema, tipo` · JSON `{ok, texto, proveedor}` · sin efecto en BD · `gb_posts.crear`
- `post_ia_imagen` · POST `listing_id, tema` · JSON `{ok, path, foto_id, url}` · crea SVG en storage + fila `gb_fotos` · `gb_posts.crear`
- `review_ia_borrador` / `pregunta_ia_borrador` · POST `id` · JSON `{ok, texto, proveedor}` · sin efecto · `gb_reviews.editar`
- `radar_analyze` · POST `listing_id` · JSON `{ok, resumen, snapshots, …}` · snapshot+alertas+recomendaciones+run · `gb_radar.editar`
- `radar_informe` · POST `listing_id` · HTML standalone imprimible · inserta run · `gb_radar.ver`
- `ia_test` · POST · JSON `{ok, texto, proveedor}` · sin efecto · `gb_config.gestionar`

## Integración con el CRM

- **Clientes**: tabla core `clients` (cuentas y fichas enlazan `cliente_id`).
- **Tickets**: `gb_core_ticket_create()` detecta en runtime la tabla del core
  (`tickets`/`crm_tickets`/…); si no existe, cae a `gb_tareas` (avisando).
- **Notificaciones**: `gb_notify()` sobre `core_notifications` si existe.
- **Hook** `ai.context.customer` (`hooks/ai_customer_context.php`): texto plano
  con las fichas del cliente, rating y reseñas pendientes.
- **Mounts**: `sidebar_link`, `dashboard_widget`, `client_panel`, `config_button`.
- **Público**: `google-business/status` (JSON de salud, sin datos sensibles).

## Instalación / preview

SQL en `db/install.{sqlite,mysql}.sql` (+ uninstalls). En el preview de
/workspace, db.php instala el esquema y ejecuta `db/seed.preview.php`
(idempotente, guard por fila concreta): 3 cuentas, 6 fichas sevillanas, 24
reseñas, 90 días de métricas, rankings y competidores con histórico.

⚠️ Reglas para tocar el módulo: SQL portable SIEMPRE vía `gb_sql_*` (nunca
`datetime('now')`/`strftime`/`julianday`/`||`), completitud con
`gb_completitud_refresh()`, historial con `gb_historial_log()`, tareas del
modo manual con `gb_tarea_crear()`, enlaces standalone con
`hx-boost="false" target="_blank"`. Ver `BUILD_SPEC.md` y `BITACORA.md`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adoptadas en 66 controles de vistas/mounts y en los kits compartidos (corte del 2026-09-11). En la continuación del 2026-09-23, `views/posts.php` migró sus campos, acciones, elecciones y piel a primitivas/roles Theme V2; queda en 0 hallazgos estrictos. La deuda restante de módulo es 973, bajo el trinquete de `scripts/module_ui_primitives_baseline.json`; no regrabar la línea base para ocultarla.
- Selectores: adopción parcial — `gb_posts` y `gb_listing` usan `data-core-select` (native para enums cortos, PineUI para catálogos/entidades grandes); otras vistas aún son compatibles con selects nativos. Los controles de elección adoptados usan `ui_selectable_classes()` y estado accesible por atributo.
- Overlays y confirmaciones: adopción parcial — `views/seo.php` usa el ciclo de vida accesible de CorePines Modal; otras superficies conservan sus overlays HTMX-safe pendientes de migración. No usar `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Progreso CoreStates: adopted en `gb_completitud_bar()`; superficie, acento y porcentaje accesible quedan en tokens/atributos semánticos, con fallback compatible.
- Excepciones: gráficas (ECharts vía `CRMECharts`), `public/*.php` (documento HTML propio fuera del shell staff).

En la continuación del 2026-09-24, `views/listing.php` adopta CoreSelect para
sus enums/catálogos, `ui_selectable_classes()` para sus atributos, las
variantes reales de `ui_field_classes()` y `ui_button_classes()`, y declara la
barra de completitud como progreso semántico CoreStates. `gb_tabs()` comparte
el estado `aria-current`; se mantienen sus enlaces HTMX. El corte no cambia
rutas, permisos, acciones, payloads ni fallback. La vista queda sin hallazgos
de campos/botones; conserva 80 hallazgos cromáticos locales por clasificar.
Auditoría del módulo: 973 → 899, sin rebaseline. Smoke autenticado/visual
pendiente.

En la continuación del 2026-09-24, `views/seo.php` adopta CoreForm/CoreChoice,
CoreSelect nativo, botones e insignias semánticos, progreso CoreStates accesible
y CorePines Modal con foco, teclado y cierre declarativo. Se mantienen las
acciones SEO, permisos, nombres de campos, `FormData`, exportación y refresco de
`#gb-seo-region`; la vista elimina el cierre vanilla por backdrop/Escape y
delegar Escape al core. Prueba focal y PHP lint pasan; la auditoría del módulo
baja de 899 a 818 sin modificar la línea base. El censo todavía deja 57 campos,
31 botones, 34 insignias y 693 colores por revisar en las demás superficies.
Smoke visual autenticado pendiente.

En la continuación del 2026-09-24, `views/listings.php` corrige la variante de
CoreField de los tres selects de alta, adopta el mount CoreSelect en sus siete
selectores y pasa sus once acciones de botón por CoreButton. Ambos overlays
usan CorePines Modal y el selector CSV monta CoreFilePond con 5 MB y
`storeAsFile`; el wizard retiene el estado al portalizarse y mantiene preview,
commit y el nombre multipart `fichero`. Se preservan permisos, rutas, payloads,
validación y semántica HTMX. La vista queda sin hallazgos estrictos de
campo/botón; el módulo baja de 818 a 777 sin rebaseline. Smoke visual
autenticado pendiente.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`gb_btn`, `gb_input_cls`, `gb_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Sin ficheros de negocio en el paquete:** `storage/fotos` movida a `modules/_legacy_storage/google_bussines/` (reversible). El código ya escribía por `app_module_upload_dir('google_bussines', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 66 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **200** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php google_bussines`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php google_bussines`.

## Continuación UIX — configuración (2026-09-24)

`views/config.php` usa variantes reales de CoreField para los controles, monta
los selects de frecuencia y modelo con CoreSelect nativo, y usa CoreButton en
las cuatro acciones. El catálogo de modelos se inserta con Alpine; el motor
nativo conserva esos options dinámicos sin materializar un catálogo PineUI
vacío. Los labels enlazan controles por ID y el grupo de proveedor usa
`fieldset`/`legend`. Se mantienen las acciones/permisos de manifiesto y los
nombres consumidos por `config_save`/`ia_config_save`/`ia_test`.

La prueba `tests/google_bussines_config_ui_contract_test.php` verifica esos
contratos. La vista queda sin hallazgos estrictos de campo/botón; el módulo
baja de 777 a 761 sin rebaseline. El resto de vistas conserva deuda y el
auditor del módulo sigue fallando por ellas.

En el corte posterior, `views/radar.php` adopta dos diálogos CorePines, campos
CoreForm/CoreChoice/CoreSelect, botones y badges semánticos. Mantiene nueve
actions y sus permisos/payloads, el refresco HTMX y la gráfica; el resumen
externo se asigna mediante `textContent`. El auditor vigente del módulo marca
711 hallazgos en el worktree concurrente y la vista Radar queda sin hallazgos
estrictos, con 54 clases cromáticas pendientes de clasificación. No se
modificó la línea base; ver `BITACORA.md` para pruebas y relevo.

`views/reviews.php` usa CoreForm/CoreSelect/CoreSelectable, CoreButton,
CoreBadge y CorePines Modal para publicar FAQ, manteniendo actions, permisos,
payloads, filtros y swaps HTMX. La prueba focal, PHP lint, runtimes
CorePines/CoreSelect, guarda JS/Alpine y diff-check pasan. Quedan 31 clases
cromáticas por clasificar en la vista; no se ha hecho rebaseline. El relevo y
el siguiente archivo seguro están en `BITACORA.md`.
