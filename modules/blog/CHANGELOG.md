# CHANGELOG · blog

## Sin cambio de versión — 2026-09-25 · Taxonomía UIX

- `views/taxonomia.php` adopta CoreForm para búsquedas, texto y color;
  CoreAction para crear/editar/eliminar; CoreSelectable para la pestaña activa.
  Categorías, colores de dominio, tags, filtros Alpine, acciones API y navegación
  HTMX mantienen sus nombres y comportamiento. Las mutaciones se ocultan según
  permisos `crear`/`editar` y `eliminar`.
- `tools/taxonomia_uix_contract_test.php` comprueba los renders SQLite con
  grupos de permisos independientes. Vista: 9 → 0; auditor Blog: 9 → 0, sin
  rebaseline. No se cambió manifest ni guard.
- Discrepancia pendiente: el manifest de `blog_category_save` declara
  `blog_taxonomia.crear`, pero el guard también admite `blog_taxonomia.editar`.
  La vista sigue el guard efectivo; no se amplió ni cambió el contrato del
  manifest en este corte.

## Sin cambio de versión — 2026-09-25 · Posts UIX y exportación

- `views/posts.php` adopta CoreForm/CoreSelect nativo/CoreChoice/CoreAction y
  CoreSelectable para la navegación activa. Filtros GET, navegación, targets
  HTMX, acciones de fila y estado quedan preservados.
- Corregido el payload del formulario exportador para coincidir con
  `blog_export.php`: `periodo`, `month/year`, `from/to` y filtros
  `q/estado/categoria/tag`. Se mantiene el endpoint, POST, formato y ventana.
- `tools/posts_uix_contract_test.php` verifica render SQLite completo/parcial,
  filtros, Core UI y compatibilidad del payload. Vista: 16 → 0 hallazgos; Blog:
  25 → 9, sin rebaseline. El smoke visual autenticado sigue pendiente.

## Sin cambio de versión — 2026-09-25 · Panel UIX

- `views/panel.php` adopta CoreForm/CoreSelect, CoreChoice y CoreAction en
  filtros, modales, tabla y exportación. Se conservan nombres/valores GET/POST,
  selectores nativos, targets HTMX, hooks delegados y acciones.
- Contrato `tools/panel_uix_contract_test.php` cubre render SQLite, filtros,
  modo parcial, modal y payload de exportación. Vista: 19 hallazgos estrictos
  → 0; auditor Blog: 44 → 25, sin rebaseline.

## Sin cambio de versión — 2026-09-25 · Editor de posts UIX

- `views/post_form.php` adopta CoreForm, CoreSelect nativo, CoreChoice,
  CoreAction y CoreFilePond. El editor contenteditable y `content_html` se
  conservan: CoreRichEditor transforma HTML libre a bloques y no es compatible
  con este payload público.
- La portada mantiene su archivo en `FormData(form)`; la galería sigue usando
  `blog_upload_image` con multipart `file`. Names, values, modos de guardado,
  acciones y respuesta JSON no cambian.
- Contratos: `tools/post_form_uix_contract_test.php` y
  `tools/post_form_filepond_runtime_test.js`. Vista: 16 hallazgos estrictos
  → 0; auditor Blog: 60 → 44, sin rebaseline.

## Sin cambio de versión — 2026-09-25 · Filtros de estadísticas UIX

- `views/stats.php` adopta CoreForm, CoreSelect nativo y CoreAction en filtros,
  menú de exportación y acciones. La guía compartida usa CoreAction/CoreIcons.
  Conserva los names GET, autosubmit y la ruta/método/payload de exportación.
- CSS de `.bg-label` deja de prevalecer sobre labels con `ui-field-label`.
- Contrato focal: `tools/stats_uix_contract_test.php`.

## Sin cambio de versión — 2026-09-25 · Diseño UIX

- `views/design.php` adopta CoreForm, CoreSelect nativo, CoreChoice, CoreAction y CoreFilePond. Los dos uploads conservan `blog_upload_image`, el campo multipart `file` y la respuesta JSON; se despachan desde `core:filepond:addfile`. Los campos, names, values, guardado y rutas de diseño no cambian.
- El CSS `.bg-*` compartido deja de pintar controles con `ui-field`; el rango sigue nativo porque CoreForm no define esa variante. Prueba de render SQLite: `tools/design_uix_contract_test.php`.
- Prueba runtime `tools/design_filepond_runtime_test.js`: conserva endpoint, payload multipart y destino del valor tras una respuesta JSON simulada.

