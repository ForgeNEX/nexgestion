# BUILD_SPEC · gestor_rrss — Ecosistema de gestión de redes sociales multi-cliente

Spec maestra del módulo. TODO agente que genere vistas/acciones DEBE leer este archivo entero
antes de escribir código. Complementa: `/workspace/EXTERNAL_DEV_GUIDE.md`, `/workspace/INICIAR_IA.md`.

## 1. Qué es

Ecosistema completo para gestionar la presencia digital de MUCHOS clientes desde el CRM:
cada cliente (tabla core `clients`) tiene una o varias MARCAS (branding), y cada marca sus
cuentas conectadas (Instagram, Facebook, TikTok, YouTube, LinkedIn, X, Threads, Pinterest,
Reddit, Google Business, Telegram, WhatsApp). Publicación de contenido multi-red, bandeja
unificada (comentarios/DMs/reseñas/menciones), métricas, radar de competencia/tendencias
y automatización (webhooks/reglas).

Capa de conexión: **SocialAPI.AI** (https://docs.social-api.ai/). La conexión/credenciales
las gestiona NEXGESTION (NO este módulo): **prohibido** pedir o mostrar API keys. El módulo
consume el modelo de datos de esa API (Brand / Account / Post / Interaction / Capability)
a través del adaptador `includes/socialapi.php`.

**Principio rector — aislamiento total por cliente/marca:** toda vista, lista, búsqueda,
informe o acción va SIEMPRE filtrada por `marca_id` (marca activa) o agrupada por cliente.
Jamás mezclar datos de marcas de clientes distintos.

## 2. Convenciones (obligatorias)

- Slug: `gestor_rrss`. Vistas prefijo `rrss_`. Tablas prefijo `gr_`. IDs/JS/CSS prefijo `gr`.
- Root visual por vista/mount: `<div data-module-root="gestor_rrss" ...>`. Sin CSS global.
- Toda vista con `<script>` lleva `data-fragment-script` en el tag script y guard de
  delegación en `document` (HTMX reemplaza el DOM; no re-bindear nodos).
- Acciones staff: `require __DIR__.'/_guard.php'` + `gr_action_bootstrap(['view'=>...,'permission'=>...,'methods'=>[...]])`.
  Devuelven `['ok'=>bool,'error'=>?string,...]` (el router/core lo emite). NUNCA `echo json_encode` + return array
  (doble JSON). Si la acción emite su propio body (CSV/PDF/HTML), emite y `return;` sin array.
- Fetch JS a acciones: SIEMPRE añadir `&ajax=1` a la URL (contrato del core real).
  Usar el helper JS `grPost(url, data)` de `includes/ui.php`.
- La vista del `hx-post`/fetch DEBE ser exactamente la vista declarada de la acción en manifest.json.
- Enlaces/forms a documentos standalone (PDF imprimible, export, portal): `hx-boost="false" target="_blank"`.
- **SQL portable desde el principio** (MySQL de producción): `CURRENT_TIMESTAMP`, `CURRENT_DATE`,
  `substr(col,1,7)` para mes, y los helpers `gr_sql_*` de includes/helpers.php para todo lo demás
  (now, date_add, datediff, concat, month_expr). PROHIBIDO: `strftime`, `julianday`,
  `datetime('now')`, `date('now',...)`, `||` para concatenar en SQL.
- Fechas relativas: calcular el literal en PHP (`date('Y-m-d', strtotime('-30 days'))`) e inyectar como parámetro.
- Tailwind del core NO trae utilidades arbitrarias (`w-[768px]`, `pl-10`, grid avanzado) → estilos inline cuando haga falta.
- Iconos Lucide: `<i data-lucide="...">` + `grIcons()` ya se llama en carga y en `htmx:afterSwap` (ui.php).
- Charts: `<div data-crm-chart="apex" data-chart-config="<?= s(json_encode($cfg)) ?>" style="min-height:280px">`.
- Colores/branding de marca: usar `gr_brand_css($marca)` (variables CSS `--gr-primary/--gr-secondary`) y
  el shell `gr_shell_open($pdo, $ctx)` / `gr_shell_close()` que pinta cabecera con logo+colores+switcher de marca.
- s() para escapar SIEMPRE en HTML.

## 3. Marca activa y aislamiento

- `gr_active_brand($pdo): ?array` — devuelve la marca activa (fila gr_marcas + nombre cliente).
  Se guarda en `gr_ajustes` clave `active_brand_user_<user_id>`. `gr_set_active_brand($pdo,$id)`.
- Acción `marca_switch` (POST, vista rrss_panel) cambia la marca activa y el shell re-renderiza.
- TODA consulta de posts/cuentas/inbox/radar/analítica de marca lleva `WHERE marca_id = ?`.
- Vista agencia (rrss_panel, rrss_analitica modo agencia): agrupa por cliente, nunca mezcla.
- `gr_user_brands($pdo, $userId)` — marcas visibles para el usuario (tabla gr_asignaciones;
  si el usuario no tiene filas = ve todas, es admin/agencia).
- `gr_require_brand($pdo)` — para vistas que exigen marca activa: si no hay, render de selector y return.

## 4. Adaptador SocialAPI.AI — includes/socialapi.php

En producción NEXGESTION resuelve la conexión; en preview se SIMULA con datos deterministas.

```php
gr_api_available(): bool            // detecta conector del core (function_exists('socialapi_request') o core_settings)
gr_api_call($pdo, string $method, string $path, array $data = []): array
    // ['ok'=>bool,'data'=>...,'error'=>?string]. Si no hay conector → simulación (gr_api_simulate).
gr_api_publish($pdo, array $post, array $cuentas): array   // por cuenta: ['cuenta_id'=>..,'ok'=>..,'api_id'=>..,'error'=>..]
gr_api_validate($pdo, string $plataforma, array $payload): array  // dry-run: ['ok'=>bool,'warnings'=>[],'errors'=>[]]
gr_api_connect_url($pdo, array $marca, string $plataforma): string // URL flujo OAuth (simulada en preview)
gr_api_sync_inbox($pdo, int $marcaId): int                 // trae interacciones nuevas (simuladas) → gr_interacciones
gr_api_sync_metrics($pdo, int $marcaId): int               // métricas diarias → gr_metricas
```

La simulación usa `mt_srand(crc32(...))` con claves deterministas (marca+fecha) para que
los datos sean estables entre renders. La publicación simulada marca ~90% éxito (falla
determinista por cuenta para poder probar "parcial" y "reintentar").

## 5. Plataformas y formatos — includes/formats.php

`gr_platforms(): array` — catálogo estático: clave, nombre, icono lucide, color hex, capacidades
(publish, comments, dms, reviews, mentions), y si requiere selección de destino (facebook→página,
pinterest→tablero, google_business→ubicación).

Claves: `instagram, facebook, tiktok, youtube, linkedin, x, threads, pinterest, reddit, google_business, telegram, whatsapp`.

`gr_format_specs($pdo, $plataforma): array` — specs editables guardadas en gr_formatos.specs_json
(defaults en código): ratios, medidas, max_texto, max_hashtags, duración vídeo, recomendaciones.
Defaults según el prompt del cliente (IG feed 4:5 1080×1350, Reels 9:16 7-30s, X ≤280, Threads ≤500,
Pinterest 2:3 1000×1500, GBP 4:3 1200×900, etc.).

`gr_validate_post($pdo, $plataforma, array $payload): array` — dry-run local contra specs:
recorta/avisa por longitud de texto, nº hashtags, falta de media para plataformas que la exigen, etc.
`gr_adapt_text($pdo, $plataforma, string $texto, array $hashtags): array` — adaptación automática
(trunca con elipsis inteligente, limita hashtags, avisa).

## 6. Modelo de datos (tablas gr_*)

Ver db/install.sqlite.sql (fuente de verdad). Resumen:

- **gr_marcas**: client_id→clients, nombre, logo_url, icono_url, color_primario, color_secundario,
  sector, descripcion, tono (formal/cercano/ventas/divertido/inspirador/tecnico), idioma, web,
  contacto, audiencia, zona, hashtags_json, keywords_json, notas, estado (activa/pausada), api_brand_id.
- **gr_asignaciones**: user_id, marca_id (UNIQUE par). Sin filas para un user = acceso total.
- **gr_cuentas**: marca_id, plataforma, api_account_id, nombre_cuenta, handle, avatar_url,
  estado (conectada/expirada/desconectada), capacidades_json, destino_json (página/tablero/ubicación),
  followers, connected_at, expires_at. Facebook: hasta 5 filas (páginas) por marca.
- **gr_invitaciones**: marca_id, plataformas_json, token UNIQUE, email, estado (activa/usada/expirada/revocada),
  created_at, used_at, expires_at.
- **gr_posts**: marca_id, texto, link, ubicacion, tipo (imagen/video/carrusel/texto/story/reel),
  media_json (lista {url,tipo,thumb}), hashtags_json, menciones_json,
  estado (borrador/pendiente_aprobacion/rechazado/programado/publicando/publicado/parcial/fallido/cancelado),
  origen (manual/ia/csv/radar), scheduled_at, published_at, aprobacion_token, aprobacion_comentario,
  created_by, updated_at, created_at.
- **gr_post_destinos**: post_id, cuenta_id, estado (pendiente/publicando/publicado/fallido/retirado),
  texto_adaptado, api_result_id, error, published_at, validacion_json. UNIQUE(post_id,cuenta_id).
- **gr_interacciones**: marca_id, cuenta_id, plataforma, tipo (comentario/dm/resena/mencion), api_id,
  post_id NULL, autor, autor_avatar, texto, rating NULL (reseñas 1-5), sentimiento (positivo/neutro/negativo),
  estado (nueva/respondida/archivada), oculto 0/1, likeado 0/1, respuesta, respondido_por, respondido_at,
  ticket_id NULL, lead_id NULL, created_at. hilo_json para conversaciones DM.
- **gr_competidores**: marca_id, nombre, plataforma, handle, url, activo.
- **gr_comp_snapshots**: competidor_id, fecha, followers, posts_semana, engagement_rate,
  formatos_json, hashtags_json, top_post_json. UNIQUE(competidor_id,fecha).
- **gr_tendencias**: marca_id, tipo (hashtag/formato/sonido/tema), nombre, plataforma,
  tendencia (subiendo/estable/bajando), viral 0/1, volumen, relevancia 0-100, fecha, fuente.
- **gr_oportunidades**: marca_id, titulo, descripcion, tipo, origen (tendencia/gap/estacional/competidor),
  prioridad (alta/media/baja), estado (nueva/convertida/descartada), post_id NULL, payload_json, fecha.
- **gr_webhooks**: marca_id NULL (=agencia), nombre, url, eventos_json, secreto, activo, last_status, last_fired_at.
- **gr_webhook_log**: webhook_id, evento, payload_json, http_status, intentos, ok, created_at.
- **gr_eventos**: marca_id NULL, cuenta_id NULL, tipo (post.publicado/post.fallido/post.parcial/inbox.comentario/
  inbox.dm/inbox.resena/inbox.mencion/cuenta.conectada/cuenta.expirada/...), entidad, entidad_id, detalle, payload_json, created_at.
- **gr_reglas**: marca_id, nombre, disparador (comentario_negativo/resena_negativa/dm_intencion_compra/
  tendencia_viral/post_fallido), condiciones_json, accion (crear_ticket/crear_lead/notificar/generar_borrador/reintentar),
  params_json, activa, last_run_at.
- **gr_metricas**: cuenta_id, fecha, followers, alcance, impresiones, engagement, clics, publicaciones.
  UNIQUE(cuenta_id,fecha).
- **gr_formatos**: plataforma UNIQUE, specs_json (NULL = defaults de código).
- **gr_ajustes**: clave UNIQUE, valor. (marca activa por usuario, frecuencia radar, aprobación requerida, etc.)

`gr_evento($pdo, $tipo, $marcaId, $detalle, $payload=[], $cuentaId=null, $entidad=null, $entidadId=null)`
registra en gr_eventos Y dispara webhooks suscritos (gr_webhooks_fire) Y evalúa reglas (gr_rules_eval).

## 7. Vistas (12) y qué contiene cada una

| id | file | Contenido |
|---|---|---|
| rrss_panel | panel.php | AGENCIA: KPIs globales (clientes, marcas, cuentas, posts del periodo, pendientes inbox, alertas), cards por CLIENTE con sus marcas dentro (logo, colores, nº cuentas por plataforma con icono+estado, salud). Botones: Nueva marca, Entrar en marca (switch+ir a rrss_marca), buscador/filtros cliente/plataforma/estado, export. |
| rrss_marca_form | marca_form.php | Alta/edición de marca: todos los campos de branding (§6 gr_marcas), selector cliente CRM, color pickers, tags (hashtags/keywords), preview visual en vivo de la identidad. |
| rrss_marca | marca.php | HUB de la marca activa: cabecera brandeada grande, salud de cuentas, próximos posts, inbox pendiente, mini-métricas 30d, oportunidades nuevas, accesos a todo. |
| rrss_cuentas | cuentas.php | Grid de las 12 plataformas para la marca activa (conectada/no/expirada, avatar, capacidades como badges), selección de destino (página FB/tablero Pinterest/ubicación GBP), invitaciones (crear con link copiable, listar, revocar), conectar/reconectar/desconectar. |
| rrss_posts | posts.php | Lista de publicaciones de la marca: filtros estado/plataforma/tipo/origen/fechas, badges de destino por plataforma con estado por cuenta, acciones fila (editar, duplicar, reintentar, cancelar, retirar, eliminar, enviar a aprobación), import CSV con dry-run, export. |
| rrss_post_form | post_form.php | COMPOSER: editor texto+media (subida FilePond o URL)+link+menciones+hashtags+ubicación, selector multi-cuenta con chips por plataforma, PREVIEWS reales por plataforma (mockup a escala con avatar/nombre), validación dry-run en vivo con warnings por red, adaptación automática texto/hashtags por red (editable por pestaña), IA (generar texto/hashtags según tono de marca), publicar ahora / programar / borrador / enviar a aprobación. |
| rrss_calendario | calendario.php | Calendario MENSUAL (+semana/día) de la marca activa, celdas con mini-cards de posts (color por estado, iconos plataformas), drag&drop para mover fecha (post_move), clic en día → nuevo post con fecha precargada (contenido manual: imagen/carrusel/video), export ICS/CSV. |
| rrss_inbox | inbox.php | Bandeja unificada de la marca: lista con filtros (plataforma/tipo/estado/sentimiento), panel de detalle (hilo DM, comentario con contexto de post, reseña con estrellas), responder (manual o borrador IA editable), ocultar/like/eliminar/responder-privado según capacidad, archivar, marcar leída, crear Ticket/Lead. Resumen reseñas (media, total). |
| rrss_radar | radar.php | Competidores (CRUD + snapshots: followers, ritmo, formatos, hashtags top), comparación "tú vs competencia" con evolución, tendencias con etiqueta subiendo/estable/bajando y flag viral, huecos (gap), sugerencias estacionales, panel "Oportunidades ahora" con botón convertir en borrador programado (opp_to_post), config frecuencia/zona/competidores. |
| rrss_analitica | analitica.php | Dos modos: AGENCIA (todo por cliente: marcas, cuentas y estado, posts periodo, pendientes, alertas) y MARCA (followers+crecimiento, alcance/impresiones/engagement, top posts, tasa/tiempo de respuesta, vs competencia, reseñas). Charts líneas/barras/pie. Periodo 30d por defecto + filtros día/semana/mes/año/rango + plataforma. Export Excel/CSV/PDF. |
| rrss_automatizacion | automatizacion.php | Webhooks salientes (CRUD, eventos suscritos, probar, log de entregas con reintentos), registro de eventos unificado (filtros+export), reglas internas no-code (si X → Y) con activar/desactivar y última ejecución, documentación de triggers/acciones para n8n/Make/Zapier (URL del webhook entrante pública). |
| rrss_ajustes | ajustes.php | Formatos por red EDITABLES (specs por plataforma, reset a defaults), preferencias del módulo (aprobación obligatoria, frecuencia radar, idioma por defecto), asignaciones usuario↔marca. |

Navegación: sidebar propio del módulo (router preview) + dentro del shell `gr_shell_open` tabs de la marca activa.

## 8. Acciones (por vista — binding EXACTO del manifest)

Prefijo de id NO hace falta; el binding vista→acción sí. Métodos POST salvo indicado.

- rrss_panel: `marca_switch`, `marcas_export` (GET, emite CSV/XLS), `panel_data` (GET JSON KPIs).
- rrss_marca_form: `marca_save`, `marca_delete`, `cliente_quick_create`.
- rrss_marca: `marca_resumen_data` (GET JSON).
- rrss_cuentas: `cuenta_connect`, `cuenta_reconnect`, `cuenta_disconnect`, `cuenta_destino_save`,
  `invite_create`, `invite_revoke`, `cuentas_refresh`.
- rrss_posts: `post_delete`, `post_duplicate`, `post_retry`, `post_cancel`, `post_unpublish`,
  `post_request_approval`, `posts_import_csv` (dry_run flag), `posts_export` (GET emite),
  `post_publish_now` (desde lista).
- rrss_post_form: `post_save` (borrador/programado/publicar según submit), `post_validate` (GET/POST JSON dry-run),
  `post_media_upload`, `ia_generate` (texto/hashtags/idea segun tono marca), `ia_adapt` (adaptación por red, JSON).
- rrss_calendario: `post_move` (drag&drop nueva fecha, JSON), `calendario_export` (GET emite ICS/CSV),
  `calendario_data` (GET JSON eventos del mes).
- rrss_inbox: `inbox_reply`, `inbox_ai_draft` (JSON), `inbox_hide`, `inbox_like`, `inbox_delete`,
  `inbox_private_reply`, `inbox_read`, `inbox_archive`, `inbox_sync`, `inbox_create_ticket`, `inbox_create_lead`.
- rrss_radar: `comp_save`, `comp_delete`, `radar_refresh`, `radar_config_save`, `opp_to_post`, `opp_dismiss`.
- rrss_analitica: `ana_data` (GET JSON), `ana_export` (GET emite Excel/CSV/PDF).
- rrss_automatizacion: `wh_save`, `wh_delete`, `wh_toggle`, `wh_test`, `regla_save`, `regla_delete`,
  `regla_toggle`, `eventos_export` (GET emite).
- rrss_ajustes: `formato_save`, `formato_reset`, `ajustes_save`, `asignacion_save`, `asignacion_delete`.

Permisos por vista: `ver, crear, editar, eliminar, gestionar` (gestionar = ajustes/automatización/conexiones).

## 9. Públicos (public/*.php — autocontenidos, bootstrap propio, Same-Origin en mutaciones)

- `gestor-rrss/invite` → public/invite.php — página pública de invitación (token): el cliente ve
  la marca (branding) y "conecta" sus plataformas (flujo OAuth simulado en preview → marca la
  invitación usada y crea gr_cuentas). Aislada: solo la marca del token.
- `gestor-rrss/aprobar` → public/aprobar.php — aprobación de post por token: preview del post por
  plataforma + Aprobar/Rechazar con comentario.
- `gestor-rrss/webhook` → public/webhook.php — endpoint ENTRANTE (SocialAPI.AI / n8n): registra
  evento y procesa (firma con secreto opcional en gr_ajustes).
- `gestor-rrss/status` → public/status.php — salud del módulo (tablas, recuentos) con token opcional.

URLs públicas SIEMPRE via `app_public_url('gestor-rrss/invite', [...])` (fallback en helpers.php).

## 10. Jobs diarios (includes/jobs.php → gr_run_daily_jobs)

Idempotentes por día (clave en gr_ajustes `jobs_last_run`): publicar programados vencidos
(via gr_api_publish), sync métricas diarias, snapshots competidores, refrescar tendencias/oportunidades
(según frecuencia config), expirar invitaciones y marcar cuentas con token caducado (→ evento + notificación),
evaluar reglas pendientes.

## 11. Seed de preview (db/seed.preview.php, guard: 1 marca ya existe → return)

Datos demo RICOS y coherentes: 2-3 clientes core (reutilizar existentes + crear si faltan),
3 marcas con branding completo y colores distintos (p.ej. restaurante andaluz, clínica dental,
tienda de moda), 4-6 cuentas por marca en distintos estados, ~25 posts en todos los estados
repartidos ±30 días (con media placeholder via https://picsum.photos NO — sin red: usar
data-URIs SVG generados o rutas assets), ~40 interacciones variadas (comentarios/DMs/reseñas con
rating/menciones, sentimientos), competidores con 30 días de snapshots, tendencias y oportunidades,
métricas 30 días por cuenta, 1-2 webhooks + log, 2-3 reglas, invitación activa y usada.

## 12. Checklist de cierre (Ola de verificación)

1. `php -l` en todo el módulo = 0 errores.
2. Barrido render de las 12 vistas (harness CLI, un proceso por vista) = 0 warnings/fatales.
3. Flujo estrella: crear marca → conectar cuentas → post multi-red con validación → programar →
   ver en calendario → mover drag&drop → publicar (parcial) → reintentar → inbox responder +
   crear ticket → radar opp_to_post → analítica con datos → export.
4. Greps de portabilidad: `strftime|julianday|datetime\('now'|date\('now'` = 0 fuera de helpers;
   `\|\|` concat en SQL = 0; `target="_blank"` sin `hx-boost="false"` = 0.
5. Audit binding: `view=` de cada hx-post/fetch coincide con la vista declarada de la acción en manifest.
6. README.md + CHANGELOG.md + BITACORA.md actualizados.
