<?php
/**
 * BLOG · Vista blog_plantillas: galería de plantillas de diseño predefinidas
 * (blog/includes/templates.php). Cada tarjeta muestra una vista previa real
 * (iframe srcdoc, blog-independiente) y un botón para aplicarla al blog; tras
 * aplicarla el usuario cae en Diseño para seguir afinándola a mano.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/templates.php';

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash  = $module_action_result ?? null;
$blogId = (int)($_GET['blog_id'] ?? 0);
$blog   = $blogId > 0 ? bg_blog($blogId) : null;

if (!$blog):
  bg_ui_css(); ?>
<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell">
  <div class="bg-card bg-card-pad" style="max-width:520px">
    <p class="bg-h2" style="display:flex;align-items:center;gap:8px;color:var(--bg-warn)"><?php echo bg_ico('alert-triangle'); ?> Falta el blog</p>
    <p class="bg-sub">Esta vista necesita un blog (<code>&blog_id=N</code>).</p>
    <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="bg-btn bg-btn-primary" style="margin-top:16px"><?php echo bg_ico('arrow-left'); ?> Volver a Blogs</a>
  </div>
</div></div></div>
<?php return; endif;

$currentTheme = bg_theme($blog);

$tabs = [
    ['blog_posts',      'Posts',              'file-text',        false],
    ['blog_taxonomia',  'Categorías y tags',  'tags',              false],
    ['blog_stats',      'Estadísticas',       'bar-chart-3',       false],
];

bg_ui_css();
?>
<div id="nxbg-plantillas" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <!-- Migas + cabecera -->
    <div>
      <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-muted" style="display:inline-flex;align-items:center;gap:5px;font-size:12px">
        <?php echo bg_ico('arrow-left'); ?> Mis blogs
      </a>
      <?php echo bg_page_head(s((string)$blog['name']), 'Plantillas de diseño', 'Elige un formato ya hecho y luego termina de ajustarlo en Diseño.', bg_guide_button('plantillas')); ?>
    </div>

    <!-- Tabs -->
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tv, $tl, $ti, $act]): ?>
      <a href="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>"
         hx-get="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab <?php echo $act ? 'is-active' : ''; ?>"><?php echo bg_ico($ti); ?> <?php echo s($tl); ?></a>
      <?php endforeach; ?>
    </div>

    <div class="bg-note" style="align-items:center">
      <?php echo bg_ico('info'); ?>
      <span style="flex:1">Aplicar una plantilla cambia colores, tipografías, fondo y estilo de tarjeta. Tus textos, posts y elementos visibles (autor, fecha, likes…) no se tocan.</span>
    </div>

    <div id="bg-guide-galeria" class="nxbg-tpl-grid" data-api-apply="<?php echo s(bg_api_action_url('blog_apply_template')); ?>" data-blog-id="<?php echo $blogId; ?>">
      <?php foreach (bg_templates() as $key => $tpl):
          $theme  = array_merge(bg_theme_defaults(), (array)$tpl['theme']);
          $layout = array_merge(bg_layout_defaults(), (array)$tpl['layout']);
          $isCurrent = (string)($currentTheme['primary'] ?? '') === (string)$theme['primary']
                    && (string)($currentTheme['bg'] ?? '') === (string)$theme['bg']
                    && (string)($currentTheme['mode'] ?? '') === 'manual';
      ?>
      <div class="bg-card nxbg-tpl-card">
        <div class="nxbg-tpl-preview">
          <iframe srcdoc="<?php echo s(bg_template_srcdoc($theme, $layout, $tpl['name'])); ?>"
                  title="<?php echo s($tpl['name']); ?>" loading="lazy" style="width:100%;height:170px;border:0;display:block;background:<?php echo s($theme['bg']); ?>"></iframe>
        </div>
        <div class="bg-card-bd" style="padding:14px 16px">
          <p class="bg-h2" style="font-size:14px;display:flex;align-items:center;gap:6px">
            <?php echo s($tpl['name']); ?>
            <?php if ($isCurrent): ?><span class="bg-badge" style="background:var(--bg-ok-soft);color:var(--bg-ok);border-color:var(--bg-ok-line)">En uso</span><?php endif; ?>
          </p>
          <p class="bg-sub" style="margin-top:2px"><?php echo s((string)$tpl['desc']); ?></p>
          <button type="button" class="bg-btn bg-btn-primary bg-btn-sm nxbg-tpl-apply" style="margin-top:10px;width:100%;justify-content:center"
                  data-key="<?php echo s($key); ?>" data-name="<?php echo s($tpl['name']); ?>">
            <?php echo bg_ico('sparkles'); ?> Usar esta plantilla
          </button>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div></div>
</div>

<style>
.nxbg-tpl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin-top:16px;}
.nxbg-tpl-card{padding:0;overflow:hidden;}
.nxbg-tpl-preview{border-bottom:1px solid var(--bg-line-soft);}
</style>

<?php
if (is_array($flash) && (!empty($flash['msg']) || !empty($flash['error']))) {
    $msg  = (string)($flash['msg'] ?? $flash['error']);
    $type = (string)($flash['type'] ?? (!empty($flash['ok']) ? 'success' : 'error'));
    echo '<script data-fragment-script="blog-plantillas-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}
?>

<script data-fragment-script="blog-plantillas">
(function () {
  if (window.__bgPlantillasInit) return;
  window.__bgPlantillasInit = true;

  function nxbgApiUrl(u) {
    return (location.protocol === 'https:' && u && u.indexOf('http://') === 0) ? 'https://' + u.slice(7) : u;
  }
  function nxbgToast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.nxbg-tpl-apply') : null;
    if (!btn) return;
    var grid = document.querySelector('.nxbg-tpl-grid');
    if (!grid) return;
    btn.disabled = true;
    var prevHtml = btn.innerHTML;
    btn.textContent = 'Aplicando…';

    var fd = new FormData();
    fd.append('blog_id', grid.dataset.blogId);
    fd.append('template', btn.dataset.key);

    fetch(nxbgApiUrl(grid.dataset.apiApply), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (x) { return x.text(); })
      .then(function (t) {
        var r = null;
        try { r = JSON.parse(t); } catch (err) { var m = t.match(/\{"ok".*\}/); if (m) { try { r = JSON.parse(m[0]); } catch (e2) {} } }
        if (r && r.ok) {
          nxbgToast(r.msg || ('Plantilla «' + btn.dataset.name + '» aplicada.'), 'success');
          var dest = 'router.php?view=blog_design&blog_id=' + grid.dataset.blogId + '&saved=1&template=1';
          if (window.htmx && document.getElementById('main-content')) htmx.ajax('GET', dest, { target: '#main-content', swap: 'innerHTML' });
          else location.href = dest;
        } else {
          console.error('[blog] apply_template respuesta ilegible:', (t || '').slice(0, 600));
          nxbgToast((r && (r.msg || r.error)) || 'No se pudo aplicar la plantilla. Mira la consola (F12).', 'error');
          btn.disabled = false; btn.innerHTML = prevHtml;
        }
      })
      .catch(function (err) {
        console.error('[blog] apply_template fallo de red:', err);
        nxbgToast('Error de red al aplicar la plantilla: ' + err.message, 'error');
        btn.disabled = false; btn.innerHTML = prevHtml;
      });
  });
})();
</script>

<script data-fragment-script="bg-guide-steps-plantillas">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.plantillas = [
  { sel: null, title: 'Plantillas de diseño', text: 'Galería de formatos predefinidos: cada tarjeta muestra una vista previa real con esos colores y tipografías aplicados.' },
  { sel: '#bg-guide-tabs', title: 'Secciones del blog', text: 'Posts, Categorías y tags, Plantillas, Diseño y Estadísticas comparten este mismo blog.' },
  { sel: '#bg-guide-galeria', title: 'Elegir plantilla', text: 'Al pulsar «Usar esta plantilla» se aplican colores, tipografía, fondo y estilo de tarjeta al instante; tus textos, posts y elementos visibles (autor, fecha, likes…) no se tocan. Tras aplicarla caes en Diseño para seguir ajustándola a mano.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
