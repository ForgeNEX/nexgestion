<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * BLOG · public/embed.php — script embebible.
 * El usuario pega en su web:
 *   <div data-nxblog="TOKEN"></div>
 *   <script src=".../router.php?public=blog/embed&blog=TOKEN" async></script>
 * Este endpoint emite el renderer JS completo (portada + post + likes +
 * compartir), con estilos scoped bajo .nxbg-root y tema vivo desde el CRM.
 */

if (!isset($GLOBALS['pdo'])) {
    foreach ([__DIR__ . '/../../../db.php', __DIR__ . '/../../db.php'] as $f) {
        if (is_file($f)) { require_once $f; break; }
    }
}
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');

$token = trim((string)($_GET['blog'] ?? ''));
$blog  = null;
try { $blog = $token !== '' ? bg_blog_by_token($token) : null; } catch (Throwable $e) { error_log('[blog embed] ' . $e->getMessage()); }

if (!$blog || (string)$blog['status'] !== 'active') {
    echo "console.warn('[nxblog] Blog no disponible o inactivo.');";
    exit;
}

$cfg = json_encode([
    'api'   => bg_public_url('blog/api'),
    'token' => $token,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS);

echo '(function(){var CFG=' . $cfg . ';';
echo <<<'NXBGJS'

  // Guard por token: no re-inicializar si el script se incluye dos veces
  window.__nxbgLoaded = window.__nxbgLoaded || {};
  if (window.__nxbgLoaded[CFG.token]) return;
  window.__nxbgLoaded[CFG.token] = true;

  function boot() {
    var mount = document.querySelector('div[data-nxblog="' + CFG.token + '"]');
    if (!mount) { console.warn('[nxblog] No se encontró <div data-nxblog="' + CFG.token + '">'); return; }

    var root = document.createElement('div');
    root.className = 'nxbg-root';
    mount.appendChild(root);

    var state = { theme: null, layout: null, blog: null, page: 1, pages: 1, cat: 0, posts: [], current: null, cssDone: false };

    // ── util ────────────────────────────────────────────────────────────────
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function fp() {
      try {
        var v = localStorage.getItem('nxbg_fp');
        if (!v) { v = 'fp' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12); localStorage.setItem('nxbg_fp', v); }
        return v;
      } catch (e) { return 'fp-anon'; }
    }
    function likedMap() { try { return JSON.parse(localStorage.getItem('nxbg_likes') || '{}'); } catch (e) { return {}; } }
    function setLiked(id, on) {
      try { var m = likedMap(); if (on) m[id] = 1; else delete m[id]; localStorage.setItem('nxbg_likes', JSON.stringify(m)); } catch (e) {}
    }
    function apiGet(params) {
      var q = new URLSearchParams(params); q.set('blog', CFG.token);
      var sep = CFG.api.indexOf('?') >= 0 ? '&' : '?';
      return fetch(CFG.api + sep + q.toString()).then(function (r) { return r.json(); });
    }
    function apiPost(data) {
      data.blog = CFG.token;
      return fetch(CFG.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
        .then(function (r) { return r.json(); }).catch(function () { return { ok: false }; });
    }
    function toast(msg) {
      var t = document.createElement('div');
      t.className = 'nxbg-toast'; t.textContent = msg;
      root.appendChild(t);
      setTimeout(function () { t.classList.add('nxbg-toast-on'); }, 10);
      setTimeout(function () { t.classList.remove('nxbg-toast-on'); setTimeout(function () { t.remove(); }, 300); }, 2200);
    }
    function copyText(text, okMsg) {
      function done() { toast(okMsg || 'Enlace copiado'); }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { legacy(); });
      } else { legacy(); }
      function legacy() {
        var ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        ta.remove();
      }
    }
    function postLink(slug) { return location.href.split('#')[0] + '#nxb/' + slug; }

    // ── theming ────────────────────────────────────────────────────────────
    function fontStack(f) { return (!f || f === 'inherit') ? 'inherit' : '"' + f + '", inherit'; }
    function loadGoogleFont(f) {
      if (!f || f === 'inherit') return;
      var id = 'nxbg-font-' + f.replace(/\W+/g, '-');
      if (document.getElementById(id)) return;
      var l = document.createElement('link');
      l.id = id; l.rel = 'stylesheet';
      l.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(f).replace(/%20/g, '+') + ':wght@400;600;700;800&display=swap';
      document.head.appendChild(l);
    }
    function injectCss(theme) {
      if (state.cssDone) return;
      state.cssDone = true;
      loadGoogleFont(theme.font_head); loadGoogleFont(theme.font_body);
      var cardSize = (state.layout && state.layout.card_size) || 'md';
      var cardM = { sm: { min: 220, list: 190, pad: '12px 14px', title: '1.0rem' },
                    lg: { min: 360, list: 340, pad: '22px 24px', title: '1.42rem' } }[cardSize]
                  || { min: 280, list: 280, pad: '16px 18px 14px', title: '1.15rem' };
      var css = ''
        + '.nxbg-root{--nxbg-primary:' + theme.primary + ';--nxbg-secondary:' + theme.secondary + ';--nxbg-bg:' + theme.bg + ';--nxbg-surface:' + theme.surface + ';--nxbg-text:' + theme.text + ';--nxbg-muted:' + theme.muted + ';--nxbg-radius:' + theme.radius + ';'
        + 'font-family:' + fontStack(theme.font_body) + ';color:var(--nxbg-text);line-height:1.6;box-sizing:border-box;max-width:100%;}'
        + '.nxbg-root *,.nxbg-root *::before,.nxbg-root *::after{box-sizing:border-box;}'
        + '.nxbg-root img{max-width:100%;display:block;}'
        + '.nxbg-root a{color:var(--nxbg-primary);}'
        + '.nxbg-head{text-align:center;margin:0 0 28px;}'
        + '.nxbg-head h1{font-family:' + fontStack(theme.font_head) + ';font-size:2rem;font-weight:800;margin:0 0 8px;color:var(--nxbg-text);}'
        + '.nxbg-head p{color:var(--nxbg-muted);margin:0;font-size:1.05rem;}'
        // Banner de cabecera: imagen propia detrás del título, con efecto opcional.
        + '.nxbg-head.nxbg-banner{position:relative;overflow:hidden;border-radius:var(--nxbg-radius);display:flex;align-items:center;justify-content:center;min-height:' + ({ sm: 160, lg: 340 }[theme.header_height] || 240) + 'px;}'
        + '.nxbg-head-bg{position:absolute;inset:0;background-size:cover;background-position:center;z-index:0;}'
        + '.nxbg-head-in{position:relative;z-index:2;}'
        + '.nxbg-head.nxbg-banner .nxbg-head-in{padding:32px 24px;}'
        + '.nxbg-head.nxbg-banner h1,.nxbg-head.nxbg-banner p{color:#fff;}'
        + '.nxbg-fx-dark::after{content:"";position:absolute;inset:0;background:rgba(0,0,0,.45);z-index:1;}'
        + '.nxbg-fx-gradient::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.08),rgba(0,0,0,.72));z-index:1;}'
        + '.nxbg-fx-blur{filter:blur(9px);transform:scale(1.12);}'
        + '.nxbg-fx-zoom{animation:nxbgheadzoom 14s ease-in-out infinite alternate;}'
        + '@keyframes nxbgheadzoom{from{transform:scale(1);}to{transform:scale(1.14);}}'
        + '.nxbg-fx-grain::after{content:"";position:absolute;inset:0;z-index:1;opacity:.22;mix-blend-mode:overlay;background-image:url(\'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg"><filter id="n"><feTurbulence type="fractalNoise" baseFrequency="0.9" numOctaves="2" stitchTiles="stitch"/></filter><rect width="100%" height="100%" filter="url(%23n)"/></svg>\');}'
        + '.nxbg-blocks h2{font-family:' + fontStack(theme.font_head) + ';font-size:1.4rem;font-weight:700;margin:18px 0 8px;}'
        + '.nxbg-blocks p{color:var(--nxbg-muted);margin:6px 0;}'
        + '.nxbg-blocks hr{border:0;border-top:1px solid color-mix(in srgb,var(--nxbg-muted) 25%,transparent);margin:18px 0;}'
        + '.nxbg-cats{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:0 0 24px;}'
        + '.nxbg-cat{border:1.5px solid color-mix(in srgb,var(--nxbg-muted) 30%,transparent);background:var(--nxbg-surface);color:var(--nxbg-text);border-radius:999px;padding:6px 14px;font-size:.85rem;cursor:pointer;transition:all .18s;font-family:inherit;}'
        + '.nxbg-cat:hover{border-color:var(--nxbg-primary);color:var(--nxbg-primary);}'
        + '.nxbg-cat.nxbg-on{background:var(--nxbg-primary);border-color:var(--nxbg-primary);color:#fff;}'
        + '.nxbg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(' + cardM.min + 'px,1fr));gap:22px;}'
        + '.nxbg-grid.nxbg-list{grid-template-columns:1fr;}'
        + '.nxbg-card{background:var(--nxbg-surface);border-radius:var(--nxbg-radius);overflow:hidden;cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.07),0 4px 14px rgba(0,0,0,.05);transition:transform .2s,box-shadow .2s;display:flex;flex-direction:column;}'
        + '.nxbg-card:hover{transform:translateY(-4px);box-shadow:0 4px 10px rgba(0,0,0,.08),0 12px 28px rgba(0,0,0,.10);}'
        + '@keyframes nxbgIn{from{opacity:0;transform:translateY(12px);}to{opacity:1;transform:none;}}'
        + '.nxbg-card{animation:nxbgIn .45s ease both;}'
        + '.nxbg-card:nth-child(2){animation-delay:.06s;}.nxbg-card:nth-child(3){animation-delay:.12s;}.nxbg-card:nth-child(4){animation-delay:.18s;}.nxbg-card:nth-child(5){animation-delay:.24s;}.nxbg-card:nth-child(6){animation-delay:.3s;}'
        + '.nxbg-post{animation:nxbgIn .4s ease both;}'
        + '@media (prefers-reduced-motion:reduce){.nxbg-root,.nxbg-root *{animation:none!important;transition:none!important;}}'
        + '.nxbg-list .nxbg-card{flex-direction:row;}'
        + '.nxbg-list .nxbg-card .nxbg-card-img{width:' + cardM.list + 'px;flex:0 0 ' + cardM.list + 'px;aspect-ratio:16/10;}'
        + '.nxbg-card-img{aspect-ratio:16/9;overflow:hidden;background:color-mix(in srgb,var(--nxbg-muted) 15%,transparent);}'
        + '.nxbg-card-img img{width:100%;height:100%;object-fit:cover;transition:transform .35s;}'
        + '.nxbg-card:hover .nxbg-card-img img{transform:scale(1.045);}'
        + '.nxbg-card-body{padding:' + cardM.pad + ';display:flex;flex-direction:column;gap:8px;flex:1;}'
        + '.nxbg-badge{display:inline-block;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;padding:3px 10px;border-radius:999px;color:#fff;background:var(--nxbg-primary);align-self:flex-start;}'
        + '.nxbg-card h3{font-family:' + fontStack(theme.font_head) + ';font-size:' + cardM.title + ';font-weight:700;margin:0;line-height:1.35;color:var(--nxbg-text);}'
        + '.nxbg-excerpt{color:var(--nxbg-muted);font-size:.92rem;margin:0;}'
        + '.nxbg-tags{display:flex;flex-wrap:wrap;gap:6px;}'
        + '.nxbg-tag{font-size:.78rem;font-weight:700;color:var(--nxbg-text);}'
        + '.nxbg-meta{display:flex;align-items:center;gap:14px;color:var(--nxbg-muted);font-size:.82rem;margin-top:auto;padding-top:6px;}'
        + '.nxbg-heart{display:inline-flex;align-items:center;gap:5px;color:var(--nxbg-muted);}'
        + '.nxbg-heart svg{width:15px;height:15px;}'
        + '.nxbg-more{display:block;margin:28px auto 0;background:var(--nxbg-primary);color:#fff;border:0;border-radius:999px;padding:11px 30px;font-size:.95rem;font-weight:600;cursor:pointer;transition:opacity .18s,transform .18s;font-family:inherit;}'
        + '.nxbg-more:hover{opacity:.9;transform:translateY(-1px);}'
        + '.nxbg-empty{text-align:center;color:var(--nxbg-muted);padding:44px 0;}'
        + '.nxbg-back{background:none;border:0;color:var(--nxbg-primary);font-size:.95rem;font-weight:600;cursor:pointer;padding:0;margin:0 0 20px;display:inline-flex;align-items:center;gap:6px;font-family:inherit;}'
        // Tarjeta con fondo propio para el post (sin ella el título/texto se
        // pintaban directamente sobre lo que hubiera detrás en la web anfitriona).
        + '.nxbg-post{background:var(--nxbg-surface);border-radius:var(--nxbg-radius);padding:24px;box-shadow:0 1px 3px rgba(0,0,0,.07),0 10px 26px rgba(0,0,0,.09);}'
        + '.nxbg-post-cover{border-radius:var(--nxbg-radius) var(--nxbg-radius) 0 0;overflow:hidden;margin:-24px -24px 22px;aspect-ratio:16/8;background:color-mix(in srgb,var(--nxbg-muted) 15%,transparent);}'
        + '.nxbg-post-cover img{width:100%;height:100%;object-fit:cover;}'
        + '.nxbg-post h1{font-family:' + fontStack(theme.font_head) + ';font-size:2.1rem;font-weight:800;line-height:1.2;margin:0 0 12px;color:var(--nxbg-text);}'
        + '.nxbg-post-meta{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;color:var(--nxbg-muted);font-size:.9rem;margin:0 0 22px;}'
        + '.nxbg-content{font-size:1.03rem;}'
        + '.nxbg-content h2{font-family:' + fontStack(theme.font_head) + ';font-size:1.5rem;font-weight:700;margin:28px 0 10px;}'
        + '.nxbg-content h3{font-family:' + fontStack(theme.font_head) + ';font-size:1.2rem;font-weight:700;margin:22px 0 8px;}'
        + '.nxbg-content p{margin:12px 0;}'
        + '.nxbg-content ul,.nxbg-content ol{margin:12px 0;padding-left:26px;}'
        + '.nxbg-content img{border-radius:calc(var(--nxbg-radius)*.6);margin:14px 0;}'
        + '.nxbg-content a{color:var(--nxbg-primary);}'
        + '.nxbg-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin:22px 0;}'
        + '.nxbg-gallery img{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:calc(var(--nxbg-radius)*.6);cursor:zoom-in;transition:opacity .18s;}'
        + '.nxbg-gallery img:hover{opacity:.88;}'
        + '.nxbg-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;border-top:1px solid color-mix(in srgb,var(--nxbg-muted) 22%,transparent);margin-top:28px;padding-top:18px;}'
        + '.nxbg-btn{display:inline-flex;align-items:center;gap:7px;border:1.5px solid color-mix(in srgb,var(--nxbg-muted) 30%,transparent);background:var(--nxbg-surface);color:var(--nxbg-text);border-radius:999px;padding:8px 16px;font-size:.88rem;font-weight:600;cursor:pointer;transition:all .18s;font-family:inherit;}'
        + '.nxbg-btn:hover{border-color:var(--nxbg-primary);color:var(--nxbg-primary);}'
        + '.nxbg-btn svg{width:16px;height:16px;}'
        + '.nxbg-btn-like.nxbg-liked{background:var(--nxbg-primary);border-color:var(--nxbg-primary);color:#fff;}'
        + '.nxbg-btn-like svg{transition:transform .25s cubic-bezier(.34,1.56,.64,1);}'
        + '.nxbg-btn-like.nxbg-pop svg{transform:scale(1.45);}'
        + '.nxbg-toast{position:fixed;left:50%;bottom:26px;transform:translate(-50%,14px);background:var(--nxbg-text);color:var(--nxbg-bg);padding:10px 20px;border-radius:999px;font-size:.88rem;opacity:0;transition:all .28s;z-index:99999;pointer-events:none;}'
        + '.nxbg-toast-on{opacity:1;transform:translate(-50%,0);}'
        + '.nxbg-lightbox{position:fixed;inset:0;background:rgba(10,12,18,.9);display:flex;align-items:center;justify-content:center;z-index:99998;cursor:zoom-out;padding:4vmin;}'
        + '.nxbg-lightbox img{max-width:92vw;max-height:92vh;width:auto;height:auto;border-radius:8px;}'
        + '.nxbg-loading{text-align:center;color:var(--nxbg-muted);padding:44px 0;}'
        + '@media (max-width:640px){.nxbg-list .nxbg-card{flex-direction:column;}.nxbg-list .nxbg-card .nxbg-card-img{width:100%;flex:auto;}.nxbg-post{padding:16px;}.nxbg-post-cover{margin:-16px -16px 18px;}.nxbg-post h1{font-size:1.6rem;}.nxbg-head h1{font-size:1.55rem;}}';
      var st = document.getElementById('nxbg-css-' + CFG.token);
      if (!st) { st = document.createElement('style'); st.id = 'nxbg-css-' + CFG.token; document.head.appendChild(st); }
      st.textContent = css;
    }

    // ── iconos svg inline ───────────────────────────────────────────────────
    var I = {
      heart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
      heartFill: '<svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
      link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
      share: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" x2="12" y1="2" y2="15"/></svg>',
      mail: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
      back: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>',
      eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
      wa: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.174.198-.298.297-.497.1-.198.05-.371-.025-.52-.074-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>',
      fb: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
      tw: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>'
    };

    // ── portada ─────────────────────────────────────────────────────────────
    function cardHtml(p) {
      var L = state.layout;
      var h = '<article class="nxbg-card" data-nxbg-act="open" data-slug="' + esc(p.slug) + '">';
      if (p.cover) h += '<div class="nxbg-card-img"><img loading="lazy" src="' + esc(p.cover) + '" alt="' + esc(p.title) + '"></div>';
      h += '<div class="nxbg-card-body">';
      if (p.category) h += '<span class="nxbg-badge"' + (p.category.color ? ' style="background:' + esc(p.category.color) + '"' : '') + '>' + esc(p.category.name) + '</span>';
      if (p.show_title !== false && p.title) h += '<h3>' + esc(p.title) + '</h3>';
      if (L.show_excerpt && p.show_excerpt !== false && p.excerpt) h += '<p class="nxbg-excerpt">' + esc(p.excerpt) + '</p>';
      if (L.show_hashtags && p.show_hashtags !== false && p.hashtags && p.hashtags.length) {
        h += '<div class="nxbg-tags">' + p.hashtags.map(function (t) { return '<span class="nxbg-tag">' + esc(t) + '</span>'; }).join('') + '</div>';
      }
      h += '<div class="nxbg-meta">';
      if (L.show_date) h += '<span>' + esc(p.date) + '</span>';
      if (L.show_likes) h += '<span class="nxbg-heart">' + I.heart + '<span>' + (p.likes | 0) + '</span></span>';
      if (L.show_views) h += '<span class="nxbg-heart">' + I.eye + '<span>' + (p.views | 0) + '</span></span>';
      h += '</div></div></article>';
      return h;
    }

    function blocksHtml(blocks) {
      if (!blocks || !blocks.length) return '';
      var h = '<div class="nxbg-blocks">';
      blocks.forEach(function (b) {
        if (!b || typeof b !== 'object') return;
        if (b.type === 'heading') h += '<h2>' + esc(b.text) + '</h2>';
        else if (b.type === 'text') h += '<p>' + esc(b.text) + '</p>';
        else if (b.type === 'divider') h += '<hr>';
      });
      return h + '</div>';
    }

    function renderCover() {
      var L = state.layout, B = state.blog, T = state.theme;
      var h = '';
      if (L.show_cover_header) {
        var banner = T && T.header_image;
        var fx = (T && ['dark', 'gradient', 'blur', 'zoom', 'grain'].indexOf(T.header_effect) >= 0) ? T.header_effect : '';
        h += '<header class="nxbg-head' + (banner ? ' nxbg-banner' : '') + '">';
        if (banner) h += '<div class="nxbg-head-bg' + (fx ? ' nxbg-fx-' + fx : '') + '" style="background-image:url(\'' + esc(banner) + '\')"></div>';
        h += '<div class="nxbg-head-in"><h1>' + esc(L.cover_title || B.name) + '</h1>';
        var sub = L.cover_subtitle || B.description;
        if (sub) h += '<p>' + esc(sub) + '</p>';
        h += '</div></header>';
      }
      h += blocksHtml(L.header_blocks);
      if (L.show_categories_nav && state.categories && state.categories.length) {
        h += '<nav class="nxbg-cats"><button type="button" class="nxbg-cat' + (state.cat === 0 ? ' nxbg-on' : '') + '" data-nxbg-act="cat" data-cat="0">Todos</button>';
        state.categories.forEach(function (c) {
          h += '<button type="button" class="nxbg-cat' + (state.cat === c.id ? ' nxbg-on' : '') + '" data-nxbg-act="cat" data-cat="' + c.id + '">' + esc(c.name) + ' (' + c.count + ')</button>';
        });
        h += '</nav>';
      }
      if (state.posts.length) {
        h += '<div class="nxbg-grid' + (L.card_style === 'list' ? ' nxbg-list' : '') + '">' + state.posts.map(cardHtml).join('') + '</div>';
        if (state.page < state.pages) h += '<button type="button" class="nxbg-more" data-nxbg-act="more">Cargar más artículos</button>';
      } else {
        h += '<p class="nxbg-empty">Todavía no hay artículos publicados.</p>';
      }
      h += blocksHtml(L.footer_blocks);
      root.innerHTML = h;
    }

    function showCover(push) {
      state.current = null;
      if (push !== false && location.hash.indexOf('#nxb/') === 0) {
        try { history.pushState(null, '', location.href.split('#')[0]); } catch (e) { location.hash = ''; }
      }
      if (state.posts.length && state.theme) { renderCover(); scrollTop(); return; }
      root.innerHTML = '<p class="nxbg-loading">Cargando…</p>';
      apiGet({ op: 'cover', page: state.page, cat: state.cat }).then(function (d) {
        if (!d.ok) { fail(); return; }
        adopt(d);
        state.posts = d.posts; state.page = d.page; state.pages = d.pages; state.categories = d.categories;
        renderCover(); scrollTop();
      }).catch(fail);
    }

    function loadMore(btn) {
      btn.disabled = true; btn.textContent = 'Cargando…';
      apiGet({ op: 'cover', page: state.page + 1, cat: state.cat }).then(function (d) {
        if (!d.ok) return;
        state.posts = state.posts.concat(d.posts); state.page = d.page; state.pages = d.pages;
        renderCover();
      });
    }

    function filterCat(id) {
      state.cat = id; state.posts = []; state.page = 1;
      showCover(false);
    }

    // ── post ────────────────────────────────────────────────────────────────
    function shareBtnHtml(ch) {
      var map = {
        whatsapp: [I.wa, 'WhatsApp'], facebook: [I.fb, 'Facebook'], twitter: [I.tw, 'X'],
        email: [I.mail, 'Email'], copy: [I.link, 'Copiar enlace']
      };
      if (!map[ch]) return '';
      return '<button type="button" class="nxbg-btn" data-nxbg-act="share" data-ch="' + ch + '">' + map[ch][0] + '<span>' + map[ch][1] + '</span></button>';
    }

    function renderPost(p) {
      var L = state.layout;
      var liked = !!likedMap()[p.id];
      var h = '<button type="button" class="nxbg-back" data-nxbg-act="back">' + I.back + ' Volver al blog</button>';
      h += '<article class="nxbg-post" data-post-id="' + p.id + '" data-slug="' + esc(p.slug) + '" data-title="' + esc(p.title || (state.blog && state.blog.name) || '') + '">';
      if (p.cover) h += '<div class="nxbg-post-cover"><img src="' + esc(p.cover) + '" alt="' + esc(p.title) + '"></div>';
      if (p.category) h += '<span class="nxbg-badge"' + (p.category.color ? ' style="background:' + esc(p.category.color) + '"' : '') + '>' + esc(p.category.name) + '</span>';
      if (p.show_title !== false && p.title) h += '<h1>' + esc(p.title) + '</h1>';
      h += '<div class="nxbg-post-meta">';
      if (L.show_author && p.author) h += '<span>Por <strong>' + esc(p.author) + '</strong></span>';
      if (L.show_date) h += '<span>' + esc(p.date) + '</span>';
      if (L.show_views) h += '<span class="nxbg-heart">' + I.eye + '<span>' + (p.views | 0) + '</span></span>';
      h += '</div>';
      h += '<div class="nxbg-content">' + (p.content_html || '') + '</div>';
      if (p.gallery && p.gallery.length) {
        h += '<div class="nxbg-gallery">' + p.gallery.map(function (u) {
          return '<img loading="lazy" src="' + esc(u) + '" alt="" data-nxbg-act="img">';
        }).join('') + '</div>';
      }
      if (L.show_hashtags && p.show_hashtags !== false && p.hashtags && p.hashtags.length) {
        h += '<div class="nxbg-tags" style="margin-top:18px">' + p.hashtags.map(function (t) { return '<span class="nxbg-tag">' + esc(t) + '</span>'; }).join('') + '</div>';
      }
      var actions = '';
      if (L.show_likes) {
        actions += '<button type="button" class="nxbg-btn nxbg-btn-like' + (liked ? ' nxbg-liked' : '') + '" data-nxbg-act="like" data-id="' + p.id + '">'
          + (liked ? I.heartFill : I.heart) + '<span class="nxbg-like-n">' + (p.likes | 0) + '</span></button>';
      }
      actions += '<button type="button" class="nxbg-btn" data-nxbg-act="copylink">' + I.link + '<span>Copiar enlace</span></button>';
      if (L.show_share && L.share_channels && L.share_channels.length) {
        actions += (L.share_channels || []).map(shareBtnHtml).join('');
      }
      if (actions) h += '<div class="nxbg-actions">' + actions + '</div>';
      h += '</article>';
      root.innerHTML = h;
    }

    function showPost(slug) {
      root.innerHTML = '<p class="nxbg-loading">Cargando artículo…</p>';
      apiGet({ op: 'post', slug: slug }).then(function (d) {
        if (!d.ok || !d.post) { showCover(false); return; }
        adopt(d);
        state.current = d.post;
        renderPost(d.post); scrollTop();
        // Registrar vista (una por sesión y post)
        try {
          var k = 'nxbg_v_' + d.post.id;
          if (!sessionStorage.getItem(k)) { sessionStorage.setItem(k, '1'); apiPost({ op: 'view', post_id: d.post.id }); }
        } catch (e) { apiPost({ op: 'view', post_id: d.post.id }); }
      }).catch(fail);
    }

    function adopt(d) {
      if (d.layout) state.layout = d.layout;
      if (d.theme) { state.theme = d.theme; injectCss(d.theme); }
      if (d.blog) state.blog = d.blog;
    }
    function fail() { root.innerHTML = '<p class="nxbg-empty">No se pudo cargar el blog.</p>'; }
    function scrollTop() {
      try {
        var y = root.getBoundingClientRect().top + window.pageYOffset - 24;
        if (Math.abs(window.pageYOffset - y) > 60) window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
      } catch (e) {}
    }

    // ── interacción (delegación en root) ────────────────────────────────────
    function doLike(btn) {
      var id = parseInt(btn.getAttribute('data-id'), 10);
      var liked = btn.classList.contains('nxbg-liked');
      var n = btn.querySelector('.nxbg-like-n');
      btn.classList.add('nxbg-pop');
      setTimeout(function () { btn.classList.remove('nxbg-pop'); }, 260);
      apiPost({ op: liked ? 'unlike' : 'like', post_id: id, fingerprint: fp() }).then(function (d) {
        if (!d.ok) return;
        setLiked(id, !liked);
        btn.classList.toggle('nxbg-liked', !liked);
        btn.innerHTML = (!liked ? I.heartFill : I.heart) + '<span class="nxbg-like-n">' + (d.likes | 0) + '</span>';
      });
    }
    function doShare(ch) {
      var art = root.querySelector('.nxbg-post');
      if (!art) return;
      var id = parseInt(art.getAttribute('data-post-id'), 10);
      var slug = art.getAttribute('data-slug') || '';
      var title = art.getAttribute('data-title') || '';
      var url = postLink(slug);
      apiPost({ op: 'share', post_id: id, channel: ch });
      if (ch === 'copy') { copyText(url); return; }
      if (ch === 'email') { location.href = 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent(url); return; }
      var dest = '';
      if (ch === 'whatsapp') dest = 'https://wa.me/?text=' + encodeURIComponent(title + ' ' + url);
      if (ch === 'facebook') dest = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url);
      if (ch === 'twitter') dest = 'https://twitter.com/intent/tweet?text=' + encodeURIComponent(title) + '&url=' + encodeURIComponent(url);
      if (dest) window.open(dest, '_blank', 'noopener,width=640,height=520');
    }
    function openLightbox(src) {
      var lb = document.createElement('div');
      lb.className = 'nxbg-lightbox';
      var img = document.createElement('img'); img.src = src;
      lb.appendChild(img);
      lb.addEventListener('click', function () { lb.remove(); });
      document.body.appendChild(lb);
    }

    root.addEventListener('click', function (ev) {
      var el = ev.target.closest ? ev.target.closest('[data-nxbg-act]') : null;
      if (!el || !root.contains(el)) return;
      var act = el.getAttribute('data-nxbg-act');
      if (act === 'open') { location.hash = '#nxb/' + el.getAttribute('data-slug'); }
      else if (act === 'back') { showCover(true); }
      else if (act === 'cat') { filterCat(parseInt(el.getAttribute('data-cat'), 10) || 0); }
      else if (act === 'more') { loadMore(el); }
      else if (act === 'like') { ev.stopPropagation(); doLike(el); }
      else if (act === 'share') { ev.stopPropagation(); doShare(el.getAttribute('data-ch')); }
      else if (act === 'copylink') {
        var art = root.querySelector('.nxbg-post');
        if (art) copyText(postLink(art.getAttribute('data-slug') || ''));
      }
      else if (act === 'img') { openLightbox(el.getAttribute('src')); }
    });

    // ── routing por hash ────────────────────────────────────────────────────
    function route() {
      var m = /^#nxb\/(.+)$/.exec(location.hash || '');
      if (m && m[1]) showPost(decodeURIComponent(m[1]));
      else showCover(false);
    }
    window.addEventListener('hashchange', route);
    route();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

NXBGJS;
echo '})();';
