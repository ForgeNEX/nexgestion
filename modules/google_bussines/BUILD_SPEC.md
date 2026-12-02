# GOOGLE BUSINESS · Gestión de fichas de Google Business Profile
## BUILD SPEC — contrato de generación (leer ANTES de escribir código)

Módulo NEXGESTION slug `google_bussines`, prefijo de vistas `gb_`, prefijo de
tablas `gb_`, prefijo de funciones `gb_`. UI 100% en español. Formatos es-ES:
fechas `DD/MM/YYYY` (`gb_date_es`), números `1.500` (`gb_num`). En BD siempre
ISO (`Y-m-d`) y decimales con punto.

Propósito: gestionar de forma centralizada UNA o MUCHAS fichas de Google
Business Profile (Google Maps/Búsqueda) desde el CRM — datos, horarios, fotos,
publicaciones, reseñas/preguntas, SEO local y radar de competencia — en modo
multi-cuenta (agencia) y con conectividad flexible (OAuth API / agencia /
manual) e IA configurable por varios métodos.

**IMPORTANTE — entorno sin APIs reales:** el preview no tiene acceso a la API
de Google Business ni a APIs SEO. Toda "sincronización" y "análisis en vivo"
se SIMULA de forma determinista y creíble sobre los datos de BD (y así queda
además demostrable). La arquitectura debe dejar el punto de enchufe claro
(funciones `gb_sync_*` en cuenta_sync, drivers de fuente en includes/radar.php)
para conectar los métodos reales sin reconstruir el módulo.

**Referencia de patrones (LEER estos ficheros como plantilla, son el estándar):**
- `/workspace/flota/views/panel.php` y `/workspace/flota/views/vehiculo.php` (estilo de listado y detalle)
- `/workspace/correduria_seguros/views/renovaciones.php` (listado con filtros+export+partial)
- `/workspace/google_bussines/includes/ui.php` (componentes gb_*: úsalos SIEMPRE)
- `/workspace/google_bussines/includes/helpers.php` (catálogos y utilidades; NO redefinir)
- `/workspace/google_bussines/includes/ai.php` (capa IA: usar SOLO gb_ai_generate / gb_ai_disponible)
- `/workspace/google_bussines/includes/export.php` (gb_export_emit / gb_export_menu / gb_export_period / gb_pdf_shell)
- `/workspace/EXTERNAL_DEV_GUIDE.md` y `/workspace/STACK_CORE_UI.md`

## Reglas duras

1. **NO implementar roles/permisos/seguridad propios**: el core los provee. Las
   vistas llaman `gb_require('ver')` (stub en `includes/permissions.php`); las
   acciones abren con:
   ```php
   require_once __DIR__ . '/_guard.php';
   $guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.editar'], ['POST']);
   if (!$guard['ok']) return $guard;
   require_once __DIR__ . '/../includes/helpers.php';
   ```
2. **Contrato de acciones del router** (`/workspace/router.php`):
   - Acción que devuelve `array` → flash o JSON según cliente. Para fetch JS usar
     SIEMPRE `gbPost(url, data, cb)` de ui.php (añade `ajax=1` y Accept JSON).
   - Acción que emite su propio body (CSV/streaming/HX-Redirect) → `return;`
     (no-array) tras emitir. NUNCA `echo json_encode(...)` + `return array`.
   - Éxito de formulario de página completa → `header('HX-Redirect: router.php?view=gb_listing&id=N&saved=1'); return;`
     Errores de validación → `return ['errors'=>[campo=>msg], 'old'=>$_POST]` y la
     vista pinta errores inline con `gb_field_error()` + repobla con `old`.
   - Al final conviene `return gb_action_respond([...])` para respuestas JSON robustas.
