<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * BLOG · public/view.php — página standalone del blog (enlace directo y
 * «desplegar» el blog).
 *
 * RENDER 100 % SERVER-SIDE. Antes esta página solo montaba un <div> + un
 * <script> del embed que, a su vez, hacía fetch a otra ruta pública (blog/api).
 * Esas DOS resoluciones de alias público encadenadas fallaban en el core real
 * (admin.php/router.php, alias no registrado, X-Frame…) y la página salía EN
 * BLANCO: se veía el fondo del tema pero ni un post, ni estilos, ni diseño.
 *
 * Ahora la portada y el post se pintan directamente en PHP con el tema vivo del
 * CRM, y las URLs (navegación, imágenes, API de likes) se construyen SAME-ORIGIN
 * a partir de la propia petición (sin depender de app_public_url). Los likes y
 * el compartir son mejora progresiva: si la API no responde, el contenido y el
 * diseño se ven igual.
 */

if (!isset($GLOBALS['pdo'])) {
    foreach ([__DIR__ . '/../../../db.php', __DIR__ . '/../../db.php'] as $f) {
        if (is_file($f)) { require_once $f; break; }
    }
}
require_once __DIR__ . '/../includes/helpers.php';
bg_ensure_schema($GLOBALS['pdo'] ?? null);

$token = trim((string)($_GET['blog'] ?? ''));
$blog  = null;
try { $blog = $token !== '' ? bg_blog_by_token($token) : null; } catch (Throwable $e) { error_log('[blog view] ' . $e->getMessage()); }

if (!$blog || (string)$blog['status'] !== 'active') {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Blog no encontrado</title></head>'
       . '<body style="font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;color:#334155">'
       . '<p>El blog solicitado no existe o no está disponible.</p></body></html>';
    exit;
}

$pdo    = $GLOBALS['pdo'];
$theme  = bg_theme($blog);
$layout = bg_layout($blog);
$blogId = (int)$blog['id'];
bg_promote_due_scheduled($blogId);
$cardM  = bg_card_size_metrics((string)($layout['card_size'] ?? 'md'));

// ── URLs same-origin a partir de la petición actual ─────────────────────────
// El core enruta esta página por ?public_alias=blog/view; el preview por
// ?public=blog/view. Reutilizamos EXACTAMENTE ese esquema para la navegación,
// las imágenes y la API, de modo que si esta página cargó, todas las demás
// rutas del módulo también resuelven.
$aliasParam = array_key_exists('public_alias', $_GET) ? 'public_alias'
            : (array_key_exists('public', $_GET) ? 'public' : 'public');
$script = (string)($_SERVER['SCRIPT_NAME'] ?? 'router.php');

$vurl = function (string $alias, array $params = []) use ($aliasParam, $script): string {
    $u = htmlspecialchars($script, ENT_QUOTES) . '?' . $aliasParam . '=' . rawurlencode($alias);
    foreach ($params as $k => $v) $u .= '&amp;' . rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
    return $u;
};
/** URL de imagen: externas/data tal cual; storage vía blog/media same-origin. */
$img = function (?string $p) use ($vurl): string {
    $p = trim((string)$p);
    if ($p === '') return '';
    if (preg_match('#^(https?:)?//#i', $p) || str_starts_with($p, 'data:')) return htmlspecialchars($p, ENT_QUOTES);
    return $vurl('blog/media', ['f' => $p]);
};
$coverUrl = fn(array $extra = []) => $vurl('blog/view', ['blog' => $token] + $extra);
$postUrl  = fn(string $slug) => $vurl('blog/view', ['blog' => $token, 'post' => $slug]);
// URL cruda (sin escapar) de la API, para el JS.
$apiUrlRaw = $script . '?' . $aliasParam . '=' . rawurlencode('blog/api');

// ── Fuentes ──────────────────────────────────────────────────────────────────
$fontStack = function (string $f): string {
    $f = trim($f);
    if ($f === '' || strtolower($f) === 'inherit') return 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
    return "'" . str_replace("'", '', $f) . "',system-ui,-apple-system,sans-serif";
};
$googleFonts = [];
foreach ([$theme['font_head'], $theme['font_body']] as $f) {
    $f = trim((string)$f);
    if ($f !== '' && strtolower($f) !== 'inherit') $googleFonts[$f] = true;
}

