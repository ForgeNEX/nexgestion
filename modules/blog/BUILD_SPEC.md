# BUILD_SPEC — Módulo `blog` (NEXGestión)

Contrato de construcción. Toda ola de agentes DEBE atenerse a esto. Prefijo de
funciones/ids/JS: `bg_` / `nxbg-`. Tablas: `blog_*`. Slug: `blog`.

## Concepto
Igual que el módulo Formularios: LISTA DE BLOGS → cada blog tiene posts,
categorías/tags, diseño heredado de la web destino (scraping de colores y
fuentes), snippet embebible y estadísticas. Todo se gestiona desde el CRM;
el visitante solo ve la parte visual (portada + post con likes/compartir).
El render público lee SIEMPRE la config viva de BD → cualquier cambio en el
CRM se refleja online sin tocar la web del cliente.

## Tablas (db/install.sqlite.sql — ya escrito, NO tocar)
- blog_blogs(id, name, site_url, description, status 'active'|'inactive',
  embed_token UNIQUE, theme_json, layout_json, created_at, updated_at)
- blog_posts(id, blog_id, title, slug UNIQUE por blog, cover_image,
  gallery_json, content_html, excerpt, hashtags, category_id, author,
  status 'draft'|'scheduled'|'published', publish_at, likes_count,
  views_count, shares_count, created_at, updated_at)
- blog_categories(id, blog_id, name, description, color)
- blog_tags(id, blog_id, name)
- blog_post_tags(post_id, tag_id)
- blog_events(id, blog_id, post_id, type 'view'|'like'|'unlike'|'share',
  channel, fingerprint, created_at)  ← series temporales de stats
- blog_post_history(id, post_id, user_name, summary, created_at)

## theme_json (helpers: bg_theme($blog) devuelve merged con defaults)
{"mode":"auto|manual","primary":"#6366f1","secondary":"#0ea5e9","bg":"#ffffff",
 "surface":"#f8fafc","text":"#0f172a","muted":"#64748b","font_head":"inherit",
 "font_body":"inherit","radius":"14px","source_url":"","fetched_at":""}
`inherit` en fuentes = heredar de la web anfitriona (embed).

## layout_json (helpers: bg_layout($blog)) — TODO editable desde blog_design
{"cover_title":"","cover_subtitle":"","show_cover_header":true,
 "show_categories_nav":true,"show_excerpt":true,"show_hashtags":true,
 "show_author":true,"show_date":true,"show_likes":true,"show_share":true,
 "show_views":false,"share_channels":["whatsapp","facebook","twitter","email","copy"],
 "card_style":"grid|list","posts_per_page":9,
 "header_blocks":[{"type":"heading|text|divider","text":""}],
 "footer_blocks":[...]}

## Vistas (ids exactos; ficheros en views/)
- blog_panel        panel.php        Lista de blogs (Sección 1) — menú
- blog_posts        posts.php        Posts de un blog (&blog_id=N)
- blog_post_form    post_form.php    Crear/editar post (&blog_id=N[&id=N])
- blog_post_detail  post_detail.php  Detalle post: preview + stats + historial
- blog_taxonomia    taxonomia.php    Categorías y tags (&blog_id=N)
- blog_design       design.php       Diseño + estructura + tema (&blog_id=N)
- blog_stats        stats.php        Dashboard stats (global o &blog_id=N) — menú

## Acciones (ids exactos; actions/<id sin prefijo blog_>.php … ver manifest)
Blogs: blog_save, blog_delete, blog_duplicate, blog_fetch_theme,
       blog_design_save
Posts: blog_post_save, blog_post_delete, blog_post_duplicate, blog_post_status
Taxonomía: blog_category_save, blog_category_delete, blog_tag_save, blog_tag_delete
Export: blog_export (GET/POST, emite CSV/XLS/PDF-print y NO devuelve array)
IA:    blog_ai_write, blog_ai_seo, blog_ai_excerpt (patrón email_studio/generate.php:
       ob-buffers hasta base, devuelve array, AIEngine->chatTask)
Todas empiezan con: require _guard.php; bg_action_bootstrap(__FILE__, [permisos], [métodos]).
Contrato retorno: array ['ok'=>bool, ...] (el router lo emite como JSON si el
cliente es fetch; los fetch JS SIEMPRE añaden &ajax=1 a la URL — core real).
Mutaciones con redirect HTMX: header('HX-Redirect', ...) y return sin array.

