# blog — Blogs embebibles desde el CRM

Si eres una IA o developer externo y solo puedes leer un archivo, empieza aquí.
El contrato de construcción detallado está en `BUILD_SPEC.md`.

## Qué es

Módulo para crear y gestionar uno o varios BLOGS desde el CRM (mismo concepto
que el módulo de Formularios: una lista de blogs; dentro de cada uno, posts).
Cada blog genera un snippet HTML embebible que, pegado en la web destino, se
renderiza como una página nativa de ese sitio: hereda sus colores, fuentes y
diseño. El visitante solo ve la parte visual (portada + post con likes,
copiar enlace y compartir). Todo se crea, edita, programa y mide desde el CRM,
y los cambios se reflejan online al instante (el render público lee la
configuración viva de BD).

- versión: `1.1.1`
- slug: `blog` · prefijos: funciones `bg_`, DOM/JS `nxbg`, tablas `blog_*`

## El snippet

```html
<div data-nxblog="TOKEN"></div>
<script src="https://…/router.php?public=blog/embed&blog=TOKEN" async></script>
```

`public/embed.php` emite el renderer JavaScript (portada + post, routing por
hash `#nxb/<slug>`, CSS scoped bajo `.nxbg-root` con variables del tema).
`public/view.php` es la página standalone (enlace directo, metas OG por post)
y reutiliza el mismo script: un único renderer.

## Herencia de diseño

`bg_fetch_site_theme()` (en `includes/helpers.php`) descarga la web destino
(HTML + hasta 3 CSS enlazados) y extrae:

- paleta por frecuencia×saturación (primario/secundario),
- fondo: CSS de body/html, style inline, Tailwind arbitrario `bg-[#hex]` y
  neutros Tailwind del `<body>`; si es oscuro deriva texto/muted/surface,
- fuentes: config Tailwind (`fontFamily.heading`/`sans`), reglas CSS de
  `h1-h3`/`body` y Google Fonts (distingue títulos vs cuerpo).

Fuente `inherit` = heredar la tipografía de la página anfitriona. El tema se
guarda en `blog_blogs.theme_json` (modo `auto` re-analiza al cambiar la URL;
`manual` respeta los colores elegidos en la vista Diseño).

## Estructura editable (layout_json)

Todo lo visual es configurable por blog desde la vista **Diseño**: título y
subtítulo de portada, mostrar/ocultar hashtags, autor, fecha, likes,
compartir, extracto, navegación de categorías; canales de compartir; estilo
de tarjetas (grid/lista); posts por página; y bloques personalizados de
cabecera/pie (heading/text/divider). Al guardar, el embed ya lo muestra.

## Vistas

| id | fichero | qué es |
|---|---|---|
| blog_panel | views/panel.php | lista de blogs (buscar/filtrar/ordenar/paginar, obtener código, duplicar, exportar) |
| blog_posts | views/posts.php | posts de un blog (filtros por estado/categoría/tag/fechas) |
| blog_post_form | views/post_form.php | crear/editar post (editor rico, galería, IA) |
| blog_post_detail | views/post_detail.php | preview con el tema + stats + historial |
| blog_taxonomia | views/taxonomia.php | categorías (color) y tags |
| blog_design | views/design.php | tema + estructura + bloques, con preview en vivo |
| blog_stats | views/stats.php | dashboard global o por blog (Apache ECharts, periodos, export) |

## Acciones (staff, todas con `actions/_guard.php` → `bg_action_bootstrap`)

Blogs: `blog_save`, `blog_delete`, `blog_duplicate`, `blog_fetch_theme`,
`blog_design_save`. Posts: `blog_post_save` (HX-Redirect al éxito; `{ok:false,
errors,old}` con errores), `blog_post_delete`, `blog_post_duplicate`,
`blog_post_status`, `blog_upload_image`. Taxonomía: `blog_category_save/delete`,
`blog_tag_save/delete`. Export: `blog_export` (GET/POST; scope posts|stats;
csv/xls/pdf; mes/año/rango/filtros; emite body propio y no devuelve array).

### Acciones IA (AIEngine del core; patrón buffers de email_studio)

- `blog_ai_write` — entrada `{blog_id, topic, ideas, sector, competitor_urls}`;
  scrapea hasta 3 URLs de competidores (title, meta description, H1–H3) y
  pide al modelo clonar la estructura SEO ganadora del sector; salida
  `{ok, post:{title, seo_title, excerpt, content_html, hashtags[]}}`. No persiste.
- `blog_ai_seo` — `{title, content}` → `{seo_title, hashtags[]}`.
- `blog_ai_excerpt` — `{content}` → `{excerpt}` (máx 160, para la portada).
- Permiso: `blog_posts.crear`. Si la cuenta IA no tiene saldo devuelven
  `{ok:false, error}` legible y la UI lo muestra sin romper.

## Endpoints públicos

