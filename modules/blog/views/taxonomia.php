<?php
/**
 * BLOG · Vista blog_taxonomia: categorías y tags de un blog.
 * Dos columnas con creación/edición inline, contador de posts asociados
 * y búsqueda en tiempo real client-side (Alpine).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_action.php';
    return (string) ob_get_clean();
};
$groupId = (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0);
$canSaveTaxonomy = isset($gestor_modulos) && (
    $gestor_modulos->tienePermiso('blog', 'blog_taxonomia.crear', $groupId)
    || $gestor_modulos->tienePermiso('blog', 'blog_taxonomia.editar', $groupId)
);
$canDeleteTaxonomy = isset($gestor_modulos) && $gestor_modulos->tienePermiso('blog', 'blog_taxonomia.eliminar', $groupId);

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash  = $module_action_result ?? null;
$blogId = (int)($_GET['blog_id'] ?? 0);
$blog   = $blogId ? bg_blog($blogId) : null;

if (!$blog) {
    bg_ui_css();
    echo '<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell"><div class="bg-card bg-card-pad bg-empty">'
       . bg_ico('newspaper') . '<p>Blog no encontrado. ' . $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Mis blogs', 'icon' => 'arrow-left', 'variant' => 'ghost', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]) . '</p></div></div></div></div>';
    return;
}

$st = $pdo->prepare('SELECT c.*, (SELECT COUNT(*) FROM blog_posts p WHERE p.category_id = c.id) AS n_posts
                     FROM blog_categories c WHERE c.blog_id = ? ORDER BY c.name');
$st->execute([$blogId]);
$cats = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare('SELECT t.*, (SELECT COUNT(*) FROM blog_post_tags pt WHERE pt.tag_id = t.id) AS n_posts
                     FROM blog_tags t WHERE t.blog_id = ? ORDER BY t.name');
$st->execute([$blogId]);
$tags = $st->fetchAll(PDO::FETCH_ASSOC);

$tabs = [
    ['blog_posts',      'Posts',              'file-text',        false],
    ['blog_taxonomia',  'Categorías y tags',  'tags',              true],
    ['blog_stats',      'Estadísticas',       'bar-chart-3',       false],
];

$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $flashJs = '<script data-fragment-script="blog-taxonomia-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode((string)($flash['type'] ?? 'info')) . '}}));</script>';
}

bg_ui_css();
?>
<div id="nxbg-tax-root" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <!-- Cabecera + migas -->
    <div>
      <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-eyebrow" style="display:inline-flex;align-items:center;gap:5px;margin-bottom:6px"><?php echo bg_ico('arrow-left'); ?> Mis blogs</a>
      <?php echo bg_page_head('Blog · Taxonomía', (string)$blog['name'], 'Organiza los posts en categorías y tags.', bg_guide_button('taxonomia')); ?>
    </div>

    <!-- Tabs -->
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tV, $tLbl, $tIco, $tAct]): $tUrl = 'router.php?view=' . $tV . '&blog_id=' . $blogId; ?>
      <a href="<?php echo s($tUrl); ?>" hx-get="<?php echo s($tUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab <?php echo s(ui_selectable_classes('tab')); ?>" <?php echo ui_selected_attribute($tAct, 'current', 'page'); ?>><?php echo bg_ico($tIco); ?> <?php echo s($tLbl); ?></a>
      <?php endforeach; ?>
    </div>

    <div class="bg-grid-2">

      <!-- ── Categorías ───────────────────────────────────────────────────── -->
      <div id="bg-guide-categorias" class="bg-card" x-data="{ q:'' }">
        <div class="bg-card-hd bg-row-between" style="align-items:center">
          <h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('folder'); ?> Categorías</h2>
          <div class="bg-search" style="width:180px">
            <?php echo bg_ico('search'); ?>
            <label class="sr-only" for="nxbg-tax-category-search">Buscar categorías</label>
            <input id="nxbg-tax-category-search" type="search" x-model="q" placeholder="Buscar…" class="<?php echo s(ui_field_classes('text', 'sm')); ?>" aria-label="Buscar categorías">
          </div>
        </div>

        <!-- Crear categoría -->
        <?php if ($canSaveTaxonomy): ?>
        <form class="bg-card-bd" style="background:#fafbfc;border-bottom:1px solid var(--bg-line-soft);padding-top:14px;padding-bottom:14px"
              onsubmit="bgCatSave(this); return false;">
          <div class="bg-row" style="gap:8px;align-items:center">
            <label class="sr-only" for="nxbg-tax-category-color-new">Color de categoría</label>
            <input id="nxbg-tax-category-color-new" type="color" name="color" value="#6366f1" class="<?php echo s(ui_field_classes('color', 'sm', 'auto')); ?>" style="width:38px;height:38px;border-radius:var(--bg-r-sm);flex:none" title="Color">
            <label class="sr-only" for="nxbg-tax-category-name-new">Nombre de categoría</label>
            <input id="nxbg-tax-category-name-new" type="text" name="name" required placeholder="Nueva categoría…" class="<?php echo s(ui_field_classes('text', 'sm')); ?> bg-grow" style="min-width:120px">
            <label class="sr-only" for="nxbg-tax-category-description-new">Descripción de categoría</label>
            <input id="nxbg-tax-category-description-new" type="text" name="description" placeholder="Descripción (opcional)" class="<?php echo s(ui_field_classes('text', 'sm')); ?> bg-grow" style="min-width:120px">
            <?php echo $renderCoreAction(['label' => 'Crear categoría', 'icon' => 'plus', 'variant' => 'primary', 'size' => 'compact', 'type' => 'submit']); ?>
          </div>
        </form>
        <?php endif; ?>

        <div>
          <?php if (!$cats): ?>
          <div class="bg-empty"><?php echo bg_ico('folder'); ?><p>Aún no hay categorías.</p></div>
          <?php endif; ?>
          <?php foreach ($cats as $c): ?>
          <div style="padding:12px 22px;border-bottom:1px solid var(--bg-line-soft)" x-data="{ edit:false }"
               x-show="q==='' || <?php echo s(json_encode(mb_strtolower((string)$c['name']))); ?>.includes(q.toLowerCase())">
            <div class="bg-row" style="gap:12px;align-items:center;flex-wrap:nowrap" x-show="!edit">
              <span class="bg-swatch" style="width:14px;height:14px;border-radius:999px;background:<?php echo s((string)($c['color'] ?: '#94a3b8')); ?>"></span>
              <div class="bg-grow">
                <p class="bg-cell-title"><?php echo s((string)$c['name']); ?></p>
                <?php if ($c['description']): ?><p class="bg-cell-sub" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo s((string)$c['description']); ?></p><?php endif; ?>
              </div>
              <span class="bg-badge bg-badge-mute" style="flex:none"><?php echo (int)$c['n_posts']; ?> posts</span>
              <?php if ($canSaveTaxonomy): ?><?php echo $renderCoreAction(['label' => 'Editar categoría', 'icon' => 'pencil', 'size' => 'icon', 'attributes' => ['@click' => 'edit=true', 'title' => 'Editar categoría']]); ?><?php endif; ?>
              <?php if ($canDeleteTaxonomy): ?><?php echo $renderCoreAction(['label' => 'Eliminar categoría', 'icon' => 'trash-2', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['onclick' => 'bgCatDelete(' . (int) $c['id'] . ', ' . json_encode((string) $c['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', ' . (int) $c['n_posts'] . ')', 'title' => 'Eliminar categoría']]); ?><?php endif; ?>
            </div>
            <!-- Edición inline -->
            <?php if ($canSaveTaxonomy): ?>
            <form x-show="edit" x-cloak class="bg-row" style="gap:8px;align-items:center;flex-wrap:nowrap" onsubmit="bgCatSave(this); return false;">
              <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
              <label class="sr-only" for="nxbg-tax-category-color-<?php echo (int) $c['id']; ?>">Color de categoría</label>
              <input id="nxbg-tax-category-color-<?php echo (int) $c['id']; ?>" type="color" name="color" value="<?php echo s((string)($c['color'] ?: '#6366f1')); ?>" class="<?php echo s(ui_field_classes('color', 'sm', 'auto')); ?>" style="width:38px;height:38px;border-radius:var(--bg-r-sm);flex:none">
              <label class="sr-only" for="nxbg-tax-category-name-<?php echo (int) $c['id']; ?>">Nombre de categoría</label>
              <input id="nxbg-tax-category-name-<?php echo (int) $c['id']; ?>" type="text" name="name" required value="<?php echo s((string)$c['name']); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?> bg-grow" style="min-width:100px">
              <label class="sr-only" for="nxbg-tax-category-description-<?php echo (int) $c['id']; ?>">Descripción de categoría</label>
              <input id="nxbg-tax-category-description-<?php echo (int) $c['id']; ?>" type="text" name="description" value="<?php echo s((string)($c['description'] ?? '')); ?>" placeholder="Descripción" class="<?php echo s(ui_field_classes('text', 'sm')); ?> bg-grow" style="min-width:100px">
              <?php echo $renderCoreAction(['label' => 'Guardar categoría', 'icon' => 'save', 'variant' => 'primary', 'size' => 'compact', 'type' => 'submit']); ?>
              <?php echo $renderCoreAction(['label' => 'Cancelar edición', 'icon' => 'x', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['@click' => 'edit=false', 'title' => 'Cancelar edición']]); ?>
            </form>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- ── Tags ─────────────────────────────────────────────────────────── -->
      <div id="bg-guide-tags" class="bg-card" x-data="{ q:'' }">
        <div class="bg-card-hd bg-row-between" style="align-items:center">
          <h2 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('tag'); ?> Tags</h2>
          <div class="bg-search" style="width:180px">
            <?php echo bg_ico('search'); ?>
            <label class="sr-only" for="nxbg-tax-tag-search">Buscar tags</label>
            <input id="nxbg-tax-tag-search" type="search" x-model="q" placeholder="Buscar…" class="<?php echo s(ui_field_classes('text', 'sm')); ?>" aria-label="Buscar tags">
          </div>
        </div>

        <!-- Crear tag -->
        <?php if ($canSaveTaxonomy): ?>
        <form class="bg-card-bd" style="background:#fafbfc;border-bottom:1px solid var(--bg-line-soft);padding-top:14px;padding-bottom:14px"
              onsubmit="bgTagSave(this); return false;">
          <div class="bg-row" style="gap:8px;align-items:center">
            <label class="sr-only" for="nxbg-tax-tag-name-new">Nombre del tag</label>
            <input id="nxbg-tax-tag-name-new" type="text" name="name" required placeholder="Nuevo tag…" class="<?php echo s(ui_field_classes('text')); ?> bg-grow">
            <?php echo $renderCoreAction(['label' => 'Crear tag', 'icon' => 'plus', 'variant' => 'primary', 'size' => 'compact', 'type' => 'submit']); ?>
          </div>
        </form>
        <?php endif; ?>

        <div>
          <?php if (!$tags): ?>
          <div class="bg-empty"><?php echo bg_ico('tag'); ?><p>Aún no hay tags.</p></div>
          <?php endif; ?>
          <?php foreach ($tags as $t): ?>
          <div class="bg-row" style="gap:12px;align-items:center;flex-wrap:nowrap;padding:12px 22px;border-bottom:1px solid var(--bg-line-soft)"
               x-show="q==='' || <?php echo s(json_encode(mb_strtolower((string)$t['name']))); ?>.includes(q.toLowerCase())">
            <span class="bg-faint" style="flex:none;display:inline-flex"><?php echo bg_ico('tag'); ?></span>
            <p class="bg-grow bg-cell-title"><?php echo s((string)$t['name']); ?></p>
            <span class="bg-badge bg-badge-mute" style="flex:none"><?php echo (int)$t['n_posts']; ?> posts</span>
            <?php if ($canDeleteTaxonomy): ?><?php echo $renderCoreAction(['label' => 'Eliminar tag', 'icon' => 'trash-2', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['onclick' => 'bgTagDelete(' . (int) $t['id'] . ', ' . json_encode((string) $t['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', ' . (int) $t['n_posts'] . ')', 'title' => 'Eliminar tag']]); ?><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

  </div></div>
</div>

<?php echo $flashJs; ?>
<?php require __DIR__ . '/_confirm.php'; ?>

<script data-fragment-script="blog-taxonomia">
(function () {
  if (window.__bgTaxInit) return;
  window.__bgTaxInit = true;

  var BASE = 'router.php?view=blog_taxonomia&blog_id=<?php echo $blogId; ?>';

  function toast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }
  function reload() {
    htmx.ajax('GET', BASE, { target: '#main-content', swap: 'innerHTML' });
  }
  var API = <?php echo json_encode(bg_public_url('blog/api') . '&op=staff_action&ajax=1', JSON_UNESCAPED_SLASHES); ?>;
  async function post(action, fd) {
    var u = API + '&do=' + action;
    if (location.protocol === 'https:' && u.indexOf('http://') === 0) u = 'https://' + u.slice(7);
    return fetch(u, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (x) { return x.json(); }).catch(function () { return null; });
  }

  window.bgCatSave = async function (form) {
    if (!document.getElementById('nxbg-tax-root')) return;
    var r = await post('blog_category_save', new FormData(form));
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Categoría guardada.' : 'Error al guardar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) reload();
  };

  window.bgCatDelete = async function (id, name, nPosts) {
    var msg = '¿Eliminar la categoría «' + name + '»?';
    if (nPosts > 0) msg += ' Los ' + nPosts + ' posts asociados quedarán sin categoría.';
    if (!(await bgConfirm(msg, { tone: 'danger' }))) return;
    var fd = new FormData(); fd.append('id', id);
    var r = await post('blog_category_delete', fd);
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Categoría eliminada.' : 'Error al eliminar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) reload();
  };

  window.bgTagSave = async function (form) {
    if (!document.getElementById('nxbg-tax-root')) return;
    var r = await post('blog_tag_save', new FormData(form));
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Tag creado.' : 'Error al guardar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) reload();
  };

  window.bgTagDelete = async function (id, name, nPosts) {
    var msg = '¿Eliminar el tag «' + name + '»?';
    if (nPosts > 0) msg += ' Se quitará de ' + nPosts + ' posts.';
    if (!(await bgConfirm(msg, { tone: 'danger' }))) return;
    var fd = new FormData(); fd.append('id', id);
    var r = await post('blog_tag_delete', fd);
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Tag eliminado.' : 'Error al eliminar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) reload();
  };
})();
</script>

<script data-fragment-script="bg-guide-steps-taxonomia">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.taxonomia = [
  { sel: null, title: 'Categorías y tags', text: 'Organiza los posts de este blog: las categorías son exclusivas (un post tiene como mucho una) y los tags son etiquetas libres (un post puede llevar varios).' },
  { sel: '#bg-guide-tabs', title: 'Secciones del blog', text: 'Posts, Categorías y tags y Estadísticas comparten este mismo blog.' },
  { sel: '#bg-guide-categorias', title: 'Categorías', text: 'Crea una categoría con su color y descripción. El contador muestra cuántos posts la usan; si la eliminas, esos posts quedan sin categoría (no se borran).' },
  { sel: '#bg-guide-tags', title: 'Tags', text: 'Crea tags sueltos para etiquetar posts. Si eliminas un tag, simplemente se quita de los posts que lo llevaban.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
