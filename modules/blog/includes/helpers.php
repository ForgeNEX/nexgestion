<?php
/**
 * BLOG · helpers compartidos (prefijo bg_).
 * Incluido por vistas, acciones y endpoints públicos. No asume sesión.
 */

if (defined('BG_HELPERS_LOADED')) return;
define('BG_HELPERS_LOADED', 1);

// Tamaño máximo de imagen que admite el módulo (propio, aparte del límite
// real del servidor en upload_max_filesize/post_max_size, que este código
// no puede cambiar: si el servidor tiene un tope menor, seguirá aplicando).
define('BG_UPLOAD_MAX_MB', 25);
define('BG_UPLOAD_MAX_BYTES', BG_UPLOAD_MAX_MB * 1024 * 1024);

// Polyfills mbstring (el PHP del preview no trae ext-mbstring)
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $len = null, string $enc = 'UTF-8'): string {
        return iconv_substr($s, $start, $len ?? iconv_strlen($s, $enc), $enc) ?: '';
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, string $enc = 'UTF-8'): int { return (int)iconv_strlen($s, $enc); }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $s): string { return strtolower($s); }
}

// ═══════════════════════════════════════════════════════════════════════════
// ESQUEMA: autoinstalación defensiva
// El core crea las tablas al ACTIVAR el módulo. Si eso no ocurrió (módulo
// copiado en disco sin instalar, instalación fallida, base restaurada…), las
// vistas consultaban tablas inexistentes y el core devolvía un 500 opaco.
// Aquí lo detectamos y aplicamos el install SQL del propio módulo; si no se
// puede (p.ej. el usuario de BD no tiene CREATE), la UI muestra un aviso
// legible en vez de reventar.
// ═══════════════════════════════════════════════════════════════════════════