// ── ¿Portada o post? ─────────────────────────────────────────────────────────
$postSlug = trim((string)($_GET['post'] ?? ''));
$post     = null;
if ($postSlug !== '') {
    $st = $pdo->prepare(
        'SELECT p.*, c.name AS cat_name, c.color AS cat_color
           FROM blog_posts p
           LEFT JOIN blog_categories c ON c.id = p.category_id
          WHERE p.blog_id = ? AND p.slug = ? AND ' . bg_public_post_where()
    );
    $st->execute([$blogId, $postSlug]);
    $post = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$s = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// ── SEO ──────────────────────────────────────────────────────────────────────
$postTitleOk   = $post && !empty($post['show_title']) && (string)$post['title'] !== '';
$postExcerptOk = $post && !empty($post['show_excerpt']) && (string)($post['excerpt'] ?? '') !== '';
$pageTitle = (string)$blog['name'] . ($postTitleOk ? ' · ' . (string)$post['title'] : '');
$pageDesc  = $postExcerptOk ? (string)$post['excerpt'] : (string)($blog['description'] ?? '');
$ogImg     = $post ? $img((string)($post['cover_image'] ?? '')) : '';

header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo $s($pageTitle); ?></title>
  <?php if ($pageDesc !== ''): ?><meta name="description" content="<?php echo $s($pageDesc); ?>">
  <?php endif; ?>
  <meta property="og:title" content="<?php echo $s($pageTitle); ?>">
  <?php if ($pageDesc !== ''): ?><meta property="og:description" content="<?php echo $s($pageDesc); ?>">
  <?php endif; ?>
  <?php if ($ogImg !== ''): ?><meta property="og:image" content="<?php echo $ogImg; ?>">
  <?php endif; ?>
  <meta property="og:type" content="<?php echo $post ? 'article' : 'website'; ?>">
  <?php foreach (array_keys($googleFonts) as $gf): ?>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=<?php echo str_replace('%20', '+', rawurlencode($gf)); ?>:wght@400;500;600;700;800&display=swap">
  <?php endforeach; ?>
  <style>
    :root{
      --nx-primary:<?php echo $s($theme['primary']); ?>;--nx-secondary:<?php echo $s($theme['secondary']); ?>;
      --nx-bg:<?php echo $s($theme['bg']); ?>;--nx-surface:<?php echo $s($theme['surface']); ?>;
      --nx-text:<?php echo $s($theme['text']); ?>;--nx-muted:<?php echo $s($theme['muted']); ?>;
      --nx-radius:<?php echo $s($theme['radius']); ?>;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    body{<?php echo bg_page_background($theme); ?>color:var(--nx-text);font-family:<?php echo $fontStack($theme['font_body']); ?>;line-height:1.65;-webkit-font-smoothing:antialiased;min-height:100vh;}
    .nxbg-page{max-width:1080px;margin:0 auto;padding:44px 20px 72px;}
    a{color:var(--nx-primary);text-decoration:none;}
    img{max-width:100%;display:block;}
    h1,h2,h3{font-family:<?php echo $fontStack($theme['font_head']); ?>;line-height:1.25;}
    /* Portada */
    .nxbg-head{text-align:center;margin:0 0 30px;}
    .nxbg-head h1{font-size:2.1rem;font-weight:800;margin:0 0 10px;color:var(--nx-text);}
    .nxbg-head p{color:var(--nx-muted);font-size:1.08rem;max-width:640px;margin:0 auto;}
    /* Banner de cabecera: imagen propia detrás del título, con efecto opcional. */
    .nxbg-head.has-banner{position:relative;overflow:hidden;border-radius:var(--nx-radius);display:flex;align-items:center;justify-content:center;min-height:<?php echo (int)bg_header_banner_height((string)$theme['header_height']); ?>px}
    .nxbg-head-bg{position:absolute;inset:0;background-size:cover;background-position:center;z-index:0}
    .nxbg-head-in{position:relative;z-index:2}
    .nxbg-head.has-banner .nxbg-head-in{padding:32px 24px}
    .nxbg-head.has-banner h1,.nxbg-head.has-banner p{color:#fff;max-width:none;}
    .nxbg-fx-dark::after{content:'';position:absolute;inset:0;background:rgba(0,0,0,.45);z-index:1}
    .nxbg-fx-gradient::after{content:'';position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.08),rgba(0,0,0,.72));z-index:1}
    .nxbg-fx-blur{filter:blur(9px);transform:scale(1.12)}
    .nxbg-fx-zoom{animation:nxbgheadzoom 14s ease-in-out infinite alternate}
    @keyframes nxbgheadzoom{from{transform:scale(1)}to{transform:scale(1.14)}}
    .nxbg-fx-grain::after{content:'';position:absolute;inset:0;z-index:1;opacity:.22;mix-blend-mode:overlay;background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2' stitchTiles='stitch'/></filter><rect width='100%25' height='100%25' filter='url(%23n)'/></svg>")}
    @media(prefers-reduced-motion:reduce){.nxbg-fx-zoom{animation:none;}}
    .nxbg-cats{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:0 0 28px;}
    .nxbg-cat{border:1.5px solid color-mix(in srgb,var(--nx-muted) 32%,transparent);background:var(--nx-surface);color:var(--nx-text);border-radius:999px;padding:6px 15px;font-size:.86rem;font-weight:600;transition:all .16s;}
    .nxbg-cat:hover{border-color:var(--nx-primary);color:var(--nx-primary);}
    .nxbg-cat.is-on{background:var(--nx-primary);border-color:var(--nx-primary);color:#fff;}
    .nxbg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(<?php echo (int)$cardM['grid_min']; ?>px,1fr));gap:24px;}
    .nxbg-grid.is-list{grid-template-columns:1fr;}
    .nxbg-card{background:var(--nx-surface);border-radius:var(--nx-radius);overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.08),0 6px 20px rgba(0,0,0,.06);display:flex;flex-direction:column;color:var(--nx-text);transition:transform .2s,box-shadow .2s;}
    .nxbg-card:hover{transform:translateY(-4px);box-shadow:0 6px 14px rgba(0,0,0,.10),0 16px 34px rgba(0,0,0,.12);}
    .is-list .nxbg-card{flex-direction:row;}
    .nxbg-card-img{aspect-ratio:16/9;overflow:hidden;background:color-mix(in srgb,var(--nx-muted) 16%,transparent);}
    .is-list .nxbg-card-img{width:<?php echo (int)$cardM['list_img']; ?>px;flex:0 0 <?php echo (int)$cardM['list_img']; ?>px;aspect-ratio:16/11;}
    .nxbg-card-img img{width:100%;height:100%;object-fit:cover;transition:transform .35s;}
    .nxbg-card:hover .nxbg-card-img img{transform:scale(1.045);}
    .nxbg-card-b{padding:<?php echo $s($cardM['pad']); ?>;display:flex;flex-direction:column;gap:9px;flex:1;}
    .nxbg-badge{align-self:flex-start;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#fff;background:var(--nx-primary);padding:3px 11px;border-radius:999px;}
    .nxbg-card h3{font-size:<?php echo $s($cardM['title']); ?>;font-weight:700;color:var(--nx-text);}
    .nxbg-ex{color:var(--nx-muted);font-size:.93rem;}
    .nxbg-tags{display:flex;flex-wrap:wrap;gap:7px;}
    .nxbg-tag{font-size:.78rem;font-weight:700;color:var(--nx-text);}
    .nxbg-meta{display:flex;align-items:center;gap:15px;color:var(--nx-muted);font-size:.82rem;margin-top:auto;padding-top:4px;}
    .nxbg-meta .ic{display:inline-flex;align-items:center;gap:5px;}
    .nxbg-meta svg{width:15px;height:15px;}
    .nxbg-empty{text-align:center;color:var(--nx-muted);padding:60px 0;font-size:1.02rem;}
    .nxbg-pager{display:flex;gap:8px;justify-content:center;margin:36px 0 0;flex-wrap:wrap;}
    .nxbg-pager a,.nxbg-pager span{min-width:40px;padding:9px 14px;border-radius:999px;border:1.5px solid color-mix(in srgb,var(--nx-muted) 28%,transparent);color:var(--nx-text);font-weight:600;font-size:.9rem;text-align:center;}
    .nxbg-pager a:hover{border-color:var(--nx-primary);color:var(--nx-primary);}
    .nxbg-pager .is-cur{background:var(--nx-primary);border-color:var(--nx-primary);color:#fff;}
    .nxbg-pager .is-off{opacity:.4;}
    /* Post */
    .nxbg-back{display:inline-flex;align-items:center;gap:7px;color:var(--nx-primary);font-weight:600;font-size:.95rem;margin:0 0 22px;}
    .nxbg-back svg{width:16px;height:16px;}
    /* Tarjeta con fondo propio: sin ella el título/texto se pintaban directamente
       sobre el fondo de página (color/degradado/imagen) y con temas oscuros o
       con imagen de fondo el texto quedaba ilegible. La portada bleed hasta los
       bordes de la tarjeta (margen negativo = padding) y el resto del contenido
       queda dentro, siempre legible sobre var(--nx-surface). */
    .nxbg-post{background:var(--nx-surface);border-radius:var(--nx-radius);padding:28px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 10px 30px rgba(0,0,0,.10);}
    .nxbg-post-cover{border-radius:var(--nx-radius) var(--nx-radius) 0 0;overflow:hidden;margin:-28px -28px 26px;aspect-ratio:16/8;background:color-mix(in srgb,var(--nx-muted) 16%,transparent);}
    .nxbg-post-cover img{width:100%;height:100%;object-fit:cover;}
    .nxbg-post h1{font-size:2.3rem;font-weight:800;margin:14px 0 14px;color:var(--nx-text);}
    .nxbg-post-meta{display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;color:var(--nx-muted);font-size:.92rem;margin:0 0 26px;}
    .nxbg-post-meta .ic{display:inline-flex;align-items:center;gap:6px;}
    .nxbg-post-meta svg{width:16px;height:16px;}
    .nxbg-content{font-size:1.06rem;color:var(--nx-text);}
    .nxbg-content h2{font-size:1.6rem;font-weight:700;margin:30px 0 12px;}
    .nxbg-content h3{font-size:1.28rem;font-weight:700;margin:24px 0 9px;}
    .nxbg-content p{margin:14px 0;}
    .nxbg-content ul,.nxbg-content ol{margin:14px 0;padding-left:26px;}
    .nxbg-content li{margin:6px 0;}
    .nxbg-content img{border-radius:calc(var(--nx-radius)*.6);margin:18px 0;}
    .nxbg-content blockquote{border-left:3px solid var(--nx-primary);padding:4px 0 4px 18px;margin:18px 0;color:var(--nx-muted);font-style:italic;}
    .nxbg-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin:26px 0;}
    .nxbg-gallery img{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:calc(var(--nx-radius)*.6);cursor:zoom-in;transition:opacity .16s;}
    .nxbg-gallery img:hover{opacity:.88;}
    .nxbg-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;border-top:1px solid color-mix(in srgb,var(--nx-muted) 22%,transparent);margin-top:32px;padding-top:22px;}
    .nxbg-btn{display:inline-flex;align-items:center;gap:8px;border:1.5px solid color-mix(in srgb,var(--nx-muted) 30%,transparent);background:var(--nx-surface);color:var(--nx-text);border-radius:999px;padding:9px 17px;font-size:.9rem;font-weight:600;cursor:pointer;transition:all .16s;font-family:inherit;}
    .nxbg-btn:hover{border-color:var(--nx-primary);color:var(--nx-primary);}
    .nxbg-btn svg{width:16px;height:16px;}
    .nxbg-btn.is-liked{background:var(--nx-primary);border-color:var(--nx-primary);color:#fff;}
    .nxbg-toast{position:fixed;left:50%;bottom:26px;transform:translate(-50%,14px);background:var(--nx-text);color:var(--nx-bg);padding:11px 22px;border-radius:999px;font-size:.9rem;opacity:0;transition:all .28s;z-index:99999;pointer-events:none;}
    .nxbg-toast.is-on{opacity:1;transform:translate(-50%,0);}
    .nxbg-lightbox{position:fixed;inset:0;background:rgba(8,10,16,.92);display:flex;align-items:center;justify-content:center;z-index:99998;cursor:zoom-out;padding:4vmin;}
    .nxbg-lightbox img{max-width:92vw;max-height:92vh;border-radius:10px;}
    @media(max-width:640px){.is-list .nxbg-card{flex-direction:column;}.is-list .nxbg-card-img{width:100%;flex:auto;}.nxbg-post{padding:18px;}.nxbg-post-cover{margin:-18px -18px 20px;}.nxbg-post h1{font-size:1.7rem;}.nxbg-head h1{font-size:1.6rem;}}
  </style>
</head>
<body>
<div class="nxbg-page">
<?php
// ═══════════════════════════════════════════════════════════════════════════
// ICONOS SVG inline
// ═══════════════════════════════════════════════════════════════════════════
$ico = [
  'heart'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
  'heartF' => '<svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
  'eye'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
  'back'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>',
  'link'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
  'mail'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
  'wa'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.174.198-.298.297-.497.1-.198.05-.371-.025-.52-.074-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>',
  'fb'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
  'tw'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
];

if ($post) {
    // ─────────────────────────────────────────────────────── POST individual ──
    // Registrar vista (dedupe por cookie para no inflar al recargar).
    $vk = 'nxbgv_' . (int)$post['id'];
    if (empty($_COOKIE[$vk])) {
        try {
            $pdo->prepare('UPDATE blog_posts SET views_count = views_count + 1 WHERE id = ?')->execute([(int)$post['id']]);
            bg_log_event($blogId, (int)$post['id'], 'view');
        } catch (Throwable $e) {}
        @setcookie($vk, '1', time() + 6 * 3600, '/');
    }

    $cover   = $img((string)($post['cover_image'] ?? ''));
    $gallery = [];
    foreach ((array)(json_decode((string)($post['gallery_json'] ?? ''), true) ?: []) as $g) {
        $u = $img((string)$g);
        if ($u !== '') $gallery[] = $u;
    }
    $hashtags = bg_hashtags_parse((string)($post['hashtags'] ?? ''));
    $dateStr  = bg_fmt_date($post['publish_at'] ?: $post['created_at'], 'd/m/Y');
    ?>
  <a class="nxbg-back" href="<?php echo $coverUrl(); ?>"><?php echo $ico['back']; ?> Volver al blog</a>
  <article class="nxbg-post" data-post-id="<?php echo (int)$post['id']; ?>" data-slug="<?php echo $s($post['slug']); ?>" data-title="<?php echo $s($post['title'] !== '' ? $post['title'] : $blog['name']); ?>">
    <?php if ($cover !== ''): ?><div class="nxbg-post-cover"><img src="<?php echo $cover; ?>" alt="<?php echo $s($post['title']); ?>"></div><?php endif; ?>
    <?php if (!empty($post['cat_name'])): ?><span class="nxbg-badge" style="background:<?php echo $s($post['cat_color'] ?: $theme['primary']); ?>"><?php echo $s($post['cat_name']); ?></span><?php endif; ?>
    <?php if ($postTitleOk): ?><h1><?php echo $s($post['title']); ?></h1><?php endif; ?>
    <div class="nxbg-post-meta">
      <?php if (!empty($layout['show_author']) && (string)$post['author'] !== ''): ?><span>Por <strong><?php echo $s($post['author']); ?></strong></span><?php endif; ?>
      <?php if (!empty($layout['show_date'])): ?><span><?php echo $s($dateStr); ?></span><?php endif; ?>
      <?php if (!empty($layout['show_views'])): ?><span class="ic"><?php echo $ico['eye']; ?> <?php echo (int)$post['views_count']; ?></span><?php endif; ?>
    </div>
    <div class="nxbg-content"><?php echo (string)($post['content_html'] ?? ''); ?></div>
    <?php if ($gallery): ?>
    <div class="nxbg-gallery"><?php foreach ($gallery as $u): ?><img loading="lazy" src="<?php echo $u; ?>" alt="" data-nxbg-zoom><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if (!empty($layout['show_hashtags']) && !empty($post['show_hashtags']) && $hashtags): ?>
    <div class="nxbg-tags" style="margin-top:20px"><?php foreach ($hashtags as $h): ?><span class="nxbg-tag"><?php echo $s($h); ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <div class="nxbg-actions">
      <?php if (!empty($layout['show_likes'])): ?>
      <button type="button" class="nxbg-btn" data-nxbg-like data-id="<?php echo (int)$post['id']; ?>"><?php echo $ico['heart']; ?> <span class="nxbg-like-n"><?php echo (int)$post['likes_count']; ?></span></button>
      <?php endif; ?>
      <button type="button" class="nxbg-btn" data-nxbg-copy><?php echo $ico['link']; ?> <span>Copiar enlace</span></button>
      <?php
      $shareMap = ['whatsapp' => ['wa', 'WhatsApp'], 'facebook' => ['fb', 'Facebook'], 'twitter' => ['tw', 'X'], 'email' => ['mail', 'Email']];
      if (!empty($layout['show_share'])):
        foreach ((array)($layout['share_channels'] ?? []) as $ch):
          if ($ch === 'copy' || !isset($shareMap[$ch])) continue; ?>
      <button type="button" class="nxbg-btn" data-nxbg-share="<?php echo $s($ch); ?>"><?php echo $ico[$shareMap[$ch][0]]; ?> <span><?php echo $s($shareMap[$ch][1]); ?></span></button>
      <?php endforeach; endif; ?>
    </div>
  </article>
    <?php
} else {
    // ─────────────────────────────────────────────────────────────── PORTADA ──
    $perPage = max(1, (int)($layout['posts_per_page'] ?? 9));
    $catId   = (int)($_GET['cat'] ?? 0);
    $page    = max(1, (int)($_GET['page'] ?? 1));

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
    $posts = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Categorías con posts publicados
    $cats = [];
    if (!empty($layout['show_categories_nav'])) {
        $st = $pdo->prepare(
            'SELECT c.id, c.name, COUNT(p.id) AS cnt
               FROM blog_categories c
               JOIN blog_posts p ON p.category_id = c.id AND ' . bg_public_post_where() . '
              WHERE c.blog_id = ? GROUP BY c.id, c.name ORDER BY c.name'
        );
        $st->execute([$blogId]);
        $cats = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $coverTitle = trim((string)($layout['cover_title'] ?? '')) !== '' ? $layout['cover_title'] : (string)$blog['name'];
    $coverSub   = trim((string)($layout['cover_subtitle'] ?? '')) !== '' ? $layout['cover_subtitle'] : (string)($blog['description'] ?? '');
    $isList     = ($layout['card_style'] ?? 'grid') === 'list';
    $bannerUrl  = $img((string)($theme['header_image'] ?? ''));
    $bannerFx   = in_array((string)($theme['header_effect'] ?? ''), ['none', 'dark', 'gradient', 'blur', 'zoom', 'grain'], true) ? (string)$theme['header_effect'] : 'none';
    ?>
  <?php if (!empty($layout['show_cover_header'])): ?>
  <header class="nxbg-head<?php echo $bannerUrl !== '' ? ' has-banner' : ''; ?>">
    <?php if ($bannerUrl !== ''): ?><div class="nxbg-head-bg<?php echo $bannerFx !== 'none' ? ' nxbg-fx-' . $bannerFx : ''; ?>" style="background-image:url('<?php echo $s($bannerUrl); ?>')"></div><?php endif; ?>
    <div class="nxbg-head-in">
      <h1><?php echo $s($coverTitle); ?></h1>
      <?php if ($coverSub !== ''): ?><p><?php echo $s($coverSub); ?></p><?php endif; ?>
    </div>
  </header>
  <?php endif; ?>

  <?php if ($cats): ?>
  <nav class="nxbg-cats">
    <a class="nxbg-cat<?php echo $catId === 0 ? ' is-on' : ''; ?>" href="<?php echo $coverUrl(); ?>">Todos</a>
    <?php foreach ($cats as $c): ?>
    <a class="nxbg-cat<?php echo $catId === (int)$c['id'] ? ' is-on' : ''; ?>" href="<?php echo $coverUrl(['cat' => (int)$c['id']]); ?>"><?php echo $s($c['name']); ?> (<?php echo (int)$c['cnt']; ?>)</a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php if (!$posts): ?>
  <div class="nxbg-empty">Todavía no hay artículos publicados en este blog.</div>
  <?php else: ?>
  <div class="nxbg-grid<?php echo $isList ? ' is-list' : ''; ?>">
    <?php foreach ($posts as $p):
        $cover    = $img((string)($p['cover_image'] ?? ''));
        $hashtags = bg_hashtags_parse((string)($p['hashtags'] ?? ''));
        $dateStr  = bg_fmt_date($p['publish_at'] ?: $p['created_at'], 'd/m/Y'); ?>
    <a class="nxbg-card" href="<?php echo $postUrl((string)$p['slug']); ?>">
      <?php if ($cover !== ''): ?><div class="nxbg-card-img"><img loading="lazy" src="<?php echo $cover; ?>" alt="<?php echo $s($p['title']); ?>"></div><?php endif; ?>
      <div class="nxbg-card-b">
        <?php if (!empty($p['cat_name'])): ?><span class="nxbg-badge" style="background:<?php echo $s($p['cat_color'] ?: $theme['primary']); ?>"><?php echo $s($p['cat_name']); ?></span><?php endif; ?>
        <?php if (!empty($p['show_title']) && (string)$p['title'] !== ''): ?><h3><?php echo $s($p['title']); ?></h3><?php endif; ?>
        <?php if (!empty($layout['show_excerpt']) && !empty($p['show_excerpt']) && (string)$p['excerpt'] !== ''): ?><p class="nxbg-ex"><?php echo $s($p['excerpt']); ?></p><?php endif; ?>
        <?php if (!empty($layout['show_hashtags']) && !empty($p['show_hashtags']) && $hashtags): ?>
        <div class="nxbg-tags"><?php foreach (array_slice($hashtags, 0, 4) as $h): ?><span class="nxbg-tag"><?php echo $s($h); ?></span><?php endforeach; ?></div>
        <?php endif; ?>
        <div class="nxbg-meta">
          <?php if (!empty($layout['show_date'])): ?><span><?php echo $s($dateStr); ?></span><?php endif; ?>
          <?php if (!empty($layout['show_likes'])): ?><span class="ic"><?php echo $ico['heart']; ?> <?php echo (int)$p['likes_count']; ?></span><?php endif; ?>
          <?php if (!empty($layout['show_views'])): ?><span class="ic"><?php echo $ico['eye']; ?> <?php echo (int)$p['views_count']; ?></span><?php endif; ?>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="nxbg-pager">
    <?php if ($page > 1): ?><a href="<?php echo $coverUrl(array_filter(['cat' => $catId ?: null, 'page' => $page - 1])); ?>">‹</a><?php else: ?><span class="is-off">‹</span><?php endif; ?>
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <?php if ($i === $page): ?><span class="is-cur"><?php echo $i; ?></span>
      <?php else: ?><a href="<?php echo $coverUrl(array_filter(['cat' => $catId ?: null, 'page' => $i])); ?>"><?php echo $i; ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?php echo $coverUrl(array_filter(['cat' => $catId ?: null, 'page' => $page + 1])); ?>">›</a><?php else: ?><span class="is-off">›</span><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
    <?php
}
?>
</div>

<script>
(function(){
  var API = <?php echo json_encode($apiUrlRaw, JSON_UNESCAPED_SLASHES); ?>;
  var TOKEN = <?php echo json_encode($token, JSON_UNESCAPED_SLASHES); ?>;

  function fp(){try{var v=localStorage.getItem('nxbg_fp');if(!v){v='fp'+Date.now().toString(36)+Math.random().toString(36).slice(2,12);localStorage.setItem('nxbg_fp',v);}return v;}catch(e){return 'fp-anon';}}
  function likedMap(){try{return JSON.parse(localStorage.getItem('nxbg_likes')||'{}');}catch(e){return{};}}
  function setLiked(id,on){try{var m=likedMap();if(on)m[id]=1;else delete m[id];localStorage.setItem('nxbg_likes',JSON.stringify(m));}catch(e){}}
  function apiPost(data){data.blog=TOKEN;return fetch(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)}).then(function(r){return r.json();}).catch(function(){return{ok:false};});}
  function toast(msg){var t=document.createElement('div');t.className='nxbg-toast';t.textContent=msg;document.body.appendChild(t);setTimeout(function(){t.classList.add('is-on');},10);setTimeout(function(){t.classList.remove('is-on');setTimeout(function(){t.remove();},300);},2200);}
  function copy(text){if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(text).then(function(){toast('Enlace copiado');},leg);}else leg();function leg(){var ta=document.createElement('textarea');ta.value=text;ta.style.position='fixed';ta.style.opacity='0';document.body.appendChild(ta);ta.select();try{document.execCommand('copy');toast('Enlace copiado');}catch(e){}ta.remove();}}

  // Estado inicial del botón like desde localStorage
  var likeBtn=document.querySelector('[data-nxbg-like]');
  if(likeBtn){
    var id=likeBtn.getAttribute('data-id');
    if(likedMap()[id]){likeBtn.classList.add('is-liked');likeBtn.querySelector('svg').setAttribute('fill','currentColor');}
    likeBtn.addEventListener('click',function(){
      var liked=likeBtn.classList.contains('is-liked');
      apiPost({op:liked?'unlike':'like',post_id:parseInt(id,10),fingerprint:fp()}).then(function(d){
        if(!d||!d.ok)return;
        setLiked(id,!liked);
        likeBtn.classList.toggle('is-liked',!liked);
        likeBtn.querySelector('svg').setAttribute('fill',!liked?'currentColor':'none');
        var n=likeBtn.querySelector('.nxbg-like-n');if(n)n.textContent=(d.likes|0);
      });
    });
  }
  // Copiar enlace
  var copyBtn=document.querySelector('[data-nxbg-copy]');
  if(copyBtn)copyBtn.addEventListener('click',function(){copy(location.href);});
  // Compartir
  var art=document.querySelector('.nxbg-post');
  document.querySelectorAll('[data-nxbg-share]').forEach(function(b){
    b.addEventListener('click',function(){
      var ch=b.getAttribute('data-nxbg-share');
      var url=location.href, title=art?art.getAttribute('data-title'):document.title, id=art?parseInt(art.getAttribute('data-post-id'),10):0;
      apiPost({op:'share',post_id:id,channel:ch});
      var dest='';
      if(ch==='email'){location.href='mailto:?subject='+encodeURIComponent(title)+'&body='+encodeURIComponent(url);return;}
      if(ch==='whatsapp')dest='https://wa.me/?text='+encodeURIComponent(title+' '+url);
      if(ch==='facebook')dest='https://www.facebook.com/sharer/sharer.php?u='+encodeURIComponent(url);
      if(ch==='twitter')dest='https://twitter.com/intent/tweet?text='+encodeURIComponent(title)+'&url='+encodeURIComponent(url);
      if(dest)window.open(dest,'_blank','noopener,width=640,height=520');
    });
  });
  // Lightbox galería
  document.querySelectorAll('[data-nxbg-zoom]').forEach(function(im){
    im.addEventListener('click',function(){var lb=document.createElement('div');lb.className='nxbg-lightbox';var g=document.createElement('img');g.src=im.getAttribute('src');lb.appendChild(g);lb.addEventListener('click',function(){lb.remove();});document.body.appendChild(lb);});
  });
})();
</script>
</body>
</html>