## Sin cambio de versión — 2026-09-23 · normalización de UIX y CorePines

- Reemplazada la confirmación duplicada `nxConfirm` por una única primitiva del módulo basada en el modal CorePines del core. Cancelar/Escape resuelve como falso, los mensajes se asignan como texto y el fondo no cierra el diálogo.
- Retirados los shims locales de primitivas UI; normalizados los botones de acceso y los tonos del widget con clases y tokens del core.
- El selector de rango oculta controles con `hidden` en lugar de cambiar una clase visual para expresar visibilidad.
- Auditoría UI: 157 -> 95; el resultado queda bajo baseline 106 y no se modifica el baseline.




## Sin cambio de versión — 2026-09-13 · verificación contra MySQL real

- **Instalador verificado en MariaDB 10.11** (modo estricto, `EMULATE_PREPARES=false`): `db/install.mysql.sql` aplica sin errores y es idempotente en segunda pasada.
- **Vistas y acciones sin errores SQL** en un barrido completo contra MySQL con datos sembrados.
- **`fputcsv()` con `escape` explícito** en `actions/blog_export.php`: en PHP 8.4 omitirlo emite un aviso de obsoleto que, con `display_errors` activo, se colaría dentro del CSV descargado. Mismo resultado byte a byte.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 0 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **225** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel:** quedan **217** controles con piel a mano sin correspondencia mecánica con las cadenas migradas; deuda bajo el trinquete, no aumentar.
- **11 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`, `views/post_detail.php`, `views/post_form.php`, `views/posts.php`, `views/taxonomia.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.
- **Sin ficheros de negocio en el paquete:** `storage/uploads` movida a `modules/_legacy_storage/blog/` (reversible). El código ya escribía por `app_module_upload_dir('blog', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.8.0 — 2026-09-02

- **Quitadas las pestañas «Plantillas» y «Diseño»** de la navegación interna
  del blog (posts, categorías/tags, detalle de post, estadísticas) y el
  icono de acceso directo a Diseño en el listado de blogs: el usuario
  conecta el blog a la web destino y hereda su diseño, así que ya no hace
  falta la edición manual de tema/estructura. Las vistas `blog_design` y
  `blog_plantillas` siguen en el módulo (por si se reactivan) pero ya no
  hay ningún enlace que lleve a ellas.
- **Campos opcionales en el post + interruptor «Mostrar en la web»**: título,
  extracto/resumen y hashtags dejan de ser obligatorios y cada uno tiene su
  propio interruptor para decidir si se publica en la web/embed o se queda
  solo guardado en el CRM (columnas `show_title`/`show_excerpt`/
  `show_hashtags` en `blog_posts`, migración automática vía `ALTER TABLE`
  para blogs ya instalados). Respetado en `public/view.php`,
  `public/api.php`/`embed.php` y la vista previa del detalle de post.
- **Nueva acción `blog_post_analyze`**: analiza el borrador (heurística en
  PHP, sin IA, sin depender de saldo DeepSeek) y da una puntuación 0-100 más
  consejos sobre título, extracto/meta descripción, longitud del contenido,
  estructura H2/H3, imágenes sin `alt` y número de hashtags. Botón
  «Analizar post» en la columna lateral de `blog_post_form`.
- **Fix menús desplegados por defecto**: faltaba la regla CSS `[x-cloak]
  {display:none!important}`; si Alpine.js no llegaba a inicializar el
  fragmento a tiempo, «Filtros» y «Exportar» se veían abiertos nada más
  entrar. Añadida en `includes/ui.php` (cubre los 21 usos de `x-cloak` del
  módulo).

## 1.7.1 — 2026-07-24

- **Fix legibilidad en el detalle de post**: título, meta, contenido y
  botones se pintaban directamente sobre el fondo de página (color/degradado
  /imagen del tema), así que con temas oscuros o fondo de imagen el texto
  quedaba casi ilegible. `.nxbg-post` es ahora una tarjeta con
  `background:var(--nx-surface)` (o `--nxbg-surface` en el embed), padding y
  sombra; la portada del post sigue a sangre hasta los bordes de la tarjeta
  (margen negativo = padding, esquinas superiores redondeadas). Aplicado en
  `public/view.php` y `public/embed.php` (preview de Diseño no se ve
  afectada: no renderiza detalle de post).

## 1.7.0 — 2026-07-24

- **Tamaño de tarjetas**: nuevo selector «Tamaño de tarjetas» (pequeñas/
  medianas/grandes) en Diseño → Estructura, junto a «Estilo de tarjetas»
  (`layout_json.card_size`). Cambia el ancho mínimo de columna en cuadrícula,
  el ancho de imagen en lista, el padding del cuerpo y el tamaño del título —
  aplicado por igual en la vista previa de Diseño, la página pública
  (`view.php`) y el script embebible (`embed.php`, con `card_size` disponible
  ya en `state.layout` antes de construir el CSS). `bg_card_size_metrics()`
  centraliza las métricas en `includes/helpers.php`.
- Confirmado (no requería cambio): aplicar una plantilla desde Plantillas
  coge sus colores y los deja en modo manual — se pueden seguir editando
  libremente después en Diseño sin que nada los sobrescriba.

## 1.6.0 — 2026-07-24

- **Fix «la IA no funciona»**: las 3 acciones IA (`blog_ai_write`,
  `blog_ai_seo`, `blog_ai_excerpt`) dependían al 100% del proveedor externo
  (DeepSeek vía `src/AI/AIEngine.php`); si fallaba por lo que fuera (sin
  saldo — caso real confirmado: "Insufficient Balance" —, sin API key, sin
  red…) el botón devolvía un error y la funcionalidad parecía rota. Ahora,
  si el proveedor externo falla, las 3 acciones generan el resultado con un
  **generador local sin coste** (`includes/ai_fallback.php`, mismo patrón que
  `google_bussines/includes/ai.php`): título+estructura+extracto+hashtags a
  partir del tema/ideas/sector, o extracto/hashtags a partir del propio
  contenido. La respuesta indica `engine: 'deepseek'|'local'`; el toast del
  formulario avisa de que el borrador se generó con el motor local cuando
  aplica, sin bloquear al usuario con un error.
- «Escribir el post con IA» empieza **plegada** en el formulario de post
  (antes se abría expandida por defecto); se despliega al pulsar su
  cabecera, como el resto de tarjetas plegables del módulo.

## 1.5.0 — 2026-07-24

- **Banner de cabecera**: nueva tarjeta «Banner de cabecera» en Diseño
  (`theme_json.header_image/header_effect/header_height`) que permite poner
  una imagen propia detrás del título+subtítulo de la portada, independiente
  del fondo de página — un banner más pequeño que cubre solo la cabecera, no
  toda la plantilla. Efecto seleccionable: ninguno, oscurecer, degradado,
  desenfoque, zoom lento animado (Ken Burns) o grano/ruido; altura baja/media/
  alta. Sanitizado en `blog_design_save` (URL http(s) o `storage/uploads/…`,
  whitelist de efecto/altura).
- Renderizado en las 3 superficies públicas que pintan la portada:
  `bg_preview_srcdoc` (vista previa de Diseño), `public/view.php` (página
  standalone) y `public/embed.php` (script embebible en la web del cliente,
  con `header_image` resuelto a URL absoluta por `public/api.php` ya que el
  JS del embed no puede resolver rutas relativas de storage).

## 1.4.0 — 2026-07-24

- **Nueva sección «Plantillas»** (`blog_plantillas`, pestaña junto a
  Posts/Categorías/Diseño/Estadísticas): galería de 8 formatos de diseño ya
  hechos (Minimalista claro, Editorial oscuro, Revista vibrante, Corporativo
  azul, Neón noche, Natural verde, Creativo rosa, Alto contraste), cada uno
  con vista previa real (iframe srcdoc, `bg_template_srcdoc`, sin depender de
  BD) y botón «Usar esta plantilla».
- Aplicar una plantilla (`blog_apply_template`, vía `blog/api` como el resto
  de mutaciones) sobrescribe SOLO colores/fuentes/fondo/radio/estilo de
  tarjeta y fuerza el tema a modo manual; conserva textos de portada,
  elementos visibles y bloques personalizados. Tras aplicarla, navega a
  Diseño para seguir afinándola a mano.
- `includes/templates.php` centraliza el catálogo de plantillas
  (`bg_templates()`/`bg_template()`/`bg_apply_template()`).

## 1.1.2 — 2026-07-18

- **Fix: los botones de acciones salían vacíos (sin icono) en producción**.
  Los iconos eran `<i data-lucide>` y dependían de que el core ejecutara
  `lucide.createIcons()` sobre el fragmento inyectado, cosa que no siempre
  ocurre. Ahora `bg_ico()` emite el SVG inline (paths en `includes/icons.php`,
  extraídos de lucide v0.453) → los iconos se ven siempre.
- El contenido usa todo el ancho disponible (se quitó el `max-width` centrado),
  como el resto de módulos del CRM.

## 1.1.1 — 2026-07-17

- **Fix: el enlace/código embebible daba 404 en producción**: `bg_public_url`
  duplicaba el segmento del tenant (…/crm_dehesa/crm_dehesa/router.php) al
  re-prefijar una URL que el core ya devuelve con ese prefijo. Ahora antepone
  solo scheme://host y respeta la ruta del core.
- Vista previa de Diseño renderizada server-side (`srcdoc`): se ve siempre,
  sin depender de la resolución del alias público ni de X-Frame-Options.

## 1.1.0 — 2026-07-17

- **Rediseño visual completo**: el módulo se veía sin estilos en el CRM real
  porque usaba clases de color que solo existían en el entorno de preview
  (`text-primary`, `text-secondary`, `bg-surface`). Ahora el módulo trae su
  propio sistema de diseño autocontenido (`includes/ui.php`, CSS scoped bajo
  `[data-module-root="blog"]`) clonando el aspecto del módulo de Formularios,
  independiente del Tailwind del core → se ve igual en preview y producción.
- Navegación por pestañas dentro de cada blog (Posts · Categorías y tags ·
  Diseño · Estadísticas) con migas «← Mis blogs», para gestionar y añadir
  contenido desde la propia sección del blog.
- Las 7 vistas reescritas con el design system (`bg-*`): lista de blogs,
  posts, editor, detalle, categorías/tags, diseño y estadísticas.


## 1.0.1 — 2026-07-17

- **Fix 500 en producción**: el módulo autoinstala su esquema si falta
  (`bg_ensure_schema`) y muestra un aviso legible si no puede, en vez de un
  error 500 opaco. Causa: el core solo crea las tablas al activar el módulo.
- **Portabilidad MySQL**: helpers `bg_sql_*` y sustitución de todo el SQL
  específico de SQLite (`datetime('now')`, `COLLATE NOCASE`,
  `INSERT OR IGNORE`), que habría roto en producción.
- `hx-boost="false"` en los enlaces `target="_blank"` (exportaciones y ver en
  la web) para que htmx no inyecte documentos standalone en la SPA del core.
- Las acciones aceptan `blog_id` tanto por GET como por POST.
- Embed: animación de entrada escalonada de las tarjetas y respeto de
  `prefers-reduced-motion`.

## 1.0.0 — 2026-07-17

- Módulo inicial completo: lista de blogs, posts (editor rico, galería,
  programación, slug, historial), categorías/tags, diseño y estructura
  editables por blog, estadísticas con gráficas y exportaciones.
- Herencia de diseño de la web destino: extracción automática de paleta,
  fondo (incl. Tailwind oscuro `bg-[#hex]`), fuentes de títulos y cuerpo
  (config Tailwind + CSS + Google Fonts).
- Embed público con un solo renderer JS (`blog/embed`), API JSON con CORS
  (like/unlike idempotente por fingerprint, view, share por canal), página
  standalone con metas OG y servidor de imágenes con guard de ruta.
- IA: redacción de posts clonando la estructura SEO de competidores
  (scraping de headings), sugerencia de hashtags + título SEO y resumen
  automático (AIEngine del core).