3. **Vistas**: docblock inicial, luego
   `require_once __DIR__ . '/../includes/ui.php';` (+ `export.php`/`ai.php` si aplica),
   `gb_require('ver');`, `$flash = $module_action_result ?? null;` +
   `echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();`.
   Sin `require db.php` ($pdo es global). Root: `<div data-module-root="google_bussines">`.
4. **Listados**: búsqueda en tiempo real sin perder foco → form de filtros FUERA
   de la región, `hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"`
   hacia `router.php?view=gb_XXX&partial=table`, target `#gb-XXX-region`,
   swap outerHTML. Si `($_GET['partial']??'')==='table'` la vista renderiza SOLO
   la región y `return;`. Paginación `gb_pagination()` (25/pág), orden `gb_th()`,
   chips `gb_chips()`, vacío `gb_empty()`.
5. **JS**: delegación de eventos en `document`, guards
   `if (window.__gbXInit) return; window.__gbXInit = true;`, scripts con
   `<script data-fragment-script="gb-...">`. Alpine para estado local. Iconos
   lucide `<i data-lucide="...">` (gb_shared_js ya re-crea iconos tras cada
   swap; NO bindear `:data-lucide` con Alpine). Enlaces a documento standalone
   (export PDF, descargas): `hx-boost="false" target="_blank"` SIEMPRE.
6. **SQL portable**: PROHIBIDO `datetime('now')`, `date('now')`, `strftime(`,
   `julianday(`, `||` concatenación en SQL. Usar `gb_sql_now($pdo)`,
   `gb_sql_today($pdo)`, `gb_sql_month_expr`, `gb_sql_datediff`, `gb_sql_concat`.
   Timestamps de INSERT/UPDATE: pasar `date('Y-m-d H:i:s')` desde PHP como bind.
7. **php -l limpio** en todo fichero. Sin mbstring (solo mb_substr/mb_strlen del
   polyfill). No usar `php -S` (probar con harness CLI `php -r`, ver §Verificación).
8. **Historial**: toda mutación relevante de una ficha llama
   `gb_historial_log($listingId, $tipo, $campo, $old, $new)` o `gb_historial_diff()`.
   Tipos: campo | horario | foto | post | review | conexion | sistema.
9. **Soft delete** en gb_cuentas y gb_listings (`deleted_at`); TODAS las
   consultas filtran `deleted_at IS NULL` (salvo historial).
10. **Confirmación** antes de destructivas con `gbConfirm(msg, cb)`.
    Toasts: `gbToast(msg, type)` o flash del router.
11. **Modo manual → tareas**: si `gb_listing_es_manual($id)` y se guardan
    cambios de datos/horarios/posts/fotos, crear además `gb_tarea_crear()` con
    el checklist de qué aplicar a mano en Google (origen 'cambio') y avisar en
    el toast («cambios guardados; añadidos a tareas pendientes»).
12. **Completitud**: tras cualquier mutación que la afecte (datos, horarios,
    fotos, posts, reviews) llamar `gb_completitud_refresh($listingId)`.
13. **IA**: SOLO vía `gb_ai_generate($tarea, $prompt, $ctx)` de includes/ai.php
    ($tarea: posts|reviews|seo). Si `gb_ai_disponible()===false`, las vistas
    ocultan los botones IA (mostrar hint «IA desactivada en Configuración»).
    El modo 'auto' (gb_listings.modo_ia) SOLO se aplica a reseñas 4-5★.
14. **Ficha activa (switcher global)**: todas las vistas de trabajo (posts,
    fotos, reviews, seo, radar) operan sobre `gb_listing_activo()` y muestran
    el selector `gb_listing_selector()` (ui.php — lo crea la ola 1B) en la
    cabecera; cambiar de ficha = navegar a la misma vista con `&listing_id=N`
    (y la acción `listing_activo` persiste la elección).

## Esquema (db/install.sqlite.sql — leerlo ENTERO antes de codificar)

