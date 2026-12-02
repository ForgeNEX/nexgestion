<?php
/**
 * BLOG · Vista blog_panel: lista de blogs (Sección 1 del spec).
 * Búsqueda en tiempo real (form fuera de #nxbg-region, ?partial=table
 * re-renderiza solo la región), filtros, orden, paginación 20/pág, modales
 * crear/editar/código/exportar. Look: design system propio (includes/ui.php).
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

/** @var PDO $pdo */

// ── Filtros ──────────────────────────────────────────────────────────────────
$q  = trim((string)($_GET['q'] ?? ''));
$fs = (string)($_GET['fs'] ?? '');
$fd = (string)($_GET['fd'] ?? '');
$fh = (string)($_GET['fh'] ?? '');

$where  = '1=1';
$params = [];
$chips  = [];
if ($q !== '') {
    $where .= ' AND (b.name LIKE ? OR b.site_url LIKE ? OR b.description LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($fs, ['active', 'inactive'], true)) {
    $where .= ' AND b.status = ?';
    $params[] = $fs;
    $chips[] = ['k' => 'fs', 'label' => 'Estado: ' . ($fs === 'active' ? 'Activo' : 'Inactivo')];
}
if ($fd !== '') { $where .= " AND date(b.created_at) >= ?"; $params[] = $fd; $chips[] = ['k' => 'fd', 'label' => 'Desde: ' . $fd]; }
if ($fh !== '') { $where .= " AND date(b.created_at) <= ?"; $params[] = $fh; $chips[] = ['k' => 'fh', 'label' => 'Hasta: ' . $fh]; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = bg_sort(['name', 'site_url', 'status', 'created_at', 'posts', 'updated'], 'created_at');
$orderMap = [
    'name'       => 'b.name' . bg_sql_nocase($pdo),
    'site_url'   => 'b.site_url' . bg_sql_nocase($pdo),
    'status'     => 'b.status',
    'created_at' => 'b.created_at',
    'posts'      => 'posts_count',
    'updated'    => 'last_mod',
];
$orderBy = $orderMap[$sortCol] . ' ' . strtoupper($sortDir);

$stC = $pdo->prepare("SELECT COUNT(*) FROM blog_blogs b WHERE {$where}");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
[$page, $lastPage, $offset] = bg_paginate($total, 20);

$st = $pdo->prepare("
    SELECT b.*,
           (SELECT COUNT(*) FROM blog_posts p WHERE p.blog_id = b.id) AS posts_count,
           COALESCE((SELECT MAX(p.updated_at) FROM blog_posts p WHERE p.blog_id = b.id), b.updated_at) AS last_mod
    FROM blog_blogs b
    WHERE {$where}
    ORDER BY {$orderBy}
    LIMIT 20 OFFSET {$offset}");
$st->execute($params);
$blogs = $st->fetchAll(PDO::FETCH_ASSOC);

$kActive = (int)$pdo->query("SELECT COUNT(*) FROM blog_blogs WHERE status = 'active'")->fetchColumn();
$kPosts  = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'")->fetchColumn();
$kLikes  = (int)$pdo->query('SELECT COALESCE(SUM(likes_count),0) FROM blog_posts')->fetchColumn();
$kViews  = (int)$pdo->query('SELECT COALESCE(SUM(views_count),0) FROM blog_posts')->fetchColumn();

// Cabecera ordenable
$th = function (string $key, string $label) use ($sortCol, $sortDir): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = bg_qs(['s' => $key, 'd' => $next, 'p' => 1, 'partial' => 'table']);
    return '<th><a href="#" hx-get="' . s($url) . '" hx-target="#nxbg-region" hx-swap="outerHTML">'
         . s($label) . ' <span style="color:var(--bg-accent)">' . $arrow . '</span></a></th>';
};

$rowJson = function (array $b): string {
    return s(json_encode([
        'id'          => (int)$b['id'],
        'name'        => (string)$b['name'],
        'site_url'    => (string)$b['site_url'],
        'description' => (string)$b['description'],
        'status'      => (string)$b['status'],
        'snippet'     => bg_embed_snippet($b),
        'link'        => bg_direct_link($b),
    ], JSON_UNESCAPED_UNICODE));
};

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="nxbg-region" data-url="<?php echo s(bg_qs(['partial' => 'table'])); ?>">

  <?php if ($chips): ?>
  <div class="bg-row" style="gap:6px;margin-bottom:12px;align-items:center">
    <?php foreach ($chips as $c): ?>
      <span class="bg-chip"><?php echo s($c['label']); ?>
        <a href="#" hx-get="<?php echo s(bg_qs(['p' => 1, 'partial' => 'table'], [$c['k']])); ?>" hx-target="#nxbg-region" hx-swap="outerHTML" title="Quitar filtro"><?php echo bg_ico('x'); ?></a>
      </span>
    <?php endforeach; ?>
    <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       style="font-size:12px;font-weight:600;color:var(--bg-accent-ink);margin-left:2px">Limpiar filtros</a>
  </div>
  <?php endif; ?>

  <div id="bg-guide-tabla" class="bg-card" style="overflow:hidden">
    <div class="bg-table-wrap">
      <table class="bg-table">
        <thead>
          <tr>
            <?php
            echo $th('name', 'Nombre del blog');
            echo $th('site_url', 'Web destino');
            echo $th('posts', 'Posts');
            echo $th('status', 'Estado');
            echo $th('updated', 'Última modificación');
            ?>
            <th style="text-align:right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$blogs): ?>
          <tr><td colspan="6">
            <div class="bg-empty"><?php echo bg_ico('newspaper'); ?>
              <p>No hay blogs que coincidan. Crea el primero con «Crear blog».</p></div>
          </td></tr>
          <?php endif; ?>
          <?php foreach ($blogs as $b): $pUrl = 'router.php?view=blog_posts&blog_id=' . (int)$b['id']; ?>
          <tr class="nxbg-row" style="cursor:pointer" data-id="<?php echo (int)$b['id']; ?>" data-blog="<?php echo $rowJson($b); ?>">
            <td>
              <p class="bg-cell-title"><?php echo s((string)$b['name']); ?></p>
              <?php if ((string)$b['description'] !== ''): ?>
              <p class="bg-cell-sub" style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo s((string)$b['description']); ?></p>
              <?php endif; ?>
            </td>
            <td>
              <?php if ((string)$b['site_url'] !== ''): ?>
              <a href="<?php echo s((string)$b['site_url']); ?>" hx-boost="false" target="_blank" rel="noopener" onclick="event.stopPropagation()"
                 style="display:inline-flex;align-items:center;gap:5px;color:var(--bg-accent-ink);font-size:12.5px">
                <?php echo bg_ico('globe'); ?>
                <span style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo s(preg_replace('#^https?://#', '', (string)$b['site_url'])); ?></span>
              </a>
              <?php else: ?>
              <span class="bg-faint" style="font-size:12.5px">Sin web destino</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="bg-badge bg-badge-mute"><?php echo bg_ico('file-text'); ?> <?php echo (int)$b['posts_count']; ?></span>
            </td>
            <td><?php echo bg_status_badge((string)$b['status']); ?></td>
            <td style="white-space:nowrap">
              <?php if ($b['last_mod']): ?>
              <div style="display:flex;align-items:center;gap:6px;color:var(--bg-ink);font-size:13px;font-weight:600">
                <?php echo bg_ico('calendar'); ?> <?php echo s(bg_fmt_date((string)$b['last_mod'], 'd/m/Y')); ?>
              </div>
              <div class="bg-faint" style="font-size:11px;margin-top:2px;padding-left:20px"><?php echo s(bg_fmt_date((string)$b['last_mod'], 'H:i')); ?></div>
              <?php else: ?>
              <span class="bg-faint">—</span>
              <?php endif; ?>
            </td>
            <td class="nxbg-actions">
              <div class="bg-actions">
                <?php echo $renderCoreAction(['element' => 'a', 'href' => bg_direct_link($b), 'label' => 'Ver el blog publicado', 'icon' => 'external-link', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['hx-boost' => 'false', 'target' => '_blank', 'rel' => 'noopener', 'onclick' => 'event.stopPropagation()', 'title' => 'Ver el blog publicado (se abre en pestaña nueva)']]); ?>
                <?php echo $renderCoreAction(['element' => 'a', 'href' => $pUrl, 'label' => 'Gestionar posts', 'icon' => 'file-text', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['hx-get' => $pUrl, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true', 'onclick' => 'event.stopPropagation()', 'title' => 'Gestionar posts']]); ?>
                <?php echo $renderCoreAction(['label' => 'Editar blog', 'icon' => 'pencil', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-edit' => true, 'title' => 'Editar blog']]); ?>
                <?php echo $renderCoreAction(['label' => 'Obtener código o enlace', 'icon' => 'code-2', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-code' => true, 'title' => 'Obtener código / enlace']]); ?>
                <?php echo $renderCoreAction(['element' => 'a', 'href' => 'router.php?view=blog_stats&blog_id=' . (int)$b['id'], 'label' => 'Estadísticas', 'icon' => 'bar-chart-3', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['hx-get' => 'router.php?view=blog_stats&blog_id=' . (int)$b['id'], 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => 'true', 'onclick' => 'event.stopPropagation()', 'title' => 'Estadísticas']]); ?>
                <?php echo $renderCoreAction(['label' => 'Duplicar', 'icon' => 'copy', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-duplicate' => true, 'title' => 'Duplicar']]); ?>
                <?php echo $renderCoreAction(['label' => 'Eliminar', 'icon' => 'trash-2', 'variant' => 'danger', 'size' => 'icon', 'attributes' => ['data-bg-delete' => true, 'title' => 'Eliminar']]); ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="bg-pager" style="padding:12px 16px;border-top:1px solid var(--bg-line-soft)">
      <p style="font-size:12.5px;font-weight:600;color:var(--bg-ink-soft)">
        Mostrando <?php echo $total ? ($offset + 1) . '–' . min($offset + 20, $total) : 0; ?> de <?php echo $total; ?> blogs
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
if (is_array($flash) && (!empty($flash['msg']) || !empty($flash['error']))) {
    $msg  = (string)($flash['msg'] ?? $flash['error']);
    $type = (string)($flash['type'] ?? (!empty($flash['ok']) ? 'success' : 'error'));
    $flashJs = '<script data-fragment-script="blog-panel-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

if ($partial) { echo $regionHtml . $flashJs; return; }

bg_ui_css();

// Opciones de blog para el select de exportación
$expBlogs = $pdo->query('SELECT id, name FROM blog_blogs ORDER BY name' . bg_sql_nocase($pdo))->fetchAll(PDO::FETCH_ASSOC);
?>
<div id="nxbg-panel" data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <?php
    ob_start(); ?>
      <?php echo $renderCoreAction(['label' => 'Crear blog', 'icon' => 'plus', 'variant' => 'primary', 'attributes' => ['data-bg-create' => true, 'id' => 'bg-guide-crear']]); ?>
      <div class="bg-dd" id="bg-guide-exportar" x-data="{ exp:false }" @keydown.escape.window="exp=false">
        <?php echo $renderCoreAction(['label' => 'Exportar', 'icon' => 'download', 'variant' => 'secondary', 'attributes' => ['x-on:click' => 'exp=!exp', ':aria-expanded' => 'exp.toString()']]); ?>
        <div class="bg-dd-menu" x-show="exp" x-cloak @click.outside="exp=false" x-transition.opacity.duration.150ms>
          <button type="button" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> w-full justify-start" @click="exp=false; window.__bgExport('mes')"><?php echo bg_ico('calendar'); ?> Exportar posts por mes</button>
          <button type="button" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> w-full justify-start" @click="exp=false; window.__bgExport('anio')"><?php echo bg_ico('calendar-days'); ?> Exportar por año</button>
          <button type="button" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> w-full justify-start" @click="exp=false; window.__bgExport('rango')"><?php echo bg_ico('calendar-range'); ?> Exportar por rango de fechas</button>
          <button type="button" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> w-full justify-start" @click="exp=false; window.__bgExport('filtros')"><?php echo bg_ico('filter'); ?> Exportar con filtros activos</button>
        </div>
      </div>
      <?php echo bg_guide_button('panel'); ?>
    <?php $headActions = ob_get_clean();
    echo bg_page_head('Módulo · Blogs', 'Blogs', 'Crea blogs, publica posts y embébelos en cualquier web con un simple código.', $headActions);
    ?>

    <!-- KPIs -->
    <div class="bg-kpis" id="bg-guide-kpis">
      <div class="bg-kpi"><div class="bg-kpi-lbl"><?php echo bg_ico('newspaper'); ?> Blogs activos</div><div class="bg-kpi-val"><?php echo $kActive; ?></div></div>
      <div class="bg-kpi"><div class="bg-kpi-lbl"><?php echo bg_ico('file-text'); ?> Posts publicados</div><div class="bg-kpi-val"><?php echo $kPosts; ?></div></div>
      <div class="bg-kpi"><div class="bg-kpi-lbl"><?php echo bg_ico('heart'); ?> Likes totales</div><div class="bg-kpi-val"><?php echo $kLikes; ?></div></div>
      <div class="bg-kpi"><div class="bg-kpi-lbl"><?php echo bg_ico('eye'); ?> Vistas totales</div><div class="bg-kpi-val"><?php echo $kViews; ?></div></div>
    </div>

    <!-- Búsqueda y filtros (FUERA de la región: el input no pierde el foco) -->
    <form id="bg-guide-filtros" x-data="{ open:false }"
          hx-get="router.php" hx-target="#nxbg-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name='q']"
          onsubmit="return false">
      <input type="hidden" name="view" value="blog_panel">
      <input type="hidden" name="partial" value="table">
      <input type="hidden" name="s" value="<?php echo s($sortCol); ?>">
      <input type="hidden" name="d" value="<?php echo s($sortDir); ?>">
      <div class="bg-row" style="align-items:center">
        <div class="bg-search bg-grow" style="min-width:220px">
          <?php echo bg_ico('search'); ?>
          <input type="search" name="q" value="<?php echo s($q); ?>" aria-label="Buscar blogs" class="<?php echo s(ui_field_classes('text')); ?> pl-9" placeholder="Buscar por nombre, web destino o descripción…">
        </div>
        <div class="bg-dd">
          <?php echo $renderCoreAction(['label' => $chips ? 'Filtros (' . count($chips) . ')' : 'Filtros', 'icon' => 'filter', 'variant' => 'secondary', 'attributes' => ['x-on:click' => 'open=!open', ':aria-expanded' => 'open.toString()']]); ?>
          <div class="bg-dd-menu" style="width:320px;padding:16px" x-show="open" x-cloak @click.outside="open=false" x-transition.opacity.duration.150ms>
            <label for="nxbg-filter-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
            <select id="nxbg-filter-status" name="fs" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>" style="margin-bottom:14px">
              <option value="">Todos</option>
              <option value="active" <?php echo $fs === 'active' ? 'selected' : ''; ?>>Activo</option>
              <option value="inactive" <?php echo $fs === 'inactive' ? 'selected' : ''; ?>>Inactivo</option>
            </select>
            <p class="<?php echo s(ui_field_label_classes()); ?>">Fecha de creación</p>
            <div class="bg-grid-2">
              <div class="bg-field"><label for="nxbg-filter-from" class="<?php echo s(ui_field_label_classes('sm')); ?>">Desde</label><input id="nxbg-filter-from" type="date" name="fd" value="<?php echo s($fd); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>"></div>
              <div class="bg-field"><label for="nxbg-filter-to" class="<?php echo s(ui_field_label_classes('sm')); ?>">Hasta</label><input id="nxbg-filter-to" type="date" name="fh" value="<?php echo s($fh); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>"></div>
            </div>
            <hr class="bg-divider" style="margin:14px 0">
            <div class="bg-row-between" style="align-items:center">
              <a href="router.php?view=blog_panel" hx-get="router.php?view=blog_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 style="font-size:12.5px;font-weight:600;color:var(--bg-accent-ink)">Limpiar filtros</a>
              <?php echo $renderCoreAction(['label' => 'Cerrar', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['x-on:click' => 'open=false']]); ?>
            </div>
          </div>
        </div>
      </div>
    </form>

    <?php echo $regionHtml; ?>

  </div></div>

  <!-- ── Modal Crear/Editar blog ─────────────────────────────────────────── -->
  <div id="nxbg-modal-edit" class="bg-modal-ov bg-hide">
    <form method="POST" action="router.php?view=blog_panel&action=blog_save" class="bg-modal">
      <input type="hidden" name="id" value="0" id="nxbg-f-id">
      <div class="bg-modal-hd"><h3 class="bg-h2" id="nxbg-modal-edit-title">Crear blog</h3>
        <?php echo $renderCoreAction(['label' => 'Cerrar', 'icon' => 'x', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-modal-close' => true]]); ?></div>
      <div class="bg-modal-bd">
        <div class="bg-field"><label for="nxbg-f-name" class="<?php echo s(ui_field_label_classes()); ?>">Nombre del blog *</label>
          <input type="text" name="name" id="nxbg-f-name" required maxlength="190" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Blog de mi empresa"></div>
        <div class="bg-field"><label for="nxbg-f-site" class="<?php echo s(ui_field_label_classes()); ?>">URL de la web destino</label>
          <input type="text" name="site_url" id="nxbg-f-site" maxlength="500" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="https://www.miempresa.com">
          <div class="bg-note" style="margin-top:8px;color:var(--bg-accent-ink);background:var(--bg-accent-soft);border-color:var(--bg-accent-line)">
            <?php echo bg_ico('sparkles'); ?> Si indicas la URL de tu web, el blog copiará automáticamente sus colores y tipografías.</div></div>
        <div class="bg-field"><label for="nxbg-f-desc" class="<?php echo s(ui_field_label_classes()); ?>">Descripción / subtítulo</label>
          <textarea name="description" id="nxbg-f-desc" rows="2" maxlength="500" class="<?php echo s(ui_field_classes('textarea')); ?>" style="min-height:60px" placeholder="Consejos y novedades…"></textarea></div>
        <div class="bg-field"><label for="nxbg-f-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
          <select name="status" id="nxbg-f-status" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><option value="active">Activo</option><option value="inactive">Inactivo</option></select></div>
      </div>
      <div class="bg-modal-ft">
        <?php echo $renderCoreAction(['label' => 'Cancelar', 'variant' => 'secondary', 'attributes' => ['data-bg-modal-close' => true]]); ?>
        <button type="submit" class="<?php echo s(ui_button_classes('primary')); ?>"><span class="core-action__label" id="nxbg-modal-edit-submit">Crear blog</span></button>
      </div>
    </form>
  </div>

  <!-- ── Modal Obtener código / enlace ────────────────────────────────────── -->
  <div id="nxbg-modal-code" class="bg-modal-ov bg-hide">
    <div class="bg-modal">
      <div class="bg-modal-hd"><h3 class="bg-h2" style="display:flex;align-items:center;gap:8px"><?php echo bg_ico('code-2'); ?> Código para tu web</h3>
        <?php echo $renderCoreAction(['label' => 'Cerrar', 'icon' => 'x', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-modal-close' => true]]); ?></div>
      <div class="bg-modal-bd">
        <p class="bg-sub" id="nxbg-code-blogname" style="margin-top:0;margin-bottom:14px"></p>
        <div id="nxbg-code-inactive" class="bg-note" style="display:none;margin-bottom:14px;align-items:center;color:var(--bg-danger);background:var(--bg-danger-soft);border-color:var(--bg-danger-line)">
          <?php echo bg_ico('alert-triangle'); ?>
          <span style="flex:1">Este blog está <strong>INACTIVO</strong>: el enlace y el código mostrarán «Blog no encontrado» a los visitantes.</span>
          <?php echo $renderCoreAction(['label' => 'Activar ahora', 'variant' => 'primary', 'size' => 'compact', 'attributes' => ['data-bg-activate' => true]]); ?>
        </div>
        <label for="nxbg-code-snippet" class="<?php echo s(ui_field_label_classes()); ?>">Código HTML embebible</label>
        <textarea id="nxbg-code-snippet" readonly rows="3" class="<?php echo s(ui_field_classes('textarea', 'md', 'block', 'mono')); ?>" style="margin-bottom:14px"></textarea>
        <label for="nxbg-code-link" class="<?php echo s(ui_field_label_classes()); ?>">Enlace directo</label>
        <input id="nxbg-code-link" readonly class="<?php echo s(ui_field_classes('text', 'md', 'block', 'mono')); ?>" style="font-size:12px;margin-bottom:14px">
        <div class="bg-note" style="color:var(--bg-ok);background:var(--bg-ok-soft);border-color:var(--bg-ok-line)">
          <?php echo bg_ico('info'); ?> Pega este código en tu web. El blog adoptará automáticamente el diseño del sitio.</div>
      </div>
      <div class="bg-modal-ft">
        <?php echo $renderCoreAction(['label' => 'Cerrar', 'variant' => 'secondary', 'attributes' => ['data-bg-modal-close' => true]]); ?>
        <?php echo $renderCoreAction(['label' => 'Copiar enlace', 'icon' => 'link', 'variant' => 'secondary', 'attributes' => ['data-bg-copy' => 'link']]); ?>
        <?php echo $renderCoreAction(['label' => 'Copiar código', 'icon' => 'clipboard-copy', 'variant' => 'primary', 'attributes' => ['data-bg-copy' => 'snippet']]); ?>
      </div>
    </div>
  </div>

  <!-- ── Modal Exportar ───────────────────────────────────────────────────── -->
  <div id="nxbg-modal-export" class="bg-modal-ov bg-hide">
    <form method="POST" hx-boost="false" target="_blank" id="nxbg-export-form"
          action="router.php?view=blog_panel&action=blog_export<?php foreach (['q','fs','fd','fh'] as $fk) if (!empty($_GET[$fk])) echo '&' . $fk . '=' . urlencode((string)$_GET[$fk]); ?>"
          class="bg-modal">
      <input type="hidden" name="periodo" id="nxbg-exp-periodo" value="mes">
      <div class="bg-modal-hd"><h3 class="bg-h2">Exportar posts</h3>
        <?php echo $renderCoreAction(['label' => 'Cerrar', 'icon' => 'x', 'variant' => 'ghost', 'size' => 'icon', 'attributes' => ['data-bg-modal-close' => true]]); ?></div>
      <div class="bg-modal-bd">
        <p class="bg-sub" id="nxbg-exp-desc" style="margin-top:0;margin-bottom:14px"></p>
        <div class="bg-field"><label for="nxbg-export-blog" class="<?php echo s(ui_field_label_classes()); ?>">Blog</label>
          <select id="nxbg-export-blog" name="blog_id" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><option value="0">Todos los blogs</option>
            <?php foreach ($expBlogs as $ob): ?><option value="<?php echo (int)$ob['id']; ?>"><?php echo s((string)$ob['name']); ?></option><?php endforeach; ?>
          </select></div>
        <div class="bg-grid-2 nxbg-exp-mes bg-field">
          <div class="bg-field" style="margin-top:0"><label for="nxbg-export-month" class="<?php echo s(ui_field_label_classes()); ?>">Mes</label>
            <select id="nxbg-export-month" name="month" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><?php foreach (['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $i => $m): ?>
              <option value="<?php echo $i + 1; ?>" <?php echo ($i + 1) === (int)date('n') ? 'selected' : ''; ?>><?php echo $m; ?></option><?php endforeach; ?></select></div>
          <div class="bg-field" style="margin-top:0"><label for="nxbg-export-year-month" class="<?php echo s(ui_field_label_classes()); ?>">Año</label>
            <select id="nxbg-export-year-month" name="year_m" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 5; $y--): ?>
              <option value="<?php echo $y; ?>" <?php echo $y === (int)date('Y') ? 'selected' : ''; ?>><?php echo $y; ?></option><?php endfor; ?></select></div>
        </div>
        <div class="nxbg-exp-anio bg-field"><label for="nxbg-export-year" class="<?php echo s(ui_field_label_classes()); ?>">Año</label>
          <select id="nxbg-export-year" name="year" data-core-select="1" data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 5; $y--): ?>
            <option value="<?php echo $y; ?>" <?php echo $y === (int)date('Y') ? 'selected' : ''; ?>><?php echo $y; ?></option><?php endfor; ?></select></div>
        <div class="bg-grid-2 nxbg-exp-rango bg-field">
          <div class="bg-field" style="margin-top:0"><label for="nxbg-export-from" class="<?php echo s(ui_field_label_classes()); ?>">Desde</label><input id="nxbg-export-from" type="date" name="from" class="<?php echo s(ui_field_classes('text')); ?>"></div>
          <div class="bg-field" style="margin-top:0"><label for="nxbg-export-to" class="<?php echo s(ui_field_label_classes()); ?>">Hasta</label><input id="nxbg-export-to" type="date" name="to" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        </div>
        <div class="bg-field"><p class="<?php echo s(ui_field_label_classes()); ?>">Formato</p>
          <div class="bg-row">
            <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'pdf', 'label' => 'PDF', 'checked' => true]); ?>
            <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'xls', 'label' => 'Excel']); ?>
            <?php echo $renderCoreChoice(['type' => 'radio', 'name' => 'formato', 'value' => 'csv', 'label' => 'CSV']); ?>
          </div></div>
      </div>
      <div class="bg-modal-ft">
        <?php echo $renderCoreAction(['label' => 'Cancelar', 'variant' => 'secondary', 'attributes' => ['data-bg-modal-close' => true]]); ?>
        <button type="submit" class="<?php echo s(ui_button_classes('primary')); ?>" data-bg-modal-close><?php echo bg_ico('download'); ?> Exportar</button>
      </div>
    </form>
  </div>
</div>

<?php echo $flashJs; ?>

<script data-fragment-script="bg-guide-steps-panel">
window.bgGuideSteps = window.bgGuideSteps || {};
window.bgGuideSteps.panel = [
  { sel: null, title: 'Mis blogs', text: 'Aquí gestionas todos tus blogs: cada uno es un espacio independiente con sus propios posts, diseño y estadísticas, embebible en cualquier web con un código.' },
  { sel: '#bg-guide-kpis', title: 'Indicadores rápidos', text: 'Blogs activos, posts publicados en total, likes y vistas acumuladas de todos tus blogs.' },
  { sel: '#bg-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, web destino o descripción, y filtra por estado (activo/inactivo) o por fecha de creación. Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#bg-guide-tabla', title: 'Listado de blogs', text: 'Cada columna es ordenable haciendo clic en su cabecera. Haz clic en una fila (fuera de los botones de acción) para entrar directamente a gestionar sus posts.' },
  { sel: 'table.bg-table tbody .nxbg-actions', title: 'Acciones de la fila', text: 'De izquierda a derecha: ver el blog publicado, gestionar posts, editar datos del blog, ir a Diseño, obtener el código/enlace para embeberlo, ver estadísticas, duplicar y eliminar (esto último borra también todos sus posts).' },
  { sel: '#bg-guide-crear', title: 'Crear blog', text: 'Da de alta un blog nuevo. Si indicas la URL de su web destino, el blog copiará automáticamente sus colores y tipografías.' },
  { sel: '#bg-guide-exportar', title: 'Exportar', text: 'Genera un PDF, Excel o CSV con los posts de uno o todos los blogs, por mes, por año, por rango de fechas o con los filtros que tengas activos en la lista.' }
];
</script>
<?php echo bg_guide_engine_js(); ?>
<?php require __DIR__ . '/_confirm.php'; ?>

<script data-fragment-script="blog-panel">
(function () {
  if (window.__bgPanelInit) return;
  window.__bgPanelInit = true;

  function toast(msg, type) { window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } })); }
  var NXBG_API = <?php echo json_encode(bg_public_url('blog/api') . '&op=staff_action&ajax=1', JSON_UNESCAPED_SLASHES); ?>;
  function nxbgApi(doName) {
    var u = NXBG_API + '&do=' + doName;
    return (location.protocol === 'https:' && u.indexOf('http://') === 0) ? 'https://' + u.slice(7) : u;
  }
  function region() { return document.getElementById('nxbg-region'); }
  function refresh() { var r = region(); if (r && window.htmx) htmx.ajax('GET', r.dataset.url, { target: '#nxbg-region', swap: 'outerHTML' }); }
  function openModal(id) { var m = document.getElementById(id); if (m) { m.classList.remove('bg-hide'); if (window.lucide) lucide.createIcons(); } }
  function closeModals() { ['nxbg-modal-edit','nxbg-modal-code','nxbg-modal-export'].forEach(function (id) { var m = document.getElementById(id); if (m) m.classList.add('bg-hide'); }); }
  function rowData(el) { var row = el.closest('.nxbg-row'); if (!row) return null; try { return JSON.parse(row.dataset.blog); } catch (e) { return null; } }
  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(text);
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); resolve(); } catch (e) { reject(e); } ta.remove();
    });
  }

  // Exportación: setea el periodo, muestra el sub-bloque correcto y abre el modal
  window.__bgExport = function (periodo) {
    var f = document.getElementById('nxbg-modal-export'); if (!f) return;
    document.getElementById('nxbg-exp-periodo').value = periodo;
    var descs = { mes:'Posts publicados en el mes elegido.', anio:'Posts del año elegido.', rango:'Posts con fecha de publicación dentro del rango.', filtros:'Exporta usando los filtros ahora activos en la lista.' };
    document.getElementById('nxbg-exp-desc').textContent = descs[periodo] || '';
    ['mes','anio','rango'].forEach(function (k) {
      f.querySelectorAll('.nxbg-exp-' + k).forEach(function (el) { el.style.display = (k === periodo) ? '' : 'none'; });
    });
    openModal('nxbg-modal-export');
  };

  document.addEventListener('click', function (e) {
    if (!document.getElementById('nxbg-panel')) return;
    var t = e.target;
    if (t.closest && t.closest('[data-bg-modal-close]')) { closeModals(); return; }
    if (t.classList && t.classList.contains('bg-modal-ov')) { closeModals(); return; }

    if (t.closest && t.closest('[data-bg-create]')) {
      document.getElementById('nxbg-f-id').value = '0';
      document.getElementById('nxbg-f-name').value = '';
      document.getElementById('nxbg-f-site').value = '';
      document.getElementById('nxbg-f-desc').value = '';
      document.getElementById('nxbg-f-status').value = 'active';
      document.getElementById('nxbg-modal-edit-title').textContent = 'Crear blog';
      document.getElementById('nxbg-modal-edit-submit').textContent = 'Crear blog';
      openModal('nxbg-modal-edit'); return;
    }
    var editBtn = t.closest ? t.closest('[data-bg-edit]') : null;
    if (editBtn) {
      e.stopPropagation(); var b = rowData(editBtn); if (!b) return;
      document.getElementById('nxbg-f-id').value = b.id;
      document.getElementById('nxbg-f-name').value = b.name;
      document.getElementById('nxbg-f-site').value = b.site_url;
      document.getElementById('nxbg-f-desc').value = b.description;
      document.getElementById('nxbg-f-status').value = b.status;
      document.getElementById('nxbg-modal-edit-title').textContent = 'Editar blog';
      document.getElementById('nxbg-modal-edit-submit').textContent = 'Guardar cambios';
      openModal('nxbg-modal-edit'); return;
    }
    var codeBtn = t.closest ? t.closest('[data-bg-code]') : null;
    if (codeBtn) {
      e.stopPropagation(); var bc = rowData(codeBtn); if (!bc) return;
      document.getElementById('nxbg-code-blogname').textContent = bc.name;
      document.getElementById('nxbg-code-snippet').value = bc.snippet;
      document.getElementById('nxbg-code-link').value = bc.link;
      // Aviso si el blog está inactivo (el público vería «Blog no encontrado»)
      window.__bgCodeBlog = bc;
      var warn = document.getElementById('nxbg-code-inactive');
      if (warn) warn.style.display = bc.status === 'active' ? 'none' : 'flex';
      openModal('nxbg-modal-code'); return;
    }
    var actBtn = t.closest ? t.closest('[data-bg-activate]') : null;
    if (actBtn && window.__bgCodeBlog) {
      var bb = window.__bgCodeBlog;
      var fda = new FormData();
      fda.append('id', bb.id); fda.append('name', bb.name);
      fda.append('site_url', bb.site_url || ''); fda.append('description', bb.description || '');
      fda.append('status', 'active');
      fetch(nxbgApi('blog_save'), { method: 'POST', body: fda, credentials: 'same-origin' })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) {
          toast(r && r.ok ? 'Blog ACTIVADO: ya es visible públicamente.' : (r && r.msg) || 'No se pudo activar', r && r.ok ? 'success' : 'error');
          if (r && r.ok) {
            var warn = document.getElementById('nxbg-code-inactive');
            if (warn) warn.style.display = 'none';
            window.__bgCodeBlog.status = 'active';
            refresh();
          }
        });
      return;
    }
    var copyBtn = t.closest ? t.closest('[data-bg-copy]') : null;
    if (copyBtn) {
      var what = copyBtn.dataset.bgCopy;
      var val = what === 'link' ? document.getElementById('nxbg-code-link').value : document.getElementById('nxbg-code-snippet').value;
      copyText(val).then(function () { toast(what === 'link' ? 'Enlace copiado al portapapeles.' : 'Código copiado al portapapeles.', 'success'); })
                   .catch(function () { toast('No se pudo copiar. Copia manualmente.', 'error'); });
      return;
    }
    var dupBtn = t.closest ? t.closest('[data-bg-duplicate]') : null;
    if (dupBtn) {
      e.stopPropagation(); var bd = rowData(dupBtn); if (!bd) return;
      var fd = new FormData(); fd.append('id', bd.id);
      fetch(nxbgApi('blog_duplicate'), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) { toast(r && r.msg ? r.msg : 'Error al duplicar', r && r.ok ? 'success' : 'error'); if (r && r.ok) refresh(); });
      return;
    }
    var delBtn = t.closest ? t.closest('[data-bg-delete]') : null;
    if (delBtn) {
      e.stopPropagation(); var bx = rowData(delBtn); if (!bx) return;
      if (!delBtn.dataset.nxConfirmed) {
        bgConfirm('¿Eliminar el blog «' + bx.name + '» y todos sus posts? Esta acción no se puede deshacer.', { tone: 'danger' }).then(function (ok) { if (!ok) return; delBtn.dataset.nxConfirmed = '1'; delBtn.click(); delete delBtn.dataset.nxConfirmed; });
        return;
      }
      var fdd = new FormData(); fdd.append('id', bx.id);
      fetch(nxbgApi('blog_delete'), { method: 'POST', body: fdd, credentials: 'same-origin' })
        .then(function (x) { return x.json(); }).catch(function () { return null; })
        .then(function (r) { toast(r && r.msg ? r.msg : 'Error al eliminar', r && r.ok ? 'success' : 'error'); if (r && r.ok) refresh(); });
      return;
    }
    var row = t.closest ? t.closest('.nxbg-row') : null;
    if (row && !t.closest('.nxbg-actions, a, button, input, select, label')) {
      htmx.ajax('GET', 'router.php?view=blog_posts&blog_id=' + row.dataset.id, { target: '#main-content', swap: 'innerHTML' });
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('nxbg-panel')) closeModals(); });
})();
</script>
