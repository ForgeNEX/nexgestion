<?php
/**
 * BLOG · Vista blog_post_detail: detalle de un post en el CRM.
 * Preview del post con el tema del blog · estadísticas (likes, vistas,
 * shares por canal) · hashtags y tags · historial de cambios · acciones.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash  = $module_action_result ?? null;
$blogId = (int)($_GET['blog_id'] ?? 0);
$id     = (int)($_GET['id'] ?? 0);
if ($blogId) bg_promote_due_scheduled($blogId);
$blog   = $blogId ? bg_blog($blogId) : null;
$p      = $id ? bg_post($id) : null;

if (!$blog || !$p || (int)$p['blog_id'] !== $blogId) {
    bg_ui_css();
    echo '<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell"><div class="bg-card bg-card-pad bg-empty">'
       . bg_ico('file-x') . '<p>Post no encontrado. <a class="bg-mono" style="color:var(--bg-accent-ink);font-weight:700" href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">← Mis blogs</a></p></div></div></div></div>';
    return;
}

$theme  = bg_theme($blog);
$layout = bg_layout($blog);

$cat = null;
if ($p['category_id']) {
    $st = $pdo->prepare('SELECT * FROM blog_categories WHERE id = ?');
    $st->execute([(int)$p['category_id']]);
    $cat = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$st = $pdo->prepare('SELECT t.* FROM blog_tags t JOIN blog_post_tags pt ON pt.tag_id = t.id WHERE pt.post_id = ? ORDER BY t.name');
$st->execute([$id]);
$postTags = $st->fetchAll(PDO::FETCH_ASSOC);

$hashtags = bg_hashtags_parse((string)($p['hashtags'] ?? ''));
$gallery  = array_values(array_filter(array_map('strval', (array)(json_decode((string)($p['gallery_json'] ?? '[]'), true) ?: []))));

// Shares por canal
$st = $pdo->prepare("SELECT COALESCE(channel,'otros') AS ch, COUNT(*) AS n FROM blog_events WHERE post_id = ? AND type = 'share' GROUP BY channel ORDER BY n DESC");
$st->execute([$id]);
$sharesByChannel = $st->fetchAll(PDO::FETCH_ASSOC);

// Historial
$st = $pdo->prepare('SELECT * FROM blog_post_history WHERE post_id = ? ORDER BY id DESC LIMIT 30');
$st->execute([$id]);
$history = $st->fetchAll(PDO::FETCH_ASSOC);

$directLink = bg_direct_link($blog, (string)$p['slug']);
$fontHead   = $theme['font_head'] === 'inherit' ? 'inherit' : "'" . $theme['font_head'] . "', sans-serif";
$fontBody   = $theme['font_body'] === 'inherit' ? 'inherit' : "'" . $theme['font_body'] . "', sans-serif";

$tabs = [
    ['blog_posts',      'Posts',              'file-text',        false],
    ['blog_taxonomia',  'Categorías y tags',  'tags',              false],
    ['blog_stats',      'Estadísticas',       'bar-chart-3',       false],
];

$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $flashJs = '<script data-fragment-script="blog-post-detail-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode((string)($flash['type'] ?? 'info')) . '}}));</script>';
}

bg_ui_css();
?>
<div id="nxbg-detail-root" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <!-- Migas -->
    <a href="router.php?view=blog_posts&blog_id=<?php echo $blogId; ?>" hx-get="router.php?view=blog_posts&blog_id=<?php echo $blogId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="bg-eyebrow" style="display:inline-flex;align-items:center;gap:5px"><?php echo bg_ico('arrow-left'); ?> Posts de <?php echo s((string)$blog['name']); ?></a>

    <!-- Cabecera -->
    <div class="bg-row-between">
      <div style="min-width:0">
        <h1 class="bg-h1" style="margin-top:2px"><?php echo (string)$p['title'] !== '' ? s((string)$p['title']) : '<span class="bg-faint">(sin título)</span>'; ?></h1>
        <div class="bg-row" style="gap:10px;align-items:center;margin-top:8px">
          <?php echo bg_status_badge((string)$p['status']); ?>
          <?php if ($p['publish_at']): ?><span class="bg-muted" style="font-size:12.5px"><?php echo bg_ico('calendar'); ?> <?php echo s(bg_fmt_date($p['publish_at'])); ?></span><?php endif; ?>
          <span class="bg-faint" style="font-size:12.5px">·</span>
          <span class="bg-muted" style="font-size:12.5px"><?php echo s((string)$blog['name']); ?></span>
        </div>
      </div>
      <div class="bg-row" style="align-items:center;gap:8px">
        <a href="router.php?view=blog_post_form&blog_id=<?php echo $blogId; ?>&id=<?php echo $id; ?>" hx-get="router.php?view=blog_post_form&blog_id=<?php echo $blogId; ?>&id=<?php echo $id; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="bg-btn bg-btn-primary"><?php echo bg_ico('pencil'); ?> Editar</a>
        <div class="bg-dd" id="bg-guide-estado" x-data="{ st:false }" @keydown.escape.window="st=false">
          <?php
          // Botón coloreado según estado: verde publicado / ámbar programado / rojo borrador
          [$stIco, $stCss, $stLbl] = match ((string)$p['status']) {
              'published' => ['toggle-right', 'color:var(--bg-ok);border-color:var(--bg-ok-line);background:var(--bg-ok-soft)', 'Publicado'],
              'scheduled' => ['clock', 'color:var(--bg-warn);border-color:var(--bg-warn-line);background:var(--bg-warn-soft)', 'Programado'],
              default     => ['toggle-left', 'color:var(--bg-danger);border-color:var(--bg-danger-line);background:var(--bg-danger-soft)', 'Borrador'],
          };
          ?>
          <button type="button" class="bg-btn" style="<?php echo $stCss; ?>" @click="st=!st"><?php echo bg_ico($stIco); ?> <?php echo s($stLbl); ?> <?php echo bg_ico('chevron-down'); ?></button>
          <div class="bg-dd-menu" style="min-width:170px" x-show="st" x-cloak @click.outside="st=false" x-transition.opacity.duration.150ms>
            <?php if ($p['status'] !== 'published'): ?>
            <button type="button" class="bg-dd-item" @click="st=false" onclick="bgDetailStatus('published')"><?php echo bg_ico('send'); ?> Publicar ahora</button>
            <?php endif; ?>
            <?php if ($p['status'] !== 'draft'): ?>
            <button type="button" class="bg-dd-item" @click="st=false" onclick="bgDetailStatus('draft')"><?php echo bg_ico('file-edit'); ?> Mover a borrador</button>
            <?php endif; ?>
          </div>
        </div>
        <a href="<?php echo s($directLink); ?>" hx-boost="false" target="_blank" class="bg-btn"><?php echo bg_ico('external-link'); ?> Ver en la web</a>
        <button type="button" onclick="bgCopyLink()" class="bg-btn"><?php echo bg_ico('link'); ?> Copiar enlace</button>
        <button type="button" onclick="bgDetailDelete()" class="bg-btn bg-btn-danger"><?php echo bg_ico('trash-2'); ?> Eliminar</button>
        <?php echo bg_guide_button('post_detail'); ?>
      </div>
    </div>

    <!-- Tabs de navegación del blog -->
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tV, $tLbl, $tIco, $tAct]): $tUrl = 'router.php?view=' . $tV . '&blog_id=' . $blogId; ?>
      <a href="<?php echo s($tUrl); ?>" hx-get="<?php echo s($tUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab<?php echo $tAct ? ' is-active' : ''; ?>"><?php echo bg_ico($tIco); ?> <?php echo s($tLbl); ?></a>
      <?php endforeach; ?>
    </div>

    <div class="bg-row" style="gap:16px;align-items:flex-start;flex-wrap:nowrap">

      <!-- ── Preview con el tema del blog ──────────────────────────────────── -->
      <div class="bg-grow" style="min-width:0;flex:2">
        <div id="bg-guide-preview" class="bg-card" style="overflow:hidden">
          <div class="bg-card-hd bg-row" style="gap:8px;align-items:center;padding:12px 18px">
            <?php echo bg_ico('monitor'); ?>
            <span class="bg-eyebrow">Vista previa · así se verá en la web</span>
          </div>
          <div style="background:<?php echo s($theme['bg']); ?>; color:<?php echo s($theme['text']); ?>; font-family:<?php echo s($fontBody); ?>; padding:28px;">
            <div style="max-width:680px; margin:0 auto;">
              <?php if ($cat && $layout['show_categories_nav']): ?>
              <span style="display:inline-block; padding:3px 12px; border-radius:999px; font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; background:<?php echo s((string)($cat['color'] ?: $theme['primary'])); ?>1a; color:<?php echo s((string)($cat['color'] ?: $theme['primary'])); ?>; margin-bottom:12px;">
                <?php echo s((string)$cat['name']); ?>
              </span>
              <?php endif; ?>
              <?php if (!empty($p['show_title']) && (string)$p['title'] !== ''): ?>
              <h1 style="font-family:<?php echo s($fontHead); ?>; font-size:28px; font-weight:800; line-height:1.25; margin:0 0 10px;"><?php echo s((string)$p['title']); ?></h1>
              <?php endif; ?>
              <p style="font-size:12.5px; color:<?php echo s($theme['muted']); ?>; margin:0 0 18px;">
                <?php if ($layout['show_author'] && $p['author']): ?><?php echo s((string)$p['author']); ?> · <?php endif; ?>
                <?php if ($layout['show_date']): ?><?php echo s(bg_fmt_date($p['publish_at'] ?: $p['created_at'], 'd/m/Y')); ?><?php endif; ?>
              </p>
              <?php if ($p['cover_image']): ?>
              <img src="<?php echo s(bg_image_url((string)$p['cover_image'])); ?>" alt="" style="width:100%; border-radius:<?php echo s($theme['radius']); ?>; margin-bottom:18px; display:block;">
              <?php endif; ?>
              <div class="nxbg-preview-content" style="font-size:15px; line-height:1.7;">
                <?php echo (string)$p['content_html']; ?>
              </div>
              <?php if ($gallery): ?>
              <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:10px; margin-top:20px;">
                <?php foreach ($gallery as $g): ?>
                <img src="<?php echo s(bg_image_url($g)); ?>" alt="" style="width:100%; height:110px; object-fit:cover; border-radius:<?php echo s($theme['radius']); ?>; display:block;">
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
              <?php if ($hashtags && $layout['show_hashtags'] && !empty($p['show_hashtags'])): ?>
              <div style="margin-top:20px; display:flex; flex-wrap:wrap; gap:6px;">
                <?php foreach ($hashtags as $h): ?>
                <span style="font-size:12px; font-weight:700; color:<?php echo s($theme['text']); ?>;"><?php echo s($h); ?></span>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
              <?php if ($layout['show_likes'] || $layout['show_share']): ?>
              <div style="margin-top:22px; padding-top:16px; border-top:1px solid <?php echo s($theme['muted']); ?>33; display:flex; gap:10px; align-items:center;">
                <?php if ($layout['show_likes']): ?>
                <span style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:999px; border:1.5px solid <?php echo s($theme['primary']); ?>44; color:<?php echo s($theme['primary']); ?>; font-size:13px; font-weight:600;">♥ <?php echo (int)$p['likes_count']; ?></span>
                <?php endif; ?>
                <?php if ($layout['show_share']): ?>
                <span style="font-size:12px; color:<?php echo s($theme['muted']); ?>;">Compartir: <?php echo s(implode(' · ', array_map('ucfirst', (array)$layout['share_channels']))); ?></span>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Columna lateral: stats, tags, historial ───────────────────────── -->
      <div class="bg-stack" style="flex:1;min-width:280px;max-width:360px">

        <!-- Estadísticas -->
        <div id="bg-guide-stats-post" class="bg-card bg-card-pad">
          <h2 class="bg-h3" style="display:flex;align-items:center;gap:8px;margin-bottom:14px"><?php echo bg_ico('bar-chart-3'); ?> Estadísticas del post</h2>
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:14px">
            <div style="background:var(--bg-danger-soft);border:1px solid var(--bg-danger-line);border-radius:var(--bg-r-sm);padding:10px;text-align:center">
              <p style="font-size:20px;font-weight:800;color:var(--bg-danger)"><?php echo (int)$p['likes_count']; ?></p>
              <p style="font-size:10px;font-weight:600;color:var(--bg-danger)">Likes</p>
            </div>
            <div style="background:var(--bg-accent-soft);border:1px solid var(--bg-accent-line);border-radius:var(--bg-r-sm);padding:10px;text-align:center">
              <p style="font-size:20px;font-weight:800;color:var(--bg-accent-ink)"><?php echo (int)$p['views_count']; ?></p>
              <p style="font-size:10px;font-weight:600;color:var(--bg-accent-ink)">Vistas</p>
            </div>
            <div style="background:var(--bg-ok-soft);border:1px solid var(--bg-ok-line);border-radius:var(--bg-r-sm);padding:10px;text-align:center">
              <p style="font-size:20px;font-weight:800;color:var(--bg-ok)"><?php echo (int)$p['shares_count']; ?></p>
              <p style="font-size:10px;font-weight:600;color:var(--bg-ok)">Shares</p>
            </div>
          </div>
          <?php if ($sharesByChannel): ?>
          <label class="bg-label">Compartido por canal</label>
          <div class="bg-stack" style="gap:5px">
            <?php foreach ($sharesByChannel as $sc): ?>
            <div class="bg-row-between" style="align-items:center;gap:8px">
              <span class="bg-muted" style="font-size:12px;text-transform:capitalize"><?php echo s((string)$sc['ch']); ?></span>
              <span class="bg-cell-title" style="font-size:12px"><?php echo (int)$sc['n']; ?></span>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <a href="router.php?view=blog_stats&blog_id=<?php echo $blogId; ?>" hx-get="router.php?view=blog_stats&blog_id=<?php echo $blogId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             style="margin-top:14px;display:inline-flex;align-items:center;gap:4px;font-size:12px;font-weight:600;color:var(--bg-accent-ink)">
            Ver estadísticas del blog <?php echo bg_ico('arrow-right'); ?>
          </a>
        </div>

        <!-- Hashtags y tags -->
        <div id="bg-guide-hashtags" class="bg-card bg-card-pad">
          <h2 class="bg-h3" style="display:flex;align-items:center;gap:8px;margin-bottom:14px"><?php echo bg_ico('tags'); ?> Hashtags y tags</h2>
          <?php if ($hashtags): ?>
          <div class="bg-row" style="gap:6px;margin-bottom:8px">
            <?php foreach ($hashtags as $h): ?>
            <span class="bg-badge bg-badge-accent"><?php echo s($h); ?></span>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if ($postTags): ?>
          <div class="bg-row" style="gap:6px">
            <?php foreach ($postTags as $t): ?>
            <span class="bg-badge bg-badge-mute"><?php echo s((string)$t['name']); ?></span>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if (!$hashtags && !$postTags): ?>
          <p class="bg-faint" style="font-size:12.5px">Sin hashtags ni tags.</p>
          <?php endif; ?>
          <?php if ($cat): ?>
          <label class="bg-label" style="margin-top:14px">Categoría</label>
          <span class="bg-badge bg-badge-mute">
            <span class="bg-swatch" style="width:9px;height:9px;border-radius:999px;background:<?php echo s((string)($cat['color'] ?: '#94a3b8')); ?>"></span>
            <?php echo s((string)$cat['name']); ?>
          </span>
          <?php endif; ?>
        </div>

        <!-- Historial de cambios -->
        <div id="bg-guide-historial" class="bg-card bg-card-pad">
          <h2 class="bg-h3" style="display:flex;align-items:center;gap:8px;margin-bottom:14px"><?php echo bg_ico('history'); ?> Historial de cambios</h2>
          <?php if (!$history): ?>
          <p class="bg-faint" style="font-size:12.5px">Sin cambios registrados.</p>
          <?php else: ?>
          <div class="bg-stack" style="gap:10px;max-height:288px;overflow-y:auto;padding-right:4px">
            <?php foreach ($history as $h): ?>
            <div class="bg-row" style="gap:8px;align-items:flex-start;flex-wrap:nowrap">
              <span style="width:6px;height:6px;border-radius:999px;background:var(--bg-accent);margin-top:6px;flex:none"></span>
              <div style="min-width:0">
                <p style="font-size:12px;line-height:1.4;color:var(--bg-ink)"><?php echo s((string)$h['summary']); ?></p>
                <p class="bg-faint" style="font-size:10.5px"><?php echo s((string)($h['user_name'] ?: '—')); ?> · <?php echo s(bg_fmt_date($h['created_at'])); ?></p>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div></div>
</div>

<?php echo $flashJs; ?>
<?php require __DIR__ . '/_confirm.php'; ?>

<script data-fragment-script="blog-post-detail">
(function () {
  if (window.__bgDetailInit) return;
  window.__bgDetailInit = true;

  function root() { return document.getElementById('nxbg-detail-root'); }
  function toast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }
  var NXBG_API = <?php echo json_encode(bg_public_url('blog/api') . '&op=staff_action&ajax=1', JSON_UNESCAPED_SLASHES); ?>;
  window.nxbgApiDetail = function (doName) {
    var u = NXBG_API + '&do=' + doName;
    return (location.protocol === 'https:' && u.indexOf('http://') === 0) ? 'https://' + u.slice(7) : u;
  };
  function params() {
    var u = new URLSearchParams(location.search);
    // fallback: leer del hx-push-url actual si no está en location
    return { blog: u.get('blog_id'), id: u.get('id') };
  }

  window.bgCopyLink = function () {
    var link = <?php echo json_encode($directLink); ?>;
    (navigator.clipboard ? navigator.clipboard.writeText(link) : Promise.reject()).then(function () {
      toast('Enlace copiado al portapapeles.', 'success');
    }).catch(function () {
      var ta = document.createElement('textarea'); ta.value = link; document.body.appendChild(ta);
      ta.select(); document.execCommand('copy'); ta.remove();
      toast('Enlace copiado al portapapeles.', 'success');
    });
  };

  window.bgDetailStatus = async function (status) {
    if (!root()) return;
    var fd = new FormData();
    fd.append('id', <?php echo $id; ?>);
    fd.append('status', status);
    var r = await fetch(nxbgApiDetail('blog_post_status'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Estado actualizado.' : 'Error al cambiar estado'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) htmx.ajax('GET', 'router.php?view=blog_post_detail&blog_id=<?php echo $blogId; ?>&id=<?php echo $id; ?>', { target: '#main-content', swap: 'innerHTML' });
  };

  window.bgDetailDelete = async function () {
    if (!root()) return;
    if (!(await bgConfirm('¿Eliminar este post? Esta acción no se puede deshacer.', { tone: 'danger' }))) return;
    var fd = new FormData();
    fd.append('id', <?php echo $id; ?>);
    var r = await fetch(nxbgApiDetail('blog_post_delete'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Post eliminado.' : 'Error al eliminar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) htmx.ajax('GET', 'router.php?view=blog_posts&blog_id=<?php echo $blogId; ?>', { target: '#main-content', swap: 'innerHTML' });
  };
})();
</script>

<script data-fragment-script="bg-guide-steps-post-detail">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.post_detail = [
  { sel: null, title: 'Detalle del post', text: 'Vista de solo lectura con la previsualización, las estadísticas y el historial de cambios del post.' },
  { sel: '#bg-guide-estado', title: 'Estado del post', text: 'Botón coloreado según el estado (verde publicado, ámbar programado, rojo borrador): clic para publicarlo ahora o moverlo a borrador.' },
  { sel: '#bg-guide-tabs', title: 'Secciones del blog', text: 'Posts, Categorías y tags y Estadísticas comparten este mismo blog.' },
  { sel: '#bg-guide-preview', title: 'Vista previa', text: 'Así se ve exactamente el post en la web, con el tema (colores y tipografías) del blog aplicado.' },
  { sel: '#bg-guide-stats-post', title: 'Estadísticas del post', text: 'Likes, vistas y shares de este post en concreto, con el desglose de por qué canal se ha compartido.' },
  { sel: '#bg-guide-hashtags', title: 'Hashtags y tags', text: 'Los hashtags se muestran en la portada; la categoría y los tags son los que organizan el post en Categorías y tags.' },
  { sel: '#bg-guide-historial', title: 'Historial de cambios', text: 'Registro de quién y cuándo modificó el post (creación, ediciones, cambios de estado…).' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