18 tablas `gb_*`: cuentas, sync_log, listings, historial, horarios,
horarios_especiales, posts, fotos, reviews, preguntas, keywords, rankings,
competidores, competidor_historial, radar_config, radar_runs, alertas,
recomendaciones, tareas, metricas. Catálogos de claves en helpers.php
(gb_metodos_conexion, gb_estados_cuenta, gb_estados_listing, gb_tipos_post,
gb_estados_post, gb_botones_post, gb_categorias_foto, gb_tendencias,
gb_tipos_recomendacion, gb_tonos_marca, gb_atributos, gb_categorias_negocio).

## Reparto por olas (vistas + sus acciones del manifest)

**OLA 1A — cuentas.php (gb_cuentas) + tareas.php (gb_tareas)** · Sección 1:
- cuentas.php: tabla de conexiones (nombre, método con chip, cuenta Google,
  cliente CRM, nº fichas vinculadas, estado con chip, salud del token
  (gb_countdown_chip sobre token_expira), último sync gb_ago) + agrupado por
  cliente (modo agencia: toggle "agrupar por cliente"). Wizard **[Añadir
  conexión]** en modal Alpine de 2 pasos: 1) elegir método (3 tarjetas con
  icono+explicación) 2) formulario según método (oauth/agencia: email Google +
  nombre + cliente + grupo ubicaciones + botón "Autorizar con Google" que
  SIMULA el OAuth → estado conectada, token_expira +60 días; manual: solo
  nombre/cliente/notas → estado manual). Acciones: cuenta_save, cuenta_delete
  (confirmación; aviso si tiene fichas), cuenta_reconnect (renueva token
  simulado +60d, log en gb_sync_log tipo reconnect, estado→conectada),
  cuenta_sync (simula pull: toca ultimo_sync, log 'ok', refresca completitud
  de sus fichas y genera 0-2 reviews/metricas del día si faltan — creíble),
  cuenta_export (CSV con gb_export_emit, filtros estado/cliente).
- tareas.php: checklist "pendiente de aplicar en Google" — lista con filtros
  (estado, ficha, origen), checkbox aplica/desaplica (tarea_toggle), alta
  manual (tarea_save), tarea_delete, tareas_export. KPI arriba: pendientes por
  cuenta manual.

**OLA 1B — listings.php (gb_listings) + listing.php (gb_listing)** · Sección 2+3:
- Crear ANTES en includes/ui.php la función `gb_listing_selector(string $view)`:
  dropdown Alpine con buscador que lista gb_listings_activos() con su cuenta,
  marca la activa (gb_listing_activo()) y al elegir navega a
  `router.php?view=$view&listing_id=N` (htmx hx-get a #main-content igual que
  el sidebar) y hace gbPost a listing_activo para persistir.
- listings.php: tabla (negocio, cliente CRM, categoría, estado ficha chip,
  completitud gb_completitud_bar, última actualización, método de conexión de
  su cuenta) + filtros cliente/estado/completitud(rangos)/método + búsqueda
  tiempo real + orden + paginación 25. Botones: Nueva ficha (modal o sección
  del detalle), Importar CSV (modal 2 pasos: plantilla listing_import_template
  + preview listing_import_preview + commit), Exportar (listing_export).
  Indicador salud: iconos de alerta por ficha (horarios sin confirmar festivo
  próximo, sin fotos recientes >60d, reseñas sin responder, sin posts >30d) —
  helper local en la vista.
