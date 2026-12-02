<?php
/**
 * BLOG · Vista blog_posts: listado de posts de un blog.
 * Búsqueda en tiempo real (patrón polizas: form fuera de la región,
 * ?partial=table re-renderiza solo #nxbg-region) · filtros por estado,
 * categoría, tag y rango de fechas · orden por columna · paginación 20/pág.
 * Look: design system propio (includes/ui.php).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_action.php';
    return (string) ob_get_clean();
};
$renderCoreChoice = static function (array $definition): string {
    $coreFormChoice = $definition;
    ob_start();
    include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
    return (string) ob_get_clean();
};

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$blogId = (int)($_GET['blog_id'] ?? 0);
if ($blogId) bg_promote_due_scheduled($blogId);
$blog   = $blogId ? bg_blog($blogId) : null;

if (!$blog) {
    bg_ui_css();
    echo '<div data-module-root="blog"><div class="bg-wrap"><div class="bg-shell">'
       . '<div class="bg-card bg-card-pad"><div class="bg-empty">' . bg_ico('alert-triangle')
       . '<p>No se ha indicado un blog válido.</p>'
       . '<div style="margin-top:12px">' . $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_panel', 'label' => 'Volver a Mis blogs', 'icon' => 'arrow-left', 'size' => 'compact', 'attributes' => ['hx-get' => 'router.php?view=blog_panel', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]) . '</div>'
       . '</div></div></div></div></div>';
    return;
}

// ── Filtros ──────────────────────────────────────────────────────────────────
$q   = trim((string)($_GET['q'] ?? ''));
$fSt = trim((string)($_GET['st'] ?? ''));
$fCat= (int)($_GET['cat'] ?? 0);
$fTag= (int)($_GET['tag'] ?? 0);
$fFd = trim((string)($_GET['fd'] ?? ''));
$fFh = trim((string)($_GET['fh'] ?? ''));

$where  = 'p.blog_id = ?';
$params = [$blogId];
if ($q !== '')  { $where .= ' AND (p.title LIKE ? OR p.excerpt LIKE ? OR p.hashtags LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (in_array($fSt, ['draft', 'scheduled', 'published'], true)) { $where .= ' AND p.status = ?'; $params[] = $fSt; }
if ($fCat > 0)  { $where .= ' AND p.category_id = ?'; $params[] = $fCat; }
if ($fTag > 0)  { $where .= ' AND EXISTS (SELECT 1 FROM blog_post_tags pt WHERE pt.post_id = p.id AND pt.tag_id = ?)'; $params[] = $fTag; }
if ($fFd !== ''){ $where .= " AND date(COALESCE(p.publish_at, p.created_at)) >= ?"; $params[] = $fFd; }
if ($fFh !== ''){ $where .= " AND date(COALESCE(p.publish_at, p.created_at)) <= ?"; $params[] = $fFh; }

[$sortCol, $sortDir] = bg_sort(['publish_at', 'title', 'likes_count', 'views_count', 'created_at'], 'created_at');

$stC = $pdo->prepare("SELECT COUNT(*) FROM blog_posts p WHERE {$where}");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
[$page, $lastPage, $offset] = bg_paginate($total, 20);

$st = $pdo->prepare("SELECT p.*, c.name AS cat_name, c.color AS cat_color
                     FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id
                     WHERE {$where} ORDER BY p.{$sortCol} {$sortDir}, p.id DESC LIMIT 20 OFFSET {$offset}");
$st->execute($params);
$posts = $st->fetchAll(PDO::FETCH_ASSOC);

$cats = $pdo->prepare('SELECT * FROM blog_categories WHERE blog_id = ? ORDER BY name');
$cats->execute([$blogId]);
$cats = $cats->fetchAll(PDO::FETCH_ASSOC);
$tags = $pdo->prepare('SELECT * FROM blog_tags WHERE blog_id = ? ORDER BY name');
$tags->execute([$blogId]);
$tags = $tags->fetchAll(PDO::FETCH_ASSOC);

$statusBadge = function (array $p): string {
    [$label, $tone] = match ((string) $p['status']) {
        'published' => ['Publicado', 'success'],
        'scheduled' => ['Programado', 'warning'],
        default => ['Borrador', 'slate'],
    };
    $out = ui_render_badge($label, $tone, 'soft', 'sm', false);
    if ($p['status'] !== 'draft' && $p['publish_at']) {
        $out .= '<span style="display:block;margin-top:4px;font-size:11.5px;font-weight:600;color:var(--bg-ink-soft)">' . s(bg_fmt_date($p['publish_at'], 'd/m/Y H:i')) . '</span>';
    }
    return $out;
};

$th = function (string $key, string $label) use ($sortCol, $sortDir): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = bg_qs(['s' => $key, 'd' => $next, 'p' => 1, 'partial' => 'table']);
    return '<th><a href="#" hx-get="' . s($url) . '" hx-target="#nxbg-region" hx-swap="outerHTML">'
         . s($label) . ' <span style="color:var(--bg-accent)">' . $arrow . '</span></a></th>';
};

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="nxbg-region" data-url="<?php echo s(bg_qs(['partial' => 'table'])); ?>">
  <div id="bg-guide-tabla" class="bg-card" style="overflow:hidden">
    <div class="bg-table-wrap">
      <table class="bg-table">
        <thead>
          <tr>
            <th style="width:64px">Foto</th>
            <?php echo $th('title', 'Título'); ?>
            <th>Categoría</th>
            <th>Estado</th>
            <?php
            echo $th('publish_at', 'Publicación');
            echo $th('likes_count', 'Likes');
            echo $th('views_count', 'Vistas');
            ?>
            <th style="text-align:right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$posts): ?>
          <tr><td colspan="8">
            <div class="bg-empty"><?php echo bg_ico('file-text'); ?>
              <p>No hay posts que coincidan con los filtros.</p></div>
          </td></tr>
          <?php endif; ?>
          <?php foreach ($posts as $p): $dUrl = 'router.php?view=blog_post_detail&blog_id=' . $blogId . '&id=' . (int)$p['id']; ?>
          <tr class="nxbg-row" style="cursor:pointer" data-id="<?php echo (int)$p['id']; ?>">
            <td>
              <?php if ($p['cover_image']): ?>
              <img src="<?php echo s(bg_image_url((string)$p['cover_image'])); ?>" alt="" class="bg-thumb" loading="lazy">
              <?php else: ?>
              <span class="bg-thumb bg-thumb-ph"><?php echo bg_ico('image'); ?></span>
              <?php endif; ?>
            </td>
            <td>
              <p class="bg-cell-title" style="line-height:1.35"><?php echo (string)$p['title'] !== '' ? s((string)$p['title']) : '<span class="bg-faint">(sin título)</span>'; ?></p>
              <p class="bg-cell-sub">/<?php echo s((string)$p['slug']); ?></p>
            </td>
            <td>
              <?php if ($p['cat_name']): ?>
              <span class="bg-badge bg-badge-mute">
                <span class="bg-badge-dot" style="color:<?php echo s((string)($p['cat_color'] ?: '#94a3b8')); ?>"></span>
                <?php echo s((string)$p['cat_name']); ?>
              </span>
              <?php else: ?><span class="bg-faint">—</span><?php endif; ?>
            </td>
            <td><?php echo $statusBadge($p); ?></td>
            <td style="white-space:nowrap">
              <?php if ($p['publish_at'] || $p['created_at']): ?>
              <div style="display:flex;align-items:center;gap:6px;color:var(--bg-ink);font-size:13px;font-weight:600">
                <?php echo bg_ico('calendar'); ?> <?php echo s(bg_fmt_date($p['publish_at'] ?: $p['created_at'], 'd/m/Y')); ?>
              </div>
              <div class="bg-faint" style="font-size:11px;margin-top:2px;padding-left:20px"><?php echo s(bg_fmt_date($p['publish_at'] ?: $p['created_at'], 'H:i')); ?></div>
              <?php else: ?>
              <span class="bg-faint">—</span>
              <?php endif; ?>
            </td>
            <td><span class="bg-badge bg-badge-mute" style="color:#e11d48;background:#fef2f2;border-color:#fecdd3"><?php echo bg_ico('heart'); ?> <?php echo (int)$p['likes_count']; ?></span></td>
            <td><span class="bg-badge bg-badge-mute"><?php echo bg_ico('eye'); ?> <?php echo (int)$p['views_count']; ?></span></td>
            <td class="nxbg-actions">
              <div class="bg-actions" x-data="{st:false}">
                <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_post_form&blog_id=' . $blogId . '&id=' . (int) $p['id'], 'label' => 'Editar', 'icon' => 'pencil', 'size' => 'icon', 'attributes' => ['hx-get' => 'router.php?view=blog_post_form&blog_id=' . $blogId . '&id=' . (int) $p['id'], 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true', 'title' => 'Editar']]); ?>
                <?php echo $renderCoreAction(['element' => 'a', 'href' => $dUrl, 'label' => 'Ver detalle', 'icon' => 'eye', 'size' => 'icon', 'attributes' => ['hx-get' => $dUrl, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true', 'title' => 'Ver detalle']]); ?>
                <?php echo $renderCoreAction(['element' => 'a', 'href' => bg_direct_link($blog, (string) $p['slug']), 'label' => 'Ver en la web', 'icon' => 'external-link', 'size' => 'icon', 'attributes' => ['hx-boost' => 'false', 'target' => '_blank', 'rel' => 'noopener', 'title' => 'Ver en la web']]); ?>
                <?php echo $renderCoreAction(['label' => 'Duplicar', 'icon' => 'copy', 'size' => 'icon', 'attributes' => ['onclick' => 'bgPostDuplicate(' . (int) $p['id'] . ')', 'title' => 'Duplicar']]); ?>
                <div class="bg-dd">
                  <?php
                  // El nombre accesible describe el estado actual; el menú conserva las transiciones disponibles.
                  [$stIco, $stTip] = match ((string)$p['status']) {
                      'published' => ['toggle-right', 'Publicado (visible en el blog) — clic para cambiar'],
                      'scheduled' => ['clock', 'Programado — clic para cambiar'],
                      default     => ['toggle-left', 'Borrador (oculto) — clic para cambiar'],
                  };
                  ?>
                  <?php echo $renderCoreAction(['label' => 'Cambiar estado', 'icon' => $stIco, 'size' => 'icon', 'attributes' => ['@click' => 'st=!st', ':aria-expanded' => 'st.toString()', 'title' => $stTip]]); ?>
                  <div class="bg-dd-menu" style="min-width:190px" x-show="st" x-cloak @click.outside="st=false" x-transition.opacity.duration.150ms>
                    <?php if ($p['status'] !== 'published'): ?>
                    <?php echo $renderCoreAction(['label' => 'Publicar ahora', 'icon' => 'send', 'variant' => 'ghost', 'attributes' => ['@click' => 'st=false', 'onclick' => 'bgPostStatus(' . (int) $p['id'] . ',\'published\')']]); ?>
                    <?php endif; ?>
                    <?php if ($p['status'] === 'published'): ?>
                    <?php echo $renderCoreAction(['label' => 'Despublicar (borrador)', 'icon' => 'file-text', 'variant' => 'ghost', 'attributes' => ['@click' => 'st=false', 'onclick' => 'bgPostStatus(' . (int) $p['id'] . ',\'draft\')']]); ?>
                    <?php elseif ($p['status'] === 'scheduled'): ?>
                    <?php echo $renderCoreAction(['label' => 'Mover a borrador', 'icon' => 'file-text', 'variant' => 'ghost', 'attributes' => ['@click' => 'st=false', 'onclick' => 'bgPostStatus(' . (int) $p['id'] . ',\'draft\')']]); ?>
                    <?php endif; ?>
                  </div>
                </div>
                <?php echo $renderCoreAction(['label' => 'Eliminar', 'icon' => 'trash-2', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['onclick' => 'bgPostDelete(' . (int) $p['id'] . ', ' . json_encode((string) $p['title'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ')', 'title' => 'Eliminar']]); ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Paginación -->
    <div class="bg-pager" style="padding:12px 16px;border-top:1px solid var(--bg-line-soft)">
      <p style="font-size:12.5px;font-weight:600;color:var(--bg-ink-soft)">
        Mostrando <?php echo $total ? ($offset + 1) . '–' . min($offset + 20, $total) : 0; ?> de <?php echo $total; ?> posts
      </p>
      <div class="bg-pager-nums">
        <?php
        $pageBtn = function (int $n, string $label, bool $active = false, bool $disabled = false) {
            if ($disabled) return '<span style="opacity:.4">' . s($label) . '</span>';
            $url = bg_qs(['p' => $n, 'partial' => 'table']);
            return '<a href="#" hx-get="' . s($url) . '" hx-target="#nxbg-region" hx-swap="outerHTML" class="' . ($active ? 'is-cur' : '') . '">' . s($label) . '</a>';
        };
        echo $pageBtn(max(1, $page - 1), '‹', false, $page <= 1);
        $from = max(1, $page - 2);
        $to   = min($lastPage, $page + 2);
        if ($from > 1) echo $pageBtn(1, '1') . ($from > 2 ? '<span>…</span>' : '');
        for ($i = $from; $i <= $to; $i++) echo $pageBtn($i, (string)$i, $i === $page);
        if ($to < $lastPage) echo ($to < $lastPage - 1 ? '<span>…</span>' : '') . $pageBtn($lastPage, (string)$lastPage);
        echo $pageBtn(min($lastPage, $page + 1), '›', false, $page >= $lastPage);
        ?>
      </div>
    </div>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();

$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $flashJs = '<script data-fragment-script="blog-posts-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode((string)($flash['type'] ?? 'info')) . '}}));</script>';
}
if (!empty($_GET['saved'])) {
    $savedMsg = match ((string)$_GET['saved']) {
        'published' => '✅ Post PUBLICADO: ya es visible en el blog.',
        'scheduled' => 'Post programado: se publicará en la fecha indicada.',
        'draft'     => 'Borrador guardado (oculto hasta que lo publiques).',
        'kept'      => 'Cambios guardados.',
        default     => 'Post guardado correctamente.',
    };
    $flashJs .= '<script data-fragment-script="blog-posts-2">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($savedMsg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

if ($partial) { echo $regionHtml . $flashJs; return; }

bg_ui_css();

$tabs = [
    ['blog_posts',      'Posts',              'file-text',        true],
    ['blog_taxonomia',  'Categorías y tags',  'tags',              false],
    ['blog_stats',      'Estadísticas',       'bar-chart-3',       false],
];
?>
<div id="nxbg-posts-root" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <!-- Cabecera + migas -->
    <div class="bg-row-between">
      <div>
        <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="bg-eyebrow" style="display:inline-flex;align-items:center;gap:5px;margin-bottom:6px">
          <?php echo bg_ico('arrow-left'); ?> Mis blogs
        </a>
        <h1 class="bg-h1" style="margin-top:0;display:flex;align-items:center;gap:9px"><?php echo bg_ico('newspaper'); ?> <?php echo s((string)$blog['name']); ?></h1>
        <?php if ($blog['description']): ?><p class="bg-sub"><?php echo s((string)$blog['description']); ?></p><?php endif; ?>
      </div>

      <div class="bg-row" style="align-items:center" x-data="{ code:false }" @keydown.escape.window="code=false">
        <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_post_form&blog_id=' . $blogId, 'label' => 'Nuevo post', 'icon' => 'plus', 'variant' => 'primary', 'attributes' => ['id' => 'bg-guide-nuevo-post', 'hx-get' => 'router.php?view=blog_post_form&blog_id=' . $blogId, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true']]); ?>
        <?php echo $renderCoreAction(['label' => 'Obtener código', 'icon' => 'code-2', 'attributes' => ['@click' => 'code=true', 'id' => 'bg-guide-codigo']]); ?>
        <div class="bg-dd" id="bg-guide-exportar" x-data="{ exp:false, modo:'mes' }" @keydown.escape.window="exp=false">
          <?php echo $renderCoreAction(['label' => 'Exportar', 'icon' => 'download', 'attributes' => ['@click' => 'exp=!exp', ':aria-expanded' => 'exp.toString()', 'aria-controls' => 'nxbg-export-menu']]); ?>
          <div id="nxbg-export-menu" class="bg-dd-menu" style="width:280px;padding:14px" x-show="exp" x-cloak @click.outside="exp=false" x-transition.opacity.duration.150ms>
            <form method="POST" hx-boost="false" target="_blank" action="router.php?view=blog_posts&amp;action=blog_export&amp;blog_id=<?php echo $blogId; ?><?php
                foreach (['q' => $q, 'estado' => $fSt] as $fk => $fv) if ($fv !== '') echo '&amp;' . $fk . '=' . urlencode($fv);
                if ($fCat) echo '&amp;categoria=' . $fCat;
                if ($fTag) echo '&amp;tag=' . $fTag;
            ?>" @submit="exp=false">
              <p class="bg-h3" style="margin-bottom:10px">Exportar posts</p>
              <div class="bg-field"><label for="nxbg-export-period" class="<?php echo s(ui_field_label_classes()); ?>">Periodo</label>
                <select id="nxbg-export-period" name="periodo" x-model="modo" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>">
                  <option value="mes">Por mes</option>
                  <option value="anio">Por año</option>
                  <option value="rango">Por rango de fechas</option>
                  <option value="filtros">Filtros actuales</option>
                </select></div>
              <div x-show="modo==='mes'" class="bg-grid-2 bg-field">
                <select id="nxbg-export-month" name="month" x-bind:disabled="modo !== 'mes'" aria-label="Mes" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php foreach (['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $i => $m): ?>
                  <option value="<?php echo $i + 1; ?>" <?php echo ($i + 1) === (int)date('n') ? 'selected' : ''; ?>><?php echo $m; ?></option>
                  <?php endforeach; ?>
                </select>
                <select id="nxbg-export-month-year" name="year" x-bind:disabled="modo !== 'mes'" aria-label="Año del mes" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 5; $y--): ?><option value="<?php echo $y; ?>"><?php echo $y; ?></option><?php endfor; ?>
                </select>
              </div>
              <div x-show="modo==='anio'" x-cloak class="bg-field">
                <select id="nxbg-export-year" name="year" x-bind:disabled="modo !== 'anio'" aria-label="Año" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>">
                  <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 5; $y--): ?><option value="<?php echo $y; ?>"><?php echo $y; ?></option><?php endfor; ?>
                </select>
              </div>
              <div x-show="modo==='rango'" x-cloak class="bg-grid-2 bg-field">
                <div class="bg-field" style="margin-top:0"><label for="nxbg-export-from" class="<?php echo s(ui_field_label_classes()); ?>">Desde</label><input id="nxbg-export-from" type="date" x-bind:name="modo === 'rango' ? 'from' : 'range_from'" x-bind:disabled="modo !== 'rango'" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                <div class="bg-field" style="margin-top:0"><label for="nxbg-export-to" class="<?php echo s(ui_field_label_classes()); ?>">Hasta</label><input id="nxbg-export-to" type="date" x-bind:name="modo === 'rango' ? 'to' : 'range_to'" x-bind:disabled="modo !== 'rango'" class="<?php echo s(ui_field_classes('text')); ?>"></div>
              </div>
              <fieldset class="bg-field" style="border:0;padding:0;margin:0"><legend class="<?php echo s(ui_field_label_classes()); ?>">Formato</legend>
                <div class="bg-row" style="gap:6px">
                  <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'pdf', 'label' => 'PDF', 'checked' => true]); ?>
                  <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'xls', 'label' => 'Excel']); ?>
                  <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'csv', 'label' => 'CSV']); ?>
                </div></fieldset>
              <?php if ($fFd !== ''): ?><input type="hidden" name="from" value="<?php echo s($fFd); ?>" x-bind:disabled="modo !== 'filtros'"><?php endif; ?>
              <?php if ($fFh !== ''): ?><input type="hidden" name="to" value="<?php echo s($fFh); ?>" x-bind:disabled="modo !== 'filtros'"><?php endif; ?>
              <?php echo $renderCoreAction(['label' => 'Exportar', 'icon' => 'download', 'variant' => 'primary', 'type' => 'submit', 'attributes' => ['style' => 'margin-top:12px;width:100%']]); ?>
            </form>
          </div>
        </div>

        <!-- Modal: obtener código / enlace -->
        <template x-if="code">
          <div class="bg-modal-ov" @click.self="code=false">
            <div class="bg-modal">
              <div class="bg-modal-hd"><h3 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('code-2'); ?> Código para tu web</h3>
                <?php echo $renderCoreAction(['label' => 'Cerrar', 'icon' => 'x', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['@click' => 'code=false', 'title' => 'Cerrar']]); ?></div>
              <div class="bg-modal-bd">
                <label class="bg-label">Fragmento HTML embebible</label>
                <pre id="nxbg-embed-code" class="bg-code" style="overflow-x:auto;margin-bottom:10px"><?php echo s(bg_embed_snippet($blog)); ?></pre>
                <?php echo $renderCoreAction(['label' => 'Copiar código', 'icon' => 'clipboard-copy', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['onclick' => 'bgCopyText(document.getElementById(\'nxbg-embed-code\').textContent, this)', 'style' => 'margin-bottom:16px']]); ?>
                <label class="bg-label">Enlace directo</label>
                <div class="bg-row" style="gap:8px;flex-wrap:nowrap">
                  <input type="text" readonly id="nxbg-direct-link" aria-label="Enlace directo" value="<?php echo s(bg_direct_link($blog)); ?>" class="<?php echo s(ui_field_classes('text')); ?> bg-mono" style="font-size:12px">
                  <?php echo $renderCoreAction(['label' => 'Copiar enlace', 'icon' => 'link', 'size' => 'compact', 'attributes' => ['onclick' => 'bgCopyText(document.getElementById(\'nxbg-direct-link\').value, this)', 'style' => 'flex:none']]); ?>
                </div>
                <div class="bg-note" style="margin-top:16px;color:var(--bg-accent-ink);background:var(--bg-accent-soft);border-color:var(--bg-accent-line)">
                  <?php echo bg_ico('info'); ?> Pega este código en tu web. El blog tomará automáticamente el diseño del sitio.</div>
              </div>
            </div>
          </div>
        </template>

        <?php echo bg_guide_button('posts'); ?>
      </div>
    </div>

    <?php if ((string)$blog['status'] !== 'active'): ?>
    <div class="bg-note" style="align-items:center;color:var(--bg-danger);background:var(--bg-danger-soft);border-color:var(--bg-danger-line)">
      <?php echo bg_ico('alert-triangle'); ?>
      <span style="flex:1">Este blog está <strong>INACTIVO</strong>: el enlace directo y el embed muestran «Blog no encontrado» aunque los posts estén publicados.</span>
      <?php echo $renderCoreAction(['label' => 'Activar blog', 'icon' => 'check', 'variant' => 'secondary', 'size' => 'compact', 'attributes' => ['style' => 'flex:none', 'onclick' => 'bgActivateBlog(this)', 'data-id' => (int) $blog['id'], 'data-name' => (string) $blog['name'], 'data-site' => (string) $blog['site_url'], 'data-desc' => (string) $blog['description']]]); ?>
    </div>
    <?php endif; ?>

    <!-- Tabs internas -->
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tV, $tLbl, $tIco, $tAct]): $tUrl = 'router.php?view=' . $tV . '&blog_id=' . $blogId; ?>
      <a href="<?php echo s($tUrl); ?>" hx-get="<?php echo s($tUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab <?php echo s(ui_selectable_classes('tab')); ?>" <?php echo ui_selected_attribute($tAct, 'current', 'page'); ?>><?php echo bg_ico($tIco); ?> <?php echo $tLbl; ?></a>
      <?php endforeach; ?>
    </div>

    <!-- Búsqueda y filtros (fuera de la región: el input no pierde el foco) -->
    <form id="nxbg-filters" x-data="{ open:false }"
          hx-get="router.php" hx-target="#nxbg-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name='q']"
          onsubmit="return false">
      <input type="hidden" name="view" value="blog_posts">
      <input type="hidden" name="blog_id" value="<?php echo $blogId; ?>">
      <input type="hidden" name="partial" value="table">
      <input type="hidden" name="s" value="<?php echo s($sortCol); ?>">
      <input type="hidden" name="d" value="<?php echo s($sortDir); ?>">
      <div class="bg-row" style="align-items:center">
        <div class="bg-search bg-grow" style="min-width:220px">
          <?php echo bg_ico('search'); ?>
          <input type="search" name="q" aria-label="Buscar posts por título, extracto o hashtag" value="<?php echo s($q); ?>" class="<?php echo s(ui_field_classes('text')); ?> pl-9" placeholder="Buscar por título, extracto o hashtag…">
        </div>
        <select name="st" aria-label="Filtrar por estado" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>" style="min-width:160px">
          <option value="">Todos los estados</option>
          <option value="draft" <?php echo $fSt === 'draft' ? 'selected' : ''; ?>>Borrador</option>
          <option value="scheduled" <?php echo $fSt === 'scheduled' ? 'selected' : ''; ?>>Programado</option>
          <option value="published" <?php echo $fSt === 'published' ? 'selected' : ''; ?>>Publicado</option>
        </select>
        <select name="cat" aria-label="Filtrar por categoría" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>" style="min-width:170px">
          <option value="">Todas las categorías</option>
          <?php foreach ($cats as $c): ?>
          <option value="<?php echo (int)$c['id']; ?>" <?php echo $fCat === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s((string)$c['name']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="tag" aria-label="Filtrar por etiqueta" data-core-select="1" data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>" style="min-width:150px">
          <option value="">Todos los tags</option>
          <?php foreach ($tags as $t): ?>
          <option value="<?php echo (int)$t['id']; ?>" <?php echo $fTag === (int)$t['id'] ? 'selected' : ''; ?>><?php echo s((string)$t['name']); ?></option>
          <?php endforeach; ?>
        </select>
        <div class="bg-dd">
          <?php echo $renderCoreAction(['label' => 'Fechas' . (($fFd || $fFh) ? ' (filtro activo)' : ''), 'icon' => 'calendar', 'attributes' => ['@click' => 'open=!open', ':aria-expanded' => 'open.toString()', 'aria-controls' => 'nxbg-date-filter']]); ?>
          <div id="nxbg-date-filter" class="bg-dd-menu" style="width:260px;padding:14px" x-show="open" x-cloak @click.outside="open=false" x-transition.opacity.duration.150ms>
            <div class="bg-grid-2">
              <div class="bg-field"><label for="nxbg-filter-from" class="<?php echo s(ui_field_label_classes()); ?>">Desde</label><input id="nxbg-filter-from" type="date" name="fd" value="<?php echo s($fFd); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
              <div class="bg-field"><label for="nxbg-filter-to" class="<?php echo s(ui_field_label_classes()); ?>">Hasta</label><input id="nxbg-filter-to" type="date" name="fh" value="<?php echo s($fFh); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            </div>
            <?php echo $renderCoreAction(['label' => 'Aplicar', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['@click' => 'open=false', 'style' => 'margin-top:12px;width:100%']]); ?>
          </div>
        </div>
      </div>
    </form>

    <?php echo $regionHtml; ?>

  </div></div>
</div>

<?php echo $flashJs; ?>
<?php require __DIR__ . '/_confirm.php'; ?>

<script data-fragment-script="blog-posts">
(function () {
  if (window.__bgPostsInit) return;
  window.__bgPostsInit = true;

  var BLOG_VIEW = 'router.php?view=blog_posts';
  var NXBG_API = <?php echo json_encode(bg_public_url('blog/api') . '&op=staff_action&ajax=1', JSON_UNESCAPED_SLASHES); ?>;
  function nxbgApi(doName) {
    var u = NXBG_API + '&do=' + doName;
    return (location.protocol === 'https:' && u.indexOf('http://') === 0) ? 'https://' + u.slice(7) : u;
  }

  function toast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }
  function refresh() {
    var r = document.getElementById('nxbg-region');
    if (r && window.htmx) htmx.ajax('GET', r.dataset.url, { target: '#nxbg-region', swap: 'outerHTML' });
  }
  function blogId() {
    var f = document.querySelector('#nxbg-filters input[name="blog_id"]');
    return f ? f.value : '';
  }

  window.bgCopyText = function (text, btn) {
    (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () {
      toast('Copiado al portapapeles.', 'success');
    }).catch(function () {
      var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta);
      ta.select(); document.execCommand('copy'); ta.remove();
      toast('Copiado al portapapeles.', 'success');
    });
  };

  window.bgPostDelete = async function (id, title) {
    if (!(await bgConfirm('¿Eliminar el post «' + title + '»? Esta acción no se puede deshacer.', { tone: 'danger' }))) return;
    var fd = new FormData(); fd.append('id', id);
    var r = await fetch(nxbgApi('blog_post_delete'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Post eliminado.' : 'Error al eliminar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) refresh();
  };

  window.bgPostDuplicate = async function (id) {
    var fd = new FormData(); fd.append('id', id);
    var r = await fetch(nxbgApi('blog_post_duplicate'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Post duplicado como borrador.' : 'Error al duplicar'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) refresh();
  };

  window.bgActivateBlog = async function (btn) {
    var fd = new FormData();
    fd.append('id', btn.dataset.id); fd.append('name', btn.dataset.name);
    fd.append('site_url', btn.dataset.site || ''); fd.append('description', btn.dataset.desc || '');
    fd.append('status', 'active');
    var r = await fetch(nxbgApi('blog_save'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.ok ? 'Blog ACTIVADO: ya es visible públicamente.' : (r && r.msg) || 'No se pudo activar', r && r.ok ? 'success' : 'error');
    if (r && r.ok) htmx.ajax('GET', 'router.php?view=blog_posts&blog_id=' + btn.dataset.id, { target: '#main-content', swap: 'innerHTML' });
  };

  window.bgPostStatus = async function (id, status) {
    var fd = new FormData(); fd.append('id', id); fd.append('status', status);
    var r = await fetch(nxbgApi('blog_post_status'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return null; });
    toast(r && r.msg ? r.msg : (r && r.ok ? 'Estado actualizado.' : 'Error al cambiar estado'), r && r.ok ? 'success' : 'error');
    if (r && r.ok) refresh();
  };

  // Clic en fila → detalle (delegado, sobrevive a swaps HTMX)
  document.addEventListener('click', function (e) {
    var row = e.target && e.target.closest ? e.target.closest('.nxbg-row') : null;
    if (!row || !document.getElementById('nxbg-posts-root')) return;
    if (e.target.closest('.nxbg-actions, a, button, input, select, label')) return;
    htmx.ajax('GET', 'router.php?view=blog_post_detail&blog_id=' + blogId() + '&id=' + row.dataset.id, { target: '#main-content', swap: 'innerHTML' });
  });
})();
</script>

<script data-fragment-script="bg-guide-steps-posts">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.posts = [
  { sel: null, title: 'Posts de este blog', text: 'Aquí gestionas los artículos de este blog en concreto: crear, publicar, programar y ver su rendimiento.' },
  { sel: '#bg-guide-tabs', title: 'Secciones del blog', text: 'Posts, Categorías y tags y Estadísticas comparten este mismo blog.' },
  { sel: '#nxbg-filters', title: 'Buscador y filtros', text: 'Busca por título, extracto o hashtag, y filtra por estado, categoría, tag o rango de fechas de publicación.' },
  { sel: '#bg-guide-tabla', title: 'Listado de posts', text: 'Cada columna es ordenable. Haz clic en una fila (fuera de los botones) para ver el detalle completo del post.' },
  { sel: 'table.bg-table tbody .bg-actions', title: 'Acciones de la fila', text: 'Editar, ver detalle, ver en la web publicada, duplicar (crea una copia en borrador), cambiar el estado (borrador/programado/publicado) y eliminar el post.' },
  { sel: '#bg-guide-nuevo-post', title: 'Nuevo post', text: 'Abre el editor para escribir un artículo nuevo, con opción de generarlo con IA.' },
  { sel: '#bg-guide-codigo', title: 'Obtener código', text: 'Copia el fragmento HTML embebible o el enlace directo para publicar este blog en tu web.' },
  { sel: '#bg-guide-exportar', title: 'Exportar', text: 'Exporta los posts en PDF, Excel o CSV, por mes, año, rango de fechas o con los filtros actuales.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