/** true si el esquema del módulo está operativo (instalándolo si hace falta). */
function bg_ensure_schema(?PDO $pdo = null): bool {
    static $done = null;
    if ($done !== null) return $done;

    $pdo = $pdo ?: ($GLOBALS['pdo'] ?? null);
    if (!$pdo instanceof PDO) return $done = false;

    $probe = static function (PDO $p): bool {
        try { $p->query('SELECT 1 FROM blog_blogs LIMIT 1'); return true; }
        catch (Throwable $e) { return false; }
    };
    if ($probe($pdo)) { bg_ensure_post_show_cols($pdo); return $done = true; }

    $file = dirname(__DIR__) . '/db/install.' . (bg_is_mysql($pdo) ? 'mysql' : 'sqlite') . '.sql';
    if (!is_file($file)) return $done = false;

    try {
        $sql = (string)file_get_contents($file);
        $sql = (string)preg_replace('/^\s*--.*$/m', '', $sql);   // fuera comentarios de línea
        foreach (explode(';', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') $pdo->exec($stmt);                  // todo es CREATE … IF NOT EXISTS
        }
    } catch (Throwable $e) {
        error_log('[blog schema] no se pudo instalar el esquema: ' . $e->getMessage());
    }
    $ok = $done = $probe($pdo);
    if ($ok) bg_ensure_post_show_cols($pdo);
    return $ok;
}

/**
 * Migración incremental: blogs ya instalados antes de v1.4 no tienen las
 * columnas show_title/show_excerpt/show_hashtags (CREATE TABLE IF NOT EXISTS
 * no las añade a una tabla que ya existe). ALTER TABLE idempotente: se
 * ignora el error si la columna ya está (duplicate column, distinto código
 * entre MySQL y SQLite).
 */
function bg_ensure_post_show_cols(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = bg_is_mysql($pdo)
            ? array_column($pdo->query('SHOW COLUMNS FROM blog_posts')->fetchAll(PDO::FETCH_ASSOC), 'Field')
            : array_column($pdo->query('PRAGMA table_info(blog_posts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    } catch (Throwable $e) {
        return;
    }
    $type = bg_is_mysql($pdo) ? 'TINYINT(1)' : 'INTEGER';
    foreach (['show_title', 'show_excerpt', 'show_hashtags'] as $col) {
        if (in_array($col, $cols, true)) continue;
        try { $pdo->exec("ALTER TABLE blog_posts ADD COLUMN {$col} {$type} NOT NULL DEFAULT 1"); }
        catch (Throwable $e) { /* ya existe o carrera con otra petición: ignorar */ }
    }
}

/** Aviso HTML cuando el esquema no está disponible (en vez de un 500). */
function bg_schema_notice(): string {
    return '<div data-module-root="blog" class="p-4">'
         . '<div style="max-width:620px;margin:24px auto;padding:22px;border:1px solid #fde68a;background:#fffbeb;border-radius:14px">'
         . '<p style="margin:0 0 8px;font-size:15px;font-weight:700;color:#92400e">El módulo Blogs no está instalado</p>'
         . '<p style="margin:0 0 6px;font-size:13px;color:#78350f;line-height:1.5">'
         . 'Sus tablas no existen en esta base de datos y no se han podido crear automáticamente '
         . '(normalmente porque el usuario de base de datos no tiene permiso <code>CREATE TABLE</code>).</p>'
         . '<p style="margin:0;font-size:13px;color:#78350f;line-height:1.5">'
         . 'Solución: activa el módulo <strong>Blogs</strong> desde <em>Ajustes → Módulos</em>, o importa a mano el fichero '
         . '<code>modules/blog/db/install.mysql.sql</code>.</p>'
         . '</div></div>';
}

/**
 * Salida de acción llamada por fetch JS (URL con &ajax=1): emite el JSON
 * DIRECTAMENTE y corta la ejecución. Sin esto dependíamos de que el core
 * convirtiera el array devuelto en JSON, y el core real a veces re-renderiza
 * la vista HTML en su lugar (HTTP 200 no-JSON → el frontend creía que falló).
 * Sin ajax=1 devuelve el array intacto (contrato flash normal del router).
 */
function bg_action_out(array $payload): array {
    if ((string)($_GET['ajax'] ?? '') !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }   // fuera avisos/HTML previos
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    return $payload;
}

// ═══════════════════════════════════════════════════════════════════════════
// FETCH BÁSICOS
// ═══════════════════════════════════════════════════════════════════════════

function bg_blog(int $id): ?array {
    $st = $GLOBALS['pdo']->prepare('SELECT * FROM blog_blogs WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function bg_blog_by_token(string $token): ?array {
    $st = $GLOBALS['pdo']->prepare('SELECT * FROM blog_blogs WHERE embed_token = ?');
    $st->execute([$token]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function bg_post(int $id): ?array {
    $st = $GLOBALS['pdo']->prepare('SELECT * FROM blog_posts WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

// ═══════════════════════════════════════════════════════════════════════════
// PORTABILIDAD SQLite/MySQL — producción (crm_dehesa) corre MySQL real:
// NUNCA usar datetime('now')/strftime/COLLATE NOCASE/INSERT OR IGNORE en
// crudo; generar la expresión según el driver con estos helpers.
// ═══════════════════════════════════════════════════════════════════════════

function bg_is_mysql(?PDO $pdo = null): bool {
    $pdo = $pdo ?: ($GLOBALS['pdo'] ?? null);
    try { return $pdo instanceof PDO && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
    catch (Throwable $e) { return false; }
}

/** Fecha-hora actual del servidor. */
function bg_sql_now(?PDO $pdo = null): string {
    return bg_is_mysql($pdo) ? 'NOW()' : "datetime('now', 'localtime')";
}

/** Expresión «hace N días» para comparar con columnas datetime. */
function bg_sql_days_ago(int $days, ?PDO $pdo = null): string {
    $days = max(0, $days);
    return bg_is_mysql($pdo) ? "DATE_SUB(NOW(), INTERVAL {$days} DAY)" : "datetime('now', '-{$days} days')";
}

/** Sufijo de ordenación sin distinguir mayúsculas ('' en MySQL: utf8mb4_unicode_ci ya lo es). */
function bg_sql_nocase(?PDO $pdo = null): string {
    return bg_is_mysql($pdo) ? '' : ' COLLATE NOCASE';
}

/** Prefijo de INSERT que ignora duplicados. */
function bg_sql_insert_ignore(?PDO $pdo = null): string {
    return bg_is_mysql($pdo) ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
}

/**
 * Condición SQL para posts visibles públicamente (usar con alias p).
 * No hay cron que pase 'scheduled' a 'published' cuando llega la fecha: un
 * post programado se quedaba oculto para siempre aunque su hora ya hubiera
 * pasado. Aquí se evalúa en vivo en cada petición pública (igual que el
 * tema/layout del blog): un 'scheduled' con publish_at ya cumplido cuenta
 * como visible sin depender de ningún proceso en segundo plano. El estado
 * en el listado interno sigue mostrando "Programado" hasta que se edite.
 */
function bg_public_post_where(): string {
    $now = bg_sql_now();
    return "((p.status = 'published' AND (p.publish_at IS NULL OR p.publish_at <= {$now}))"
         . " OR (p.status = 'scheduled' AND p.publish_at <= {$now}))";
}

/**
 * Pasa a 'published' en BD los posts 'scheduled' cuya fecha ya se cumplió.
 * bg_public_post_where() ya los trataba como visibles en la web sin esto,
 * pero el estado seguía en «Programado» para siempre en el CRM aunque ya
 * estuvieran publicados. Sin cron: se ejecuta al cargar cualquier vista
 * relevante (interna o pública), así que se autocorrige solo, sin depender
 * de que nadie entre a editar el post.
 */
function bg_promote_due_scheduled(int $blogId): void {
    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return;
        $now = bg_sql_now($pdo);
        $pdo->prepare(
            "UPDATE blog_posts SET status = 'published', updated_at = {$now}
              WHERE blog_id = ? AND status = 'scheduled' AND publish_at <= {$now}"
        )->execute([$blogId]);
    } catch (Throwable $e) {
        // No bloquear la vista si esto falla (p.ej. usuario de BD sin UPDATE).
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// THEME + LAYOUT (config viva: el render público la lee en cada petición)
// ═══════════════════════════════════════════════════════════════════════════

function bg_theme_defaults(): array {
    return [
        'mode'       => 'auto',
        'primary'    => '#6366f1',
        'secondary'  => '#0ea5e9',
        'bg'         => '#ffffff',
        'surface'    => '#f8fafc',
        'text'       => '#0f172a',
        'muted'      => '#64748b',
        'font_head'  => 'inherit',
        'font_body'  => 'inherit',
        'radius'     => '14px',
        // Fondo avanzado: color sólido, degradado o imagen con capa oscura
        'bg_type'     => 'color',      // color | gradient | image
        'bg_color2'   => '',           // 2º color del degradado
        'bg_grad_dir' => '135deg',     // 180deg | 90deg | 135deg | 45deg | radial
        'bg_image'    => '',           // URL externa o storage/uploads/...
        'bg_overlay'  => 45,           // % de oscurecido sobre la imagen (legibilidad)
        // Banner de cabecera: imagen propia (más pequeña que el fondo de
        // página) detrás del título+subtítulo de la portada, con efecto.
        'header_image'  => '',         // URL externa o storage/uploads/...
        'header_effect' => 'none',     // none | dark | gradient | blur | zoom | grain
        'header_height' => 'md',       // sm | md | lg
        'source_url' => '',
        'fetched_at' => '',
    ];
}

function bg_layout_defaults(): array {
    return [
        'cover_title'        => '',
        'cover_subtitle'     => '',
        'show_cover_header'  => true,
        'show_categories_nav'=> true,
        'show_excerpt'       => true,
        'show_hashtags'      => true,
        'show_author'        => true,
        'show_date'          => true,
        'show_likes'         => true,
        'show_share'         => true,
        'show_views'         => false,
        'share_channels'     => ['whatsapp', 'facebook', 'twitter', 'email', 'copy'],
        'card_style'         => 'grid',
        'card_size'          => 'md',   // sm | md | lg — tamaño de las tarjetas de post
        'posts_per_page'     => 9,
        'header_blocks'      => [],
        'footer_blocks'      => [],
    ];
}

function bg_theme(array $blog): array {
    $t = json_decode((string)($blog['theme_json'] ?? ''), true);
    return array_merge(bg_theme_defaults(), is_array($t) ? $t : []);
}

function bg_layout(array $blog): array {
    $l = json_decode((string)($blog['layout_json'] ?? ''), true);
    return array_merge(bg_layout_defaults(), is_array($l) ? $l : []);
}

/**
 * Declaración CSS `background:...` del fondo de página según el tema:
 * color sólido, degradado (lineal con dirección o radial) o imagen a pantalla
 * completa con capa oscura para legibilidad. Compartida por view.php y la
 * vista previa del diseño para que ambos pinten EXACTAMENTE lo mismo.
 */
function bg_page_background(array $theme): string {
    $bg   = (string)($theme['bg'] ?? '#ffffff');
    $type = (string)($theme['bg_type'] ?? 'color');

    if ($type === 'gradient') {
        $c2  = bg_color_to_hex((string)($theme['bg_color2'] ?? '')) ?: $bg;
        $dir = (string)($theme['bg_grad_dir'] ?? '135deg');
        if (!in_array($dir, ['180deg', '90deg', '135deg', '45deg', 'radial'], true)) $dir = '135deg';
        return $dir === 'radial'
            ? "background:radial-gradient(circle at 30% 15%, {$c2} 0%, {$bg} 70%);"
            : "background:linear-gradient({$dir}, {$bg} 0%, {$c2} 100%);";
    }

    if ($type === 'image' && trim((string)($theme['bg_image'] ?? '')) !== '') {
        $url = str_replace(["'", '"', '\\', "\n", "\r"], '', bg_image_url((string)$theme['bg_image']));
        $a   = max(0, min(85, (int)($theme['bg_overlay'] ?? 45))) / 100;
        return "background:linear-gradient(rgba(0,0,0,{$a}), rgba(0,0,0,{$a})), url('{$url}') center / cover no-repeat fixed {$bg};";
    }

    return "background:{$bg};";
}

// ═══════════════════════════════════════════════════════════════════════════
// TEXTO / SLUGS / TOKENS
// ═══════════════════════════════════════════════════════════════════════════

function bg_slugify(string $text): string {
    $text = trim($text);
    $from = ['á','é','í','ó','ú','ü','ñ','Á','É','Í','Ó','Ú','Ü','Ñ','ç','Ç'];
    $to   = ['a','e','i','o','u','u','n','a','e','i','o','u','u','n','c','c'];
    $text = str_replace($from, $to, $text);
    $text = strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '-', $text));
    $text = trim($text, '-');
    return $text !== '' ? substr($text, 0, 120) : 'post';
}

/** Slug único dentro del blog (añade -2, -3… si colisiona). */
function bg_unique_slug(int $blogId, string $slug, int $ignoreId = 0): string {
    $pdo  = $GLOBALS['pdo'];
    $base = bg_slugify($slug);
    $try  = $base;
    $n    = 1;
    while (true) {
        $st = $pdo->prepare('SELECT id FROM blog_posts WHERE blog_id = ? AND slug = ? AND id != ?');
        $st->execute([$blogId, $try, $ignoreId]);
        if (!$st->fetchColumn()) return $try;
        $n++;
        $try = $base . '-' . $n;
    }
}

function bg_token(): string {
    return bin2hex(random_bytes(16));
}

/** '#uno #dos, tres' → ['#uno','#dos','#tres'] normalizados. */
function bg_hashtags_parse(string $raw): array {
    $out = [];
    foreach (preg_split('/[\s,]+/', $raw) ?: [] as $t) {
        $t = trim($t, " \t\n\r#");
        if ($t === '') continue;
        $out['#' . mb_strtolower($t)] = true;
    }
    return array_keys($out);
}

function bg_fmt_date(?string $d, string $fmt = 'd/m/Y H:i'): string {
    if (!$d) return '—';
    $ts = strtotime($d);
    return $ts ? date($fmt, $ts) : '—';
}

// ═══════════════════════════════════════════════════════════════════════════
// LISTADOS: querystring, orden, paginación (patrón flota/polizas)
// ═══════════════════════════════════════════════════════════════════════════

function bg_qs(array $overrides = [], array $remove = []): string {
    $params = $_GET;
    unset($params['action'], $params['ajax'], $params['partial']);
    foreach ($remove as $k) unset($params[$k]);
    foreach ($overrides as $k => $v) $params[$k] = $v;
    return 'router.php?' . http_build_query($params);
}

function bg_sort(array $allowed, string $default, string $defaultDir = 'desc'): array {
    $s = (string)($_GET['s'] ?? $default);
    $d = strtolower((string)($_GET['d'] ?? $defaultDir)) === 'asc' ? 'asc' : 'desc';
    if (!in_array($s, $allowed, true)) $s = $default;
    return [$s, $d];
}

/** Devuelve [pagina, totalPaginas, offset]. */
function bg_paginate(int $totalRows, int $perPage = 20): array {
    $pages = max(1, (int)ceil($totalRows / max(1, $perPage)));
    $page  = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    return [$page, $pages, ($page - 1) * $perPage];
}

// ═══════════════════════════════════════════════════════════════════════════
// URLS PÚBLICAS + SNIPPET EMBED
// ═══════════════════════════════════════════════════════════════════════════

/** URL pública ABSOLUTA de un alias (el snippet vive en la web del cliente). */
function bg_public_url(string $alias, array $params = []): string {
    $url = app_public_url($alias, $params);
    // Ya absoluta (el core puede devolver http(s)://…): usar tal cual.
    if (preg_match('#^https?://#i', $url)) return $url;

    // HTTPS también detrás de proxy/balanceador (SSL terminado antes de PHP):
    // sin esto se generaban URLs http:// en páginas https y el navegador
    // bloqueaba los fetch por contenido mixto («Failed to fetch»).
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
          || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
          || strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
          || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $scheme = $https ? 'https' : 'http';
    $host   = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');

    // `app_public_url` YA devuelve la ruta correcta dentro del tenant
    // (p. ej. «crm_dehesa/router.php?public_alias=blog/view&…» en producción,
    // «router.php?public=…» en el preview). Solo anteponemos scheme://host.
    // NO re-prefijar con dirname(SCRIPT_NAME): duplicaría el segmento del
    // tenant (…/crm_dehesa/crm_dehesa/router.php → 404).
    if (str_starts_with($url, '/')) {
        return $scheme . '://' . $host . $url;
    }
    // Ruta relativa: resolverla contra el directorio del script actual, salvo
    // que ya empiece por ese mismo directorio (evita duplicar el prefijo).
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    $dirSeg = ltrim($dir, '/');
    if ($dirSeg !== '' && (str_starts_with($url, $dirSeg . '/') || $url === $dirSeg)) {
        // La URL del core ya incluye el segmento del tenant.
        return $scheme . '://' . $host . '/' . ltrim($url, '/');
    }
    return $scheme . '://' . $host . ($dir !== '' ? $dir : '') . '/' . ltrim($url, '/');
}

/**
 * URL para invocar una acción staff del módulo vía blog/api (op=staff_action).
 * Usar SIEMPRE esta ruta en los fetch JS de las vistas: el dispatcher de
 * acciones del core real no es fiable (devuelve la vista HTML al fetch).
 */
function bg_api_action_url(string $do): string {
    return bg_public_url('blog/api') . '&op=staff_action&do=' . rawurlencode($do) . '&ajax=1';
}

/** Snippet HTML listo para copiar en la web destino. */
function bg_embed_snippet(array $blog): string {
    $token = (string)$blog['embed_token'];
    $src   = bg_public_url('blog/embed', ['blog' => $token]);
    return '<div data-nxblog="' . htmlspecialchars($token, ENT_QUOTES) . '"></div>' . "\n"
         . '<script src="' . htmlspecialchars($src, ENT_QUOTES) . '" async></script>';
}

/** Enlace directo (página standalone) del blog o de un post. */
function bg_direct_link(array $blog, ?string $postSlug = null): string {
    $params = ['blog' => (string)$blog['embed_token']];
    if ($postSlug !== null && $postSlug !== '') $params['post'] = $postSlug;
    return bg_public_url('blog/view', $params);
}

// ═══════════════════════════════════════════════════════════════════════════
// IMÁGENES / STORAGE
// ═══════════════════════════════════════════════════════════════════════════

/** Ruta absoluta segura dentro del almacenamiento persistente del blog. */
function bg_storage_path(string $relPath): ?string {
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if (str_starts_with($relPath, 'storage/')) $relPath = substr($relPath, strlen('storage/'));
    if ($relPath === '' || str_contains($relPath, '..')) return null;
    // IMPORTANTE: leer con la MISMA llamada a app_module_upload_dir() que usó
    // bg_save_upload() para escribir. Antes esta función reconstruía la ruta
    // a mano como app_module_upload_dir('blog') . '/uploads/archivo.ext',
    // asumiendo que esa llamada SIN 2º argumento equivale a la carpeta base de
    // app_module_upload_dir('blog', 'uploads') menos "/uploads" — si el core
    // no organiza esa carpeta así (p.ej. la resuelve distinto según haya o no
    // subcarpeta), la ruta de lectura no coincidía con la de escritura y el
    // archivo, aunque guardado bien, daba 404 al servirlo (imagen "subida"
    // pero invisible). Usar exactamente la misma llamada elimina esa duda.
    if (str_starts_with($relPath, 'uploads/')) {
        $file = substr($relPath, strlen('uploads/'));
        if ($file === '' || str_contains($file, '/')) return null; // solo nombres de archivo planos
        $path = app_module_upload_dir('blog', 'uploads') . '/' . $file;
        return is_file($path) ? $path : null;
    }
    // Compatibilidad con rutas antiguas sin el prefijo uploads/.
    $path = app_module_upload_dir('blog') . '/' . $relPath;
    return is_file($path) ? $path : null;
}

/**
 * Guarda un upload de imagen ($_FILES[$field]) en la raíz persistente.
 * Devuelve la ruta relativa 'uploads/xxx.ext' o null. Antes fallaba en
 * silencio (formato no admitido, tamaño excesivo, fallo al mover el archivo…) y el
 * post se guardaba igual SIN imagen sin que el usuario se enterase; ahora
 * $error se rellena con el motivo concreto para poder mostrarlo.
 */
function bg_save_upload(string $field, ?string &$error = null): ?string {
    $error = null;
    $errCode = (int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) return null; // no se seleccionó archivo: no es un fallo
    if ($errCode !== UPLOAD_ERR_OK) {
        $error = $errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE
            ? 'La imagen es demasiado grande para subirla.'
            : 'No se pudo subir el archivo (error de subida).';
        return null;
    }
    if (empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) {
        $error = 'No se pudo subir el archivo.';
        return null;
    }
    $name = (string)$_FILES[$field]['name'];
    $ext  = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'], true)) {
        $error = 'Formato de imagen no admitido' . ($ext !== '' ? " (.$ext)" : '') . '. Usa JPG, PNG, GIF, WEBP, AVIF o SVG.';
        return null;
    }
    if ((int)($_FILES[$field]['size'] ?? 0) > BG_UPLOAD_MAX_BYTES) {
        $error = 'La imagen pesa más de ' . BG_UPLOAD_MAX_MB . ' MB; reduce el tamaño e inténtalo de nuevo.';
        return null;
    }
    $dir = app_module_upload_dir('blog', 'uploads');
    $file = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $file)) {
        $error = 'No se pudo guardar la imagen en el servidor.';
        return null;
    }
    $rel = 'uploads/' . $file;
    // Verificación: el mismo path relativo debe poder LEERSE por
    // bg_storage_path (lo que usa public/media.php para servirla). Si no
    // coincide con la carpeta donde se acaba de guardar, mejor avisar ahora
    // que dejar en BD una imagen «guardada» pero que da 404 al mostrarla.
    if (bg_storage_path($rel) === null) {
        $error = 'La imagen se subió pero no se pudo verificar que sea accesible. Inténtalo de nuevo o contacta con soporte.';
        return null;
    }
    return $rel;
}

/** URL pública de una imagen: URLs externas tal cual, storage vía blog/media. */
function bg_image_url(?string $pathOrUrl): string {
    $p = trim((string)$pathOrUrl);
    if ($p === '') return '';
    if (preg_match('#^(https?:)?//#i', $p) || str_starts_with($p, 'data:')) return $p;
    return bg_public_url('blog/media', ['f' => $p]);
}

/** Altura mínima en px del banner de cabecera según el tamaño elegido. */
function bg_header_banner_height(string $size): int {
    return ['sm' => 160, 'lg' => 340][$size] ?? 240; // 'md' o cualquier otro valor
}

/**
 * Métricas CSS de la tarjeta de post según el tamaño elegido (sm|md|lg):
 * ancho mínimo de columna en cuadrícula, ancho de imagen en lista, padding
 * del cuerpo y tamaño de fuente del título. Compartido por las 3 superficies
 * que pintan tarjetas (preview de Diseño, página pública, embed).
 */
function bg_card_size_metrics(string $size): array {
    $table = [
        'sm' => ['grid_min' => 220, 'list_img' => 190, 'pad' => '12px 14px', 'title' => '1.0rem'],
        'lg' => ['grid_min' => 360, 'list_img' => 340, 'pad' => '22px 24px', 'title' => '1.42rem'],
    ];
    return $table[$size] ?? ['grid_min' => 290, 'list_img' => 290, 'pad' => '17px 19px', 'title' => '1.18rem'];
}

// ═══════════════════════════════════════════════════════════════════════════
// EVENTOS (stats) + HISTORIAL
// ═══════════════════════════════════════════════════════════════════════════

function bg_log_event(int $blogId, ?int $postId, string $type, ?string $channel = null, ?string $fingerprint = null): void {
    try {
        $st = $GLOBALS['pdo']->prepare(
            'INSERT INTO blog_events (blog_id, post_id, type, channel, fingerprint) VALUES (?, ?, ?, ?, ?)'
        );
        $st->execute([$blogId, $postId, $type, $channel, $fingerprint]);
    } catch (Throwable $e) { error_log('[blog event] ' . $e->getMessage()); }
}

function bg_post_history(int $postId, string $summary): void {
    $user = (string)($GLOBALS['current_user']['name'] ?? ($_SESSION['user_name'] ?? 'sistema'));
    try {
        $st = $GLOBALS['pdo']->prepare(
            'INSERT INTO blog_post_history (post_id, user_name, summary) VALUES (?, ?, ?)'
        );
        $st->execute([$postId, $user, $summary]);
    } catch (Throwable $e) { error_log('[blog history] ' . $e->getMessage()); }
}

// ═══════════════════════════════════════════════════════════════════════════
// EXTRACCIÓN DE TEMA DESDE LA WEB DESTINO
// ═══════════════════════════════════════════════════════════════════════════

/** GET con curl; devuelve '' si falla. */
function bg_http_get(string $url, int $timeout = 8): string {
    if (!preg_match('#^https?://#i', $url)) return '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; NEXGestionBlog/1.0)',
    ]);
    $out = curl_exec($ch);
    curl_close($ch);
    return is_string($out) ? substr($out, 0, 900000) : '';
}

function bg_hex_luminance(string $hex): float {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    $r = hexdec(substr($hex, 0, 2)) / 255;
    $g = hexdec(substr($hex, 2, 2)) / 255;
    $b = hexdec(substr($hex, 4, 2)) / 255;
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

function bg_hex_saturation(string $hex): float {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    $r = hexdec(substr($hex, 0, 2)) / 255;
    $g = hexdec(substr($hex, 2, 2)) / 255;
    $b = hexdec(substr($hex, 4, 2)) / 255;
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    return $max <= 0 ? 0.0 : ($max - $min) / $max;
}

/** Normaliza #abc → #aabbcc y rgb(a) → hex; '' si no es color usable. */
function bg_color_to_hex(string $c): string {
    $c = strtolower(trim($c));
    if (preg_match('/^#([0-9a-f]{3})$/', $c, $m)) {
        return '#' . $m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
    }
    if (preg_match('/^#([0-9a-f]{6})/', $c, $m)) return '#' . $m[1];
    if (preg_match('/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $c, $m)) {
        return sprintf('#%02x%02x%02x', min(255,(int)$m[1]), min(255,(int)$m[2]), min(255,(int)$m[3]));
    }
    return '';
}

/**
 * Analiza la web destino y devuelve un theme parcial:
 * colores dominantes (saturados y frecuentes), fuentes y fondo.
 * Descarga el HTML y hasta 3 hojas CSS enlazadas del mismo dominio.
 */
function bg_fetch_site_theme(string $url): array {
    $html = bg_http_get($url);
    if ($html === '') return [];

    // CSS enlazado (máx. 3, mismo host o relativo)
    $cssBlobs = [$html];
    if (preg_match_all('/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $html, $links)) {
        $count = 0;
        foreach ($links[0] as $tag) {
            if ($count >= 3) break;
            if (!preg_match('/href=["\']([^"\']+)["\']/', $tag, $m)) continue;
            $href = html_entity_decode($m[1]);
            if (str_starts_with($href, '//')) $href = 'https:' . $href;
            elseif (!preg_match('#^https?://#i', $href)) {
                $p = parse_url($url);
                $base = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
                $href = str_starts_with($href, '/')
                    ? $base . $href
                    : $base . rtrim(dirname($p['path'] ?? '/'), '/') . '/' . $href;
            }
            $css = bg_http_get($href, 6);
            if ($css !== '') { $cssBlobs[] = $css; $count++; }
        }
    }
    $all = implode("\n", $cssBlobs);

    // ── Colores: frecuencia ponderada por saturación, fuera casi blanco/negro
    $freq = [];
    if (preg_match_all('/#[0-9a-fA-F]{3,6}\b|rgba?\([^)]+\)/', $all, $m)) {
        foreach ($m[0] as $raw) {
            $hex = bg_color_to_hex($raw);
            if ($hex === '') continue;
            $lum = bg_hex_luminance($hex);
            if ($lum > 0.93 || $lum < 0.04) continue;
            $freq[$hex] = ($freq[$hex] ?? 0) + 1;
        }
    }
    uksort($freq, function ($a, $b) use ($freq) {
        $sa = ($freq[$a] ?? 0) * (0.25 + bg_hex_saturation($a));
        $sb = ($freq[$b] ?? 0) * (0.25 + bg_hex_saturation($b));
        return $sb <=> $sa;
    });
    // dedup de tonos muy parecidos
    $palette = [];
    foreach (array_keys($freq) as $hex) {
        $dup = false;
        foreach ($palette as $seen) {
            $d = abs(hexdec(substr($hex,1,2)) - hexdec(substr($seen,1,2)))
               + abs(hexdec(substr($hex,3,2)) - hexdec(substr($seen,3,2)))
               + abs(hexdec(substr($hex,5,2)) - hexdec(substr($seen,5,2)));
            if ($d < 70) { $dup = true; break; }
        }
        if (!$dup) $palette[] = $hex;
        if (count($palette) >= 4) break;
    }

    // ── Fuentes: google fonts + font-family más frecuentes
    $fonts = [];
    if (preg_match_all('#fonts\.googleapis\.com/css2?\?[^"\']*family=([^"\'&:]+)#i', $html, $gm)) {
        foreach ($gm[1] as $fam) $fonts[] = str_replace('+', ' ', urldecode($fam));
    }
    if (preg_match_all('/font-family\s*:\s*([^;}{]+)[;}]/i', $all, $fm)) {
        $famFreq = [];
        foreach ($fm[1] as $fam) {
            $first = trim(explode(',', $fam)[0], " \t\"'");
            if ($first === '' || stripos($first, 'var(') === 0) continue;
            if (in_array(strtolower($first), ['inherit','initial','unset','sans-serif','serif','monospace','system-ui','ui-sans-serif','-apple-system','arial','helvetica'], true)) continue;
            $famFreq[$first] = ($famFreq[$first] ?? 0) + 1;
        }
        arsort($famFreq);
        foreach (array_keys($famFreq) as $f) $fonts[] = $f;
    }
    $fonts = array_values(array_unique($fonts));

    // Distinguir fuente de títulos vs cuerpo: config Tailwind inline
    // (fontFamily: { heading/display: [...], sans: [...] }) o reglas CSS h1-h3/body.
    $fontHead = '';
    $fontBody = '';
    if (preg_match('/(?:heading|display)\s*:\s*\[\s*[\'"]([^\'"]+)[\'"]/', $all, $hm)) $fontHead = trim($hm[1]);
    if (preg_match('/\bsans\s*:\s*\[\s*[\'"]([^\'"]+)[\'"]/', $all, $sm2)) $fontBody = trim($sm2[1]);
    if ($fontHead === '' && preg_match('/(?:^|[}\s,])h[123][^{}]*{[^}]*font-family\s*:\s*([^;}]+)/i', $all, $hc)) {
        $fontHead = trim(explode(',', $hc[1])[0], " \t\"'");
    }
    if ($fontBody === '' && preg_match('/(?:^|[}\s])body\s*{[^}]*font-family\s*:\s*([^;}]+)/i', $all, $bc)) {
        $fontBody = trim(explode(',', $bc[1])[0], " \t\"'");
    }

    // ── Fondo del body: CSS clásico, style inline o clases Tailwind del <body>
    $bg = '';
    if (preg_match('/(?:^|[}\s])(?:body|html)\s*{[^}]*background(?:-color)?\s*:\s*([^;}]+)/i', $all, $bm)) {
        $bg = bg_color_to_hex(trim($bm[1]));
    }
    if ($bg === '' && preg_match('/<body[^>]*>/i', $html, $bodyTag)) {
        $tag = $bodyTag[0];
        if (preg_match('/style=["\'][^"\']*background(?:-color)?\s*:\s*([^;"\']+)/i', $tag, $sm)) {
            $bg = bg_color_to_hex(trim($sm[1]));
        }
        if ($bg === '' && preg_match('/\bbg-\[(#[0-9a-fA-F]{3,6}|rgba?\([^\]]+\))\]/', $tag, $tm)) {
            $bg = bg_color_to_hex($tm[1]); // Tailwind arbitrario: bg-[#0a0a0a]
        }
        if ($bg === '' && preg_match('/\bbg-(white|black|(?:slate|gray|zinc|neutral|stone)-(?:50|100|900|950))\b/', $tag, $tw)) {
            $twMap = [
                'white' => '#ffffff', 'black' => '#000000',
                'slate-50' => '#f8fafc', 'slate-100' => '#f1f5f9', 'slate-900' => '#0f172a', 'slate-950' => '#020617',
                'gray-50' => '#f9fafb', 'gray-100' => '#f3f4f6', 'gray-900' => '#111827', 'gray-950' => '#030712',
                'zinc-50' => '#fafafa', 'zinc-100' => '#f4f4f5', 'zinc-900' => '#18181b', 'zinc-950' => '#09090b',
                'neutral-50' => '#fafafa', 'neutral-100' => '#f5f5f5', 'neutral-900' => '#171717', 'neutral-950' => '#0a0a0a',
                'stone-50' => '#fafaf9', 'stone-100' => '#f5f5f4', 'stone-900' => '#1c1917', 'stone-950' => '#0c0a09',
            ];
            $bg = $twMap[$tw[1]] ?? '';
        }
    }

    $out = [];
    if ($palette) {
        $out['primary'] = $palette[0];
        if (isset($palette[1])) $out['secondary'] = $palette[1];
    }
    if ($fontHead !== '' || $fontBody !== '' || $fonts) {
        $out['font_head'] = $fontHead !== '' ? $fontHead : ($fontBody !== '' ? $fontBody : $fonts[0]);
        $out['font_body'] = $fontBody !== '' ? $fontBody : ($fonts ? ($fonts[1] ?? $fonts[0]) : $out['font_head']);
    }
    if ($bg !== '') {
        $out['bg'] = $bg;
        $dark = bg_hex_luminance($bg) <= 0.45;
        $out['text']  = $dark ? '#f8fafc' : '#0f172a';
        $out['muted'] = $dark ? '#94a3b8' : '#64748b';
        // Superficie de las cards: el propio fondo aclarado/oscurecido un poco
        $r = hexdec(substr($bg, 1, 2)); $g = hexdec(substr($bg, 3, 2)); $b = hexdec(substr($bg, 5, 2));
        $d = $dark ? 22 : -10;
        $out['surface'] = sprintf('#%02x%02x%02x',
            max(0, min(255, $r + $d)), max(0, min(255, $g + $d)), max(0, min(255, $b + $d)));
    }
    if ($out) {
        $out['source_url'] = $url;
        $out['fetched_at'] = date('Y-m-d H:i:s');
        $out['mode']       = 'auto';
    }
    return $out;
}