- listing.php (`?id=N`): cabecera (nombre, chips estado/verificada, completitud
  con desglose de faltantes en popover, cuenta y cliente, botones) + pestañas
  (Alpine, `&tab=`): **Datos** (formulario completo NAP, categorías
  (principal select con gb_categorias_negocio + texto libre; secundarias
  chips), web, descripción con contador, atributos multi-chip, zona servicio,
  verificado, tono_marca/idioma/modo_ia; listing_save con errores inline y
  tareas si manual), **Horarios** (Sección 3: grid semanal 7 días × 2 franjas
  con "cerrado" y copiar-al-resto; horario_save graba los 7 de golpe; bloque
  horarios especiales: tabla fecha/nombre/cerrado-o-franja + alta con fecha
  futura + horario_especial_delete; AVISO de festivos próximos
  (gb_festivos_proximos(30)) sin horario especial con botón "confirmar
  horario" → horario_especial_confirmar crea la fila propuesta), **Historial**
  (tabla gb_historial DESC con chip por tipo). Los tabs Fotos/Posts/Reseñas/SEO
  enlazan a sus vistas con la ficha activa (no duplicar contenido).
- listing_save vive en la vista gb_listings del manifest pero se usa desde
  ambas vistas (el router resuelve por prefijo gb_, funciona igual).

**OLA 1C — db/seed.preview.php**: guard por fila concreta (cuenta con
google_email 'agencia@inteligenciasevilla.com'), NO por COUNT. Crear: 3-4
clientes CRM si faltan (lastInsertId SIEMPRE, nunca ids fijos); 3 cuentas (1
agencia OAuth conectada con 4 fichas de 3 clientes, 1 oauth expirada con 1
ficha, 1 manual con 1 ficha); 6 fichas españolas creíbles de sectores variados
(peluquería canina Sevilla, cafetería, clínica dental, inmobiliaria, taller,
restaurante) con datos NAP completos a medias (completitudes variadas);
horarios semanales + 1-2 especiales; 8-12 posts en estados variados (algunos
programados a futuro, 1 error); 12-18 fotos = SVGs a disco en storage/fotos/
(gb_svg_placeholder o SVG propio por categoría/color) en categorías variadas +
2 sugeridas (origen 'sugerencia', estado 'sugerida', sugerida_por
'gestion_obras'); 20-30 reseñas (ratings variados, mitad respondidas, alguna
1-2★ sin responder); 6-10 preguntas (2 FAQ); 4-6 keywords por ficha principal
con 60-90 días de gb_rankings (evolución creíble con tendencia); 3-5
competidores por ficha principal con 8-12 semanas de gb_competidor_historial;
gb_radar_config para todas; 1 radar_run histórico con resumen; alertas (2-3 no
leídas) y 5-8 recomendaciones en estados variados con puntuacion; tareas
pendientes para la cuenta manual; gb_metricas: 90 días para las 6 fichas
(tendencias distintas por ficha, con estacionalidad semanal). Al final:
gb_completitud_refresh de cada ficha. Fechas SIEMPRE relativas a date() de PHP.

**OLA 2A — posts.php (gb_posts)** · Sección 4: cabecera con
gb_listing_selector + toggle vista lista ⇄ calendario (Alpine, localStorage).
Lista: tabla con imagen mini, tipo chip, título, botón CTA, fechas, estado
chip, acciones (editar modal, post_publicar, post_duplicar, post_delete).
Calendario mensual propio (grid 7×5-6, PHP+Alpine, navegación mes anterior/
siguiente vía recarga con &mes=YYYY-MM): pastillas de posts por día según
fecha_programada/publicado con color por estado; clic → modal edición.
Editor en modal grande: tipo, título, texto (contador 1500), imagen (upload o
elegir de gb_fotos de la ficha, o generar con post_ia_imagen → SVG), botón CTA
+ URL, rango fechas (oferta/evento), programación (fecha+hora) y **[Aplicar a
varias fichas]** (post_multi: checkboxes de fichas → clona el post con
grupo_uuid común). Botón ✨IA (post_ia_texto con tema + tipo → rellena texto).
post_publicar: estado→publicado + fecha_publicado ahora + tarea si manual +
historial. posts_export: CSV calendario por rango. Un "job" ligero al cargar
la vista: posts programados con fecha_programada <= ahora → publicado
(simulación del publicador; anotar en historial 'post').

**OLA 2B — fotos.php (gb_fotos)** · Sección 5: cabecera con selector de ficha.
Grid por categorías (tabs o secciones gb_categorias_foto) con lightbox simple,
subida múltiple drag&drop (foto_upload con categoría), cambiar categoría
(foto_categoria), programar subida (foto_programar: fecha futura → estado
programada; al cargar la vista, las programadas vencidas pasan a 'subida' —
simulación), eliminar. Bloque "Sugerencias de otros módulos": fotos estado
'sugerida' con botones aceptar/rechazar (foto_sugerencia). foto_ver streamea
con gb_storage_path (validar escape; Content-Type de la fila; return;).

**OLA 2C — reviews.php (gb_reviews)** · Sección 6: cabecera selector ficha +
tabs Reseñas | Preguntas. Bandeja de reseñas: cards con avatar-inicial,
estrellas gb_stars, fecha, texto, estado respondida; filtros estrellas/fecha/
respondida + búsqueda; KPIs (media, total, % respuesta, tiempo medio de
respuesta). Responder inline (textarea desplegable): review_responder (guarda
respuesta + fecha + origen manual/ia + historial + completitud). Botón ✨
borrador IA (review_ia_borrador → gb_ai_generate('reviews') con la fila; el
usuario aprueba/edita SIEMPRE antes de enviar — modo sugerir y aprobar; si la
ficha tiene modo_ia='auto' Y rating>=4, botón extra "responder automático" que
guarda directamente con origen 'auto'). Reseña 1-2★: botón **[Crear ticket]**
(review_ticket → gb_core_ticket_create, guarda ticket_id, chip "ticket #N").
Preguntas: lista Q&A, responder (pregunta_responder, con borrador IA
pregunta_ia_borrador), publicar FAQ propia (pregunta_save con es_faq=1),
pregunta_delete. reviews_export CSV.

**OLA 3A — seo.php (gb_seo)** · Sección 7: cabecera selector ficha. Bloque
keywords: tabla (keyword, volumen, tendencia chip, dificultad barra, posición
actual + delta vs anterior con flecha color, viral/gap badges) + alta
(keyword_save) + keyword_delete + **[Actualizar posiciones]** (keyword_track:
simula medición del día — desplaza posición ±1-2 con sesgo por tendencia,
graba gb_rankings hoy y actualiza posicion/posicion_anterior). Gráfica
Apache ECharts líneas de evolución (gb_rankings 90d, eje Y invertido, una serie
por keyword, selector). Bloque competidores: tabla comparativa "tú vs ellos"
(rating, nº reseñas, posts/mes, completitud — fila propia resaltada) +
competidor_save/delete/toggle + gráfica barras comparativa. Bloque
"Sugerencias IA" (gb_ai_generate('seo') con datos reales → texto; cachear en
el render, no en BD). seo_export CSV keywords+posiciones.

**OLA 3B — radar.php (gb_radar) + includes/radar.php** · Sección 9. Motor en
includes/radar.php con DRIVERS de fuente (arquitectura enchufable):
`gb_radar_fuentes()` = [api_google=>…, api_seo=>…, ia_web=>…] cada una con
'disponible' (api_* false salvo clave configurada; ia_web true si
gb_ai_disponible) y `gb_radar_run($listingId, $forzar=false)` que: respeta
frecuencia de gb_radar_config (diaria/semanal/manual) salvo $forzar; genera
snapshot de competidores (evolución determinista pequeña por semana:
mt_srand con crc32(competidor+semana) para reproducibilidad), detecta 0-1
competidor nuevo si hay hueco (detectado_auto=1), actualiza keywords (tendencias,
1-2 keywords gap/estacionales nuevas según mes actual — gb_festivos y
temporada), recalcula puntuacion de oportunidades, crea gb_alertas por
movimientos relevantes (subida reviews competidor >15%, keyword nueva de
competidor, posición propia cae >3) y 3-6 gb_recomendaciones accionables
priorizadas, y guarda gb_radar_runs con resumen en lenguaje natural
(gb_ai_generate('seo') con los datos del análisis). AL CARGAR la vista radar:
si frecuencia≠manual y ultimo_analisis vencido → gb_radar_run automático
(esto ES el "radar de fondo" del preview; en producción el core puede llamar
gb_radar_run desde su cron — documentar en README).
Vista radar.php: cabecera selector + botones [Analizar ahora] (radar_analyze
→ gb_radar_run forzado, devuelve resumen) y [Configurar radar] (modal:
frecuencia, radio, zona, fuentes checkbox con estado disponible/no, máx
competidores → radar_config_save). Panel "Oportunidades ahora mismo": top 5-10
recomendaciones por puntuacion con botones [Convertir en tarea]
(radar_rec_tarea → gb_tarea_crear origen 'radar' + estado tarea) / [Convertir
en post] (radar_rec_post → gb_posts borrador con texto IA + estado post) /
descartar. Bloque alertas (no leídas resaltadas, alerta_leida / alertas_leidas).
Bloque "tú vs competencia" con evolución (Apache ECharts líneas: reviews propias
vs 2 competidores en el tiempo). Historial de análisis (gb_radar_runs con
resumen expandible) + [Informe] (radar_informe → informe semanal IA, modal o
gb_pdf_shell imprimible hx-boost="false" target="_blank"). radar_export CSV
competidores+keywords.

**OLA 3C — dashboard.php (gb_dashboard) + config.php (gb_config)** · Dashboard:
filtro periodo (día/semana/mes/año/rango custom, default 30d) + filtro
cliente/ficha; KPIs: nº fichas y estado conexiones, completitud media, vistas/
clics/llamadas/rutas del periodo (gb_metricas, con delta vs periodo anterior),
posts publicados y fotos subidas del mes, rating medio + nº reseñas + tiempo
medio de respuesta, keywords en top-3. Gráficas Apache ECharts: líneas interacción
diaria (4 series), líneas evolución ranking medio, barras comparativa entre
fichas (o vs competidores de la activa). Resumen IA en lenguaje natural del
periodo (gb_ai_generate('seo') con los KPIs — «Este mes tu ficha recibió un
20% más de llamadas…»). dash_data (GET) devuelve JSON para redibujar gráficas
al cambiar periodo sin recargar (fetch con Accept JSON). Tarjetas de alertas
de salud (fichas <60% completitud, reseñas sin responder, tokens caducados →
link a cada vista).
Config: tarjetas — **IA** (Sección 8: proveedor (gb_ai_proveedores + modo
off), claves API por proveedor (input password, solo se guarda si no vacío),
modelo por tarea (selects), test de conexión ia_test (llama gb_ai_generate
'seo' con prompt corto y muestra resultado+proveedor), modo IA por defecto y
recordatorio de que tono/idioma/modo se afinan por ficha), **Radar** (valores
por defecto para fichas nuevas), **Empresa/marca** (gb_empresa_nombre/logo
para informes PDF) → config_save / ia_config_save.

**Mounts/hooks/public** (cierre, los hace el orquestador): sidebar_link,
dashboard_widget (KPIs mini + alertas), client_panel (fichas del cliente del
contexto con completitud y rating), config_button, hooks/ai_customer_context
(texto plano: fichas del cliente, rating, reseñas pendientes),
public/status.php (JSON {ok, module, version, tables} con recuento portable
information_schema/sqlite_master).

## Verificación por fichero antes de darlo por hecho

`php -l` + render CLI:
```bash
cd /workspace && php -r '$_GET["view"]="gb_cuentas"; require "router.php";' >/dev/null
```
(con `id`/`listing_id`/`tab`/`partial` según la vista) — 0 warnings/notices/
errores en stderr. Acciones: probarlas con `php -r` montando $_POST/$_GET e
`include` del router en scope GLOBAL (no dentro de función: $pdo es global).