| alias | fichero | qué hace |
|---|---|---|
| blog/embed | public/embed.php | JS del renderer (Content-Type js) |
| blog/view | public/view.php | página standalone + metas OG |
| blog/api | public/api.php | JSON+CORS: cover, post, like/unlike (idempotente por fingerprint), view, share |
| blog/media | public/media.php | sirve `storage/uploads` (guard realpath) |
| blog/status | public/status.php | health JSON |

Seguridad: la API solo expone blogs `active` y posts `published` con
`publish_at` vencido; mutaciones públicas limitadas a contadores
like/view/share (whitelist de canales, sin datos personales); `media.php`
valida la ruta con `bg_storage_path` (nunca sale de `storage/`). Las acciones
staff exigen método, Same-Origin, sesión, módulo habilitado y permiso del
manifest. Los endpoints públicos hacen bootstrap propio y NO usan el guard staff.

## Datos

`blog_blogs` (token, theme_json, layout_json) · `blog_posts` (slug único por
blog, contadores likes/views/shares) · `blog_categories` · `blog_tags` ·
`blog_post_tags` · `blog_events` (serie temporal view/like/unlike/share con
canal y fingerprint → alimenta stats) · `blog_post_history` (auditoría).

## Checklist de pruebas

1. `php -l` en views/actions/public/mounts/includes.
2. `php scripts/validate_module_manifests.php` (en el core).
3. Crear blog con URL destino → el tema se extrae solo; «Analizar web destino»
   lo refresca; Diseño en modo manual respeta cambios.
4. Snippet en una página externa → portada y post con el estilo del sitio;
   like (persiste y es idempotente), copiar enlace, compartir.
5. Post: crear/editar/programar (falla sin fecha), duplicar, cambiar estado,
   borrar; export csv/xls/pdf por mes/año/rango/filtros.
6. Stats: periodos, gráficas y export de dashboard.

## Archivos creados

manifest.json · BUILD_SPEC.md · README.md · CHANGELOG.md · BITACORA.md ·
includes/helpers.php · actions/{_guard, blog_save, blog_delete,
blog_duplicate, blog_fetch_theme, blog_design_save, blog_post_save,
blog_post_delete, blog_post_duplicate, blog_post_status, blog_category_save,
blog_category_delete, blog_tag_save, blog_tag_delete, blog_upload_image,
blog_export, blog_ai_write, blog_ai_seo, blog_ai_excerpt}.php ·
views/{panel, posts, post_form, post_detail, taxonomia, design, stats}.php ·
public/{embed, view, api, media, status}.php ·
mounts/{sidebar_link, dashboard_widget, config_button}.php ·
db/{install,uninstall}.{sqlite,mysql}.sql · db/seed.preview.php ·
storage/uploads/ (escribible)

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas CoreForm/CoreSelect/CoreChoice/CoreAction/CoreSelectable: `views/stats.php`, `design.php`, `post_form.php`, `panel.php`, `posts.php` y `taxonomia.php` están adoptadas; las cargas del editor/diseño montan CoreFilePond y conservan sus endpoints/payloads. Los selects cortos de `posts.php` declaran CoreSelect nativo; campos y acciones cubiertos usan helpers/partials oficiales. Las hojas `.bg-*` dejan ganar a las clases del core. Contratos focales: `tools/stats_uix_contract_test.php`, `design_uix_contract_test.php`, `post_form_uix_contract_test.php`, `panel_uix_contract_test.php`, `posts_uix_contract_test.php` y `taxonomia_uix_contract_test.php`; runtimes FilePond en sus tests JS. La exportación de posts coincide con `blog_export.php` (`periodo`, `month/year`, `from/to`, `estado/categoria/tag`) sin alterar ruta ni action. Auditor focal Blog: 0 desvíos; no rebaselinear.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: adopted — confirmación compartida `bgConfirm()` sobre el ciclo CorePines (`openModal`/`closeModal`); sin overlay paralelo ni `window.confirm()`.
- Estados e insignias: compatible con Theme V2; paleta de montajes migrada a tokens semánticos del core.
- Excepciones: gráficas (ECharts vía `CRMECharts`), `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Confirmaciones en panel, posts, detalle, formulario y taxonomía consolidadas en `views/_confirm.php`, usando la primitiva declarativa CorePines, texto seguro vía `textContent`, cancelación por Escape y botones del core. El diálogo no cierra por clic en el fondo.
- Eliminados los shims UI locales de `includes/helpers.php`; sidebar/widget y estadísticas de rango usan tokens/clases del core o el atributo HTML `hidden`.
- Auditor UI: 157 -> 95 campos; botones, insignias, seleccionados y paleta en cero. Los 95 campos restantes usan el sistema visual `bg-*` del módulo y se mantienen bajo el baseline intacto 106.

**Cambios aplicados anteriormente:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **11 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`, `views/post_detail.php`, `views/post_form.php`, `views/posts.php`, `views/taxonomia.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.
- **Sin ficheros de negocio en el paquete:** `storage/uploads` movida a `modules/_legacy_storage/blog/` (reversible). El código ya escribía por `app_module_upload_dir('blog', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 0 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **225** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas:**

- Marcado staff con piel de campo propia (`bg-input`, `bg-select`, etc.): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php blog`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php blog`.
