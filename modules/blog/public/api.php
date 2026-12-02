<?php
/**
 * BLOG · public/api.php — API pública JSON (CORS abierto).
 * GET  op=cover|post   → portada / post individual (solo publicado + blog activo)
 * POST op=like|unlike|view|share → interacción del visitante (contadores + blog_events)
 * Bootstrap propio: NO asume entrada por router.php.
 */

if (!isset($GLOBALS['pdo'])) {
    foreach ([__DIR__ . '/../../../db.php', __DIR__ . '/../../db.php'] as $f) {
        if (is_file($f)) { require_once $f; break; }
    }
}
require_once __DIR__ . '/../includes/helpers.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
    http_response_code(204);
    exit;
}
header('Content-Type: application/json; charset=utf-8');

$bg_api_out = static function (array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!($GLOBALS['pdo'] ?? null) instanceof PDO) {
    $bg_api_out(['ok' => false, 'error' => 'Servicio no disponible'], 500);
}
/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// Body: JSON o form según Content-Type
$in = $_POST;
if ($method === 'POST' && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
    $raw = json_decode((string)file_get_contents('php://input'), true);
    if (is_array($raw)) $in = $raw;
}

$op    = (string)($method === 'POST' ? ($in['op'] ?? ($_GET['op'] ?? '')) : ($_GET['op'] ?? ''));
$token = trim((string)($method === 'POST' ? ($in['blog'] ?? ($_GET['blog'] ?? '')) : ($_GET['blog'] ?? '')));

// ── STAFF: guardar post por el endpoint del módulo ──────────────────────────
// El dispatcher de acciones del core real re-renderizaba la vista HTML en vez
// de emitir el JSON de blog_post_save (el fetch del formulario recibía HTTP
// 200 no-JSON y parecía que fallaba). Esta ruta es 100 % del módulo: el guard
// (bg_action_bootstrap) valida sesión/Same-Origin/permisos y, al no estar
// definida ROUTER_MODULE_CONTEXT, cualquier denegación sale YA como JSON.
// blog_post_save con &ajax=1 emite su JSON y hace exit (bg_action_out).
if ($method === 'POST' && ($op === 'staff_save' || $op === 'staff_action')) {
    // staff_save = alias histórico de blog_post_save; staff_action&do=<id> =
    // cualquier acción del módulo (whitelist por patrón + fichero existente).
    $do = $op === 'staff_save' ? 'blog_post_save' : (string)($_GET['do'] ?? '');
    if (!preg_match('/^blog_[a-z0-9_]+$/', $do) || $do === 'blog_export') {
        $bg_api_out(['ok' => false, 'error' => 'Acción no válida'], 400);
    }
    $file = dirname(__DIR__) . '/actions/' . $do . '.php';
    if (!is_file($file)) $bg_api_out(['ok' => false, 'error' => 'Acción no válida'], 404);
    require_once __DIR__ . '/../actions/_guard.php';
    $_GET['ajax'] = '1';   // fuerza bg_action_out → JSON + exit en la acción
    $result = include $file;
    // Por si volviera un array: emitirlo aquí mismo.
    if (is_array($result)) $bg_api_out($result);
    exit;
}

if ($token === '') $bg_api_out(['ok' => false, 'error' => 'Falta el parámetro blog'], 400);

$blog = null;
try { $blog = bg_blog_by_token($token); } catch (Throwable $e) { error_log('[blog api] ' . $e->getMessage()); }
if (!$blog || (string)$blog['status'] !== 'active') {
    $bg_api_out(['ok' => false, 'error' => 'Blog no encontrado'], 404);
}
$blogId = (int)$blog['id'];
bg_promote_due_scheduled($blogId);

// ── Helpers locales ──────────────────────────────────────────────────────────