## Público (public/) — aliases: blog/embed, blog/view, blog/api, blog/media, blog/status
- embed.php  GET blog=TOKEN → emite JavaScript (Content-Type: application/javascript).
  El snippet que copia el usuario:
    <div data-nxblog="TOKEN"></div>
    <script src="<app_public_url('blog/embed',['blog'=>TOKEN])>" async></script>
  El JS: busca div[data-nxblog], pinta portada/post consumiendo blog/api,
  routing por hash (#nxb/<slug>), CSS scoped bajo .nxbg-root con variables
  del theme_json (font inherit → hereda de la web), like con fingerprint
  localStorage (nxbg_fp), copiar enlace, compartir WA/FB/X/email.
- view.php   GET blog=TOKEN[&post=slug] → página standalone (enlace directo /
  «ver en la web»): HTML mínimo con el mismo div+script (un solo renderer).
- api.php    JSON + CORS abierto (Access-Control-Allow-Origin:*; responder
  OPTIONS 204). GET op=cover (blog + layout + theme + posts publicados
  paginados+categorías), op=post&slug=…; POST op=like|unlike|view|share
  (post_id, fingerprint, channel) → actualiza contadores + blog_events.
  ¡Solo posts status=published y publish_at<=now y blog active!
- media.php  GET f=uploads/xxx → streamea blog/storage/uploads con guard
  realpath (patrón fl_storage_path). Público porque las imágenes se ven
  en la web del cliente.
- status.php JSON básico {ok, blogs, posts}.

## Helpers (includes/helpers.php — ya escrito, LEERLO antes de usar)
bg_action_respond, bg_theme, bg_layout, bg_slugify, bg_qs, bg_sort,
bg_paginate, bg_hashtags_parse, bg_embed_snippet, bg_public_base,
bg_fetch_site_theme (curl+parse colores/fuentes), bg_storage_path,
bg_save_upload, bg_log_event, bg_post_history, bg_fmt_date, bg_token.

## UI staff
- Todo envuelto en data-module-root="blog"; Tailwind + Alpine + HTMX + Lucide
  (assets resueltos por el runtime). Apache ECharts para stats.
- Búsqueda en tiempo real: patrón polizas — form de filtros FUERA de la región
  `#nxbg-region`, hx-get con `&partial=table`, target #nxbg-region outerHTML,
  hx-trigger "submit, change, input changed delay:350ms from:find input[name=q]".
- Paginación 20/pág (posts y blogs), orden por columna con bg_sort whitelist.
- JS: delegación de eventos en document + guards window.__bgXxxInit.
- hx-history="false" en vistas con imágenes base64.
- Iconos lucide: tras swaps llamar lucide.createIcons() (el shell ya lo hace
  en htmx:afterSwap — no duplicar).
- Modales con Alpine x-data local, x-cloak.

## IA (AIEngine del core, src/AI/AIEngine.php, DeepSeek)
- blog_ai_write: input {blog_id, topic, ideas, sector, competitor_urls[] opc}.
  Si hay competitor_urls: curl cada una (timeout 6s), extraer <h1..h3>+title+
  meta description y pasarlos al prompt como «estructura SEO de referencia
  del sector a replicar». Prompt: generar JSON {title, excerpt, content_html,
  hashtags[]} clonando la estructura ganadora (H2/H3, densidad keywords,
  longitud). Devolver ['ok'=>true,'post'=>{...}] SIN persistir.
- blog_ai_seo: input {title, content} → {seo_title, hashtags[]}.
- blog_ai_excerpt: input {content} → {excerpt}.
- Errores IA → ['ok'=>false,'error'=>msg legible] (la cuenta DeepSeek puede
  estar sin saldo: la UI debe mostrar el error sin romper).

## Exportaciones (patrón polizas: form POST target=_blank)
blog_export: params blog_id, formato csv|xls|pdf, periodo mes|anio|rango|filtros
(+month/year/from/to o filtros activos). CSV con BOM UTF-8; XLS = tabla HTML
con headers de Excel; PDF = HTML print-friendly con window.print().

## Preview harness (fuera del módulo, lo hace el orquestador)
router.php: vistas derivadas del manifest (patrón flota), acciones por
prefijo de vista `blog_`, publicMap (5 aliases), sidebar sección «Blogs»,
títulos $bgTitles. db.php: exec install.sqlite.sql idempotente + seed
(db/seed.preview.php) una vez con COUNT en blog_blogs.

## Validación por ola
php -l en cada fichero creado. Nada de CSS global. Sin variables globales JS.