$bg_api_post_row = static function (array $p): array {
    return [
        'id'            => (int)$p['id'],
        'slug'          => (string)$p['slug'],
        'title'         => (string)$p['title'],
        'excerpt'       => (string)($p['excerpt'] ?? ''),
        'show_title'    => !isset($p['show_title'])    || (int)$p['show_title']    === 1,
        'show_excerpt'  => !isset($p['show_excerpt'])  || (int)$p['show_excerpt']  === 1,
        'show_hashtags' => !isset($p['show_hashtags']) || (int)$p['show_hashtags'] === 1,
        'cover'    => bg_image_url((string)($p['cover_image'] ?? '')),
        'category' => $p['cat_name'] !== null
            ? ['name' => (string)$p['cat_name'], 'color' => (string)($p['cat_color'] ?? '')]
            : null,
        'date'     => bg_fmt_date($p['publish_at'] ?: $p['created_at'], 'd/m/Y'),
        'hashtags' => bg_hashtags_parse((string)($p['hashtags'] ?? '')),
        'likes'    => (int)$p['likes_count'],
        'views'    => (int)$p['views_count'],
    ];
};

/** Post publicado del blog por id (para mutaciones POST). */
$bg_api_fetch_published = static function (int $postId) use ($pdo, $blogId): ?array {
    $st = $pdo->prepare(
        'SELECT p.* FROM blog_posts p WHERE p.id = ? AND p.blog_id = ? AND ' . bg_public_post_where()
    );
    $st->execute([$postId, $blogId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
};

try {
    // ═══════════════════════════════════════════════════════════════ GET ════
    if ($method === 'GET' && $op === 'cover') {
        $layout  = bg_layout($blog);
        $perPage = max(1, (int)($layout['posts_per_page'] ?? 9));
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $catId   = (int)($_GET['cat'] ?? 0);

        $where  = 'p.blog_id = ? AND ' . bg_public_post_where();
        $params = [$blogId];
        if ($catId > 0) { $where .= ' AND p.category_id = ?'; $params[] = $catId; }

        $st = $pdo->prepare("SELECT COUNT(*) FROM blog_posts p WHERE {$where}");
        $st->execute($params);
        $total = (int)$st->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        $page  = min($page, $pages);

        $st = $pdo->prepare(
            "SELECT p.*, c.name AS cat_name, c.color AS cat_color
               FROM blog_posts p
               LEFT JOIN blog_categories c ON c.id = p.category_id
              WHERE {$where}
              ORDER BY p.publish_at DESC, p.id DESC
              LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)
        );
        $st->execute($params);
        $posts = array_map($bg_api_post_row, $st->fetchAll(PDO::FETCH_ASSOC) ?: []);

        // Categorías con al menos un post publicado
        $st = $pdo->prepare(
            'SELECT c.id, c.name, c.color, COUNT(p.id) AS cnt
               FROM blog_categories c
               JOIN blog_posts p ON p.category_id = c.id AND ' . bg_public_post_where() . '
              WHERE c.blog_id = ?
              GROUP BY c.id, c.name, c.color
              ORDER BY c.name'
        );
        $st->execute([$blogId]);
        $categories = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $categories[] = [
                'id'    => (int)$c['id'],
                'name'  => (string)$c['name'],
                'color' => (string)($c['color'] ?? ''),
                'count' => (int)$c['cnt'],
            ];
        }

        // El tema viaja al JS del embed tal cual, salvo el banner de cabecera:
        // ese campo puede ser una ruta relativa de storage/uploads y el JS no
        // sabe resolverla, así que aquí se resuelve a URL absoluta como ya se
        // hace con las portadas de post (bg_api_post_row → cover).
        $themeOut = bg_theme($blog);
        $themeOut['header_image'] = bg_image_url((string)($themeOut['header_image'] ?? ''));

        $bg_api_out([
            'ok'         => true,
            'blog'       => ['name' => (string)$blog['name'], 'description' => (string)($blog['description'] ?? '')],
            'theme'      => $themeOut,
            'layout'     => $layout,
            'categories' => $categories,
            'posts'      => $posts,
            'page'       => $page,
            'pages'      => $pages,
        ]);
    }

    if ($method === 'GET' && $op === 'post') {
        $slug = trim((string)($_GET['slug'] ?? ''));
        if ($slug === '') $bg_api_out(['ok' => false, 'error' => 'Falta el parámetro slug'], 400);

        $st = $pdo->prepare(
            'SELECT p.*, c.name AS cat_name, c.color AS cat_color
               FROM blog_posts p
               LEFT JOIN blog_categories c ON c.id = p.category_id
              WHERE p.blog_id = ? AND p.slug = ? AND ' . bg_public_post_where()
        );
        $st->execute([$blogId, $slug]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) $bg_api_out(['ok' => false, 'error' => 'Post no encontrado'], 404);

        $gallery = [];
        foreach ((array)(json_decode((string)($p['gallery_json'] ?? ''), true) ?: []) as $g) {
            $u = bg_image_url((string)$g);
            if ($u !== '') $gallery[] = $u;
        }

        $post = $bg_api_post_row($p) + [
            'content_html' => (string)($p['content_html'] ?? ''),
            'gallery'      => $gallery,
            'author'       => (string)($p['author'] ?? ''),
            'shares'       => (int)$p['shares_count'],
        ];

        $bg_api_out([
            'ok'     => true,
            'blog'   => ['name' => (string)$blog['name']],
            'theme'  => bg_theme($blog),
            'layout' => bg_layout($blog),
            'post'   => $post,
        ]);
    }

    // ═══════════════════════════════════════════════════════════════ POST ═══
    if ($method === 'POST' && in_array($op, ['like', 'unlike', 'view', 'share'], true)) {
        $postId = (int)($in['post_id'] ?? 0);
        $post   = $postId > 0 ? $bg_api_fetch_published($postId) : null;
        if (!$post) $bg_api_out(['ok' => false, 'error' => 'Post no encontrado'], 404);

        if ($op === 'view') {
            $pdo->prepare('UPDATE blog_posts SET views_count = views_count + 1 WHERE id = ?')->execute([$postId]);
            bg_log_event($blogId, $postId, 'view');
            $bg_api_out(['ok' => true]);
        }

        if ($op === 'share') {
            $channel = strtolower(trim((string)($in['channel'] ?? '')));
            if (!in_array($channel, ['whatsapp', 'facebook', 'twitter', 'email', 'copy'], true)) {
                $bg_api_out(['ok' => false, 'error' => 'Canal no válido'], 400);
            }
            $pdo->prepare('UPDATE blog_posts SET shares_count = shares_count + 1 WHERE id = ?')->execute([$postId]);
            bg_log_event($blogId, $postId, 'share', $channel);
            $bg_api_out(['ok' => true]);
        }

        // like / unlike con idempotencia por fingerprint
        $fp = substr(trim((string)($in['fingerprint'] ?? '')), 0, 64);
        if ($fp === '') $bg_api_out(['ok' => false, 'error' => 'Falta fingerprint'], 400);

        $st = $pdo->prepare(
            "SELECT SUM(CASE WHEN type = 'like' THEN 1 ELSE 0 END) -
                    SUM(CASE WHEN type = 'unlike' THEN 1 ELSE 0 END)
               FROM blog_events
              WHERE post_id = ? AND fingerprint = ? AND type IN ('like', 'unlike')"
        );
        $st->execute([$postId, $fp]);
        $net = (int)$st->fetchColumn(); // >0 → este visitante tiene like activo

        if ($op === 'like' && $net <= 0) {
            $pdo->prepare('UPDATE blog_posts SET likes_count = likes_count + 1 WHERE id = ?')->execute([$postId]);
            bg_log_event($blogId, $postId, 'like', null, $fp);
        } elseif ($op === 'unlike' && $net > 0) {
            $pdo->prepare('UPDATE blog_posts SET likes_count = MAX(0, likes_count - 1) WHERE id = ?')->execute([$postId]);
            bg_log_event($blogId, $postId, 'unlike', null, $fp);
        }

        $st = $pdo->prepare('SELECT likes_count FROM blog_posts WHERE id = ?');
        $st->execute([$postId]);
        $bg_api_out(['ok' => true, 'likes' => (int)$st->fetchColumn()]);
    }

    $bg_api_out(['ok' => false, 'error' => 'Operación no válida'], 400);
} catch (Throwable $e) {
    error_log('[blog api] ' . $e->getMessage());
    $bg_api_out(['ok' => false, 'error' => 'Error interno'], 500);
}
