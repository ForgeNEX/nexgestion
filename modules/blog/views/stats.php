<?php
/**
 * BLOG · Estadísticas (blog_stats).
 * Sin &blog_id → dashboard GLOBAL (todos los blogs, con selector para saltar
 * a uno). Con &blog_id → dashboard del blog (migas + tabs del blog).
 * Periodo por GET (?per=dia|semana|mes|anio|rango&from&to) — default mes actual.
 * KPIs del periodo desde blog_events; totales acumulados desde blog_posts.
 * Gráficas Apache ECharts re-renderizables tras swaps HTMX (instancias en
 * window.__bgStatsCharts, se destruyen antes de crear).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

// Sin esquema (módulo no instalado) mostramos aviso, nunca un 500 opaco.
if (!bg_ensure_schema($GLOBALS['pdo'] ?? null)) { echo bg_schema_notice(); return; }
$pdo = $GLOBALS['pdo'];

$blogId = (int)($_GET['blog_id'] ?? 0);
$blog   = $blogId > 0 ? bg_blog($blogId) : null;
if ($blogId > 0 && !$blog) { $blogId = 0; }

$blogs = $pdo->query('SELECT id, name FROM blog_blogs ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

// ── Periodo ──────────────────────────────────────────────────────────────────
$per = (string)($_GET['per'] ?? 'mes');
if (!in_array($per, ['dia', 'semana', 'mes', 'anio', 'rango'], true)) $per = 'mes';
$today = date('Y-m-d');
switch ($per) {
    case 'dia':    $from = $today; $to = $today; break;
    case 'semana': $from = date('Y-m-d', strtotime('-6 days')); $to = $today; break;
    case 'anio':   $from = date('Y-01-01'); $to = $today; break;
    case 'rango':
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01');
        $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? ''))   ? (string)$_GET['to']   : $today;
        if ($from > $to) { [$from, $to] = [$to, $from]; }
        break;
    case 'mes':
    default:       $from = date('Y-m-01'); $to = $today; break;
}
$perLabels = ['dia' => 'Hoy', 'semana' => 'Últimos 7 días', 'mes' => 'Mes actual', 'anio' => 'Año actual', 'rango' => 'Rango'];
$perLabel  = $per === 'rango' ? bg_fmt_date($from, 'd/m/Y') . ' — ' . bg_fmt_date($to, 'd/m/Y') : $perLabels[$per];

// ── Filtros SQL comunes ──────────────────────────────────────────────────────
$bWhere  = $blogId > 0 ? ' AND blog_id = ' . $blogId : '';
$evWhere = "created_at >= '" . $from . " 00:00:00' AND created_at <= '" . $to . " 23:59:59'" . $bWhere;

// ── KPIs: posts por estado (acumulado) ───────────────────────────────────────
$byStatus = ['draft' => 0, 'scheduled' => 0, 'published' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) n FROM blog_posts WHERE 1=1 $bWhere GROUP BY status") as $r) {
    if (isset($byStatus[$r['status']])) $byStatus[$r['status']] = (int)$r['n'];
}
$totalPosts = array_sum($byStatus);

// Totales acumulados de contadores
$tot = $pdo->query("SELECT COALESCE(SUM(likes_count),0) l, COALESCE(SUM(views_count),0) v, COALESCE(SUM(shares_count),0) s FROM blog_posts WHERE 1=1 $bWhere")->fetch(PDO::FETCH_ASSOC);

// KPIs del periodo (eventos)
$perKpi = ['view' => 0, 'like' => 0, 'unlike' => 0, 'share' => 0];
foreach ($pdo->query("SELECT type, COUNT(*) n FROM blog_events WHERE $evWhere GROUP BY type") as $r) {
    if (isset($perKpi[$r['type']])) $perKpi[$r['type']] = (int)$r['n'];
}
$perLikes = max(0, $perKpi['like'] - $perKpi['unlike']);

// Shares por canal (periodo)
$byChannel = [];
foreach ($pdo->query("SELECT COALESCE(channel,'otros') ch, COUNT(*) n FROM blog_events WHERE type='share' AND $evWhere GROUP BY channel ORDER BY n DESC") as $r) {
    $byChannel[(string)$r['ch']] = (int)$r['n'];
}

// ── Rankings (acumulado, top 10) ─────────────────────────────────────────────
$topLikes = $pdo->query("SELECT p.id, p.blog_id, p.title, p.likes_count, p.views_count FROM blog_posts p WHERE 1=1 " . ($blogId > 0 ? ' AND p.blog_id = ' . $blogId : '') . " ORDER BY p.likes_count DESC, p.views_count DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$topViews = $pdo->query("SELECT p.id, p.blog_id, p.title, p.likes_count, p.views_count FROM blog_posts p WHERE 1=1 " . ($blogId > 0 ? ' AND p.blog_id = ' . $blogId : '') . " ORDER BY p.views_count DESC, p.likes_count DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// ── Datos de gráficas ────────────────────────────────────────────────────────
// Barras: vistas por post en el periodo (top 12)
$evWhereE = "e.created_at >= '" . $from . " 00:00:00' AND e.created_at <= '" . $to . " 23:59:59'" . ($blogId > 0 ? ' AND e.blog_id = ' . $blogId : '');
$barRows = $pdo->query("SELECT p.title t, COUNT(*) n FROM blog_events e JOIN blog_posts p ON p.id = e.post_id WHERE e.type='view' AND $evWhereE GROUP BY e.post_id ORDER BY n DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);

// Línea: evolución diaria de vistas y likes en el periodo
$daily = ['view' => [], 'like' => []];
foreach ($pdo->query("SELECT date(created_at) d, type, COUNT(*) n FROM blog_events WHERE type IN ('view','like') AND $evWhere GROUP BY date(created_at), type") as $r) {
    $daily[(string)$r['type']][(string)$r['d']] = (int)$r['n'];
}
$dates = [];
$cursor = strtotime($from);
$end    = strtotime($to);
$guardN = 0;
while ($cursor <= $end && $guardN < 370) { $dates[] = date('Y-m-d', $cursor); $cursor += 86400; $guardN++; }
$lineViews = array_map(fn($d) => $daily['view'][$d] ?? 0, $dates);
$lineLikes = array_map(fn($d) => $daily['like'][$d] ?? 0, $dates);

// Donut: posts por categoría
$donutRows = $pdo->query("SELECT COALESCE(c.name,'Sin categoría') t, COUNT(*) n FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id WHERE 1=1 " . ($blogId > 0 ? ' AND p.blog_id = ' . $blogId : '') . " GROUP BY COALESCE(c.name,'Sin categoría') ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);

$chartData = [
    'bar'   => ['labels' => array_column($barRows, 't'), 'values' => array_map('intval', array_column($barRows, 'n'))],
    'line'  => ['dates' => array_map(fn($d) => bg_fmt_date($d, 'd/m'), $dates), 'views' => $lineViews, 'likes' => $lineLikes],
    'donut' => ['labels' => array_column($donutRows, 't'), 'values' => array_map('intval', array_column($donutRows, 'n'))],
];

$statsUrl = fn(array $over = []) => bg_qs($over + ['view' => 'blog_stats'], ['p']);

// Tabs de navegación dentro del blog
$tabs = [
    ['blog_posts',      'Posts',              'file-text'],
    ['blog_taxonomia',  'Categorías y tags',  'tags'],
    ['blog_stats',      'Estadísticas',       'bar-chart-3'],
];

bg_ui_css();
?>
<div data-module-root="blog" hx-history="false">
  <div class="bg-wrap"><div class="bg-shell">

    <?php if ($blog): ?>
    <!-- Migas + cabecera + tabs del blog -->
    <div>
      <?php
        $coreAction = [
            'element' => 'a',
            'label' => 'Mis blogs',
            'variant' => 'ghost',
            'size' => 'compact',
            'icon' => 'arrow-left',
            'href' => 'router.php?view=blog_panel',
            'attributes' => [
                'hx-get' => 'router.php?view=blog_panel',
                'hx-target' => '#main-content',
                'hx-swap' => 'innerHTML',
                'hx-push-url' => 'true',
            ],
        ];
        include dirname(__DIR__, 3) . '/views/partials/core_action.php';
      ?>
      <?php echo bg_page_head(s((string)$blog['name']), 'Estadísticas', 'Periodo: ' . s($perLabel), bg_guide_button('stats')); ?>
    </div>
    <div class="bg-tabs" id="bg-guide-tabs">
      <?php foreach ($tabs as [$tv, $tl, $ti]): $act = $tv === 'blog_stats'; ?>
      <a href="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>"
         hx-get="router.php?view=<?php echo $tv; ?>&blog_id=<?php echo $blogId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-tab <?php echo $act ? 'is-active' : ''; ?>"><?php echo bg_ico($ti); ?> <?php echo s($tl); ?></a>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <?php echo bg_page_head('Módulo · Blogs', 'Estadísticas de blogs', 'Vista global de todos los blogs · ' . s($perLabel), bg_guide_button('stats')); ?>
    <?php endif; ?>

    <!-- Barra: selector de blog + periodo + exportar -->
    <div id="bg-guide-periodo" class="bg-card bg-card-pad">
      <div class="bg-row-between" style="align-items:flex-end">
        <form method="get" action="router.php" class="bg-row" style="align-items:flex-end;gap:12px">
          <input type="hidden" name="view" value="blog_stats">
          <div class="bg-field" style="margin-top:0">
            <label for="nxbg-stats-blog" class="<?= s(ui_field_label_classes('sm')) ?>">Blog</label>
            <select id="nxbg-stats-blog" name="blog_id" data-core-select="1" onchange="this.form.submit()" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="min-width:180px">
              <option value="0">Todos los blogs</option>
              <?php foreach ($blogs as $b): ?>
              <option value="<?php echo (int)$b['id']; ?>" <?php echo $blogId === (int)$b['id'] ? 'selected' : ''; ?>><?php echo s((string)$b['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bg-field" style="margin-top:0">
            <label for="nxbg-stats-period" class="<?= s(ui_field_label_classes('sm')) ?>">Periodo</label>
            <select id="nxbg-stats-period" name="per" data-core-select="1" onchange="const r = this.value === 'rango'; this.form.querySelectorAll('[data-bg-range]').forEach(el => { el.hidden = !r; }); if (!r) this.form.submit();"
                    class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="min-width:170px">
              <?php foreach ($perLabels as $k => $l): ?>
              <option value="<?php echo $k; ?>" <?php echo $per === $k ? 'selected' : ''; ?>><?php echo $k === 'rango' ? 'Rango personalizado' : s($l); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bg-field" data-bg-range <?php echo $per !== 'rango' ? 'hidden' : ''; ?> style="margin-top:0">
            <label for="nxbg-stats-from" class="<?= s(ui_field_label_classes('sm')) ?>">Desde</label>
            <input id="nxbg-stats-from" type="date" name="from" value="<?php echo s($from); ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
          </div>
          <div class="bg-field" data-bg-range <?php echo $per !== 'rango' ? 'hidden' : ''; ?> style="margin-top:0">
            <label for="nxbg-stats-to" class="<?= s(ui_field_label_classes('sm')) ?>">Hasta</label>
            <input id="nxbg-stats-to" type="date" name="to" value="<?php echo s($to); ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
          </div>
          <?php
            $coreAction = [
                'label' => 'Aplicar',
                'variant' => 'primary',
                'size' => 'compact',
                'type' => 'submit',
                'attributes' => ['data-bg-range' => true, 'hidden' => $per !== 'rango'],
            ];
            include dirname(__DIR__, 3) . '/views/partials/core_action.php';
          ?>
        </form>

        <div class="bg-dd" x-data="{open:false}">
          <?php
            $coreAction = [
                'label' => 'Exportar dashboard',
                'variant' => 'secondary',
                'size' => 'compact',
                'type' => 'button',
                'icon' => 'download',
                'attributes' => ['x-on:click' => 'open=!open', 'x-on:click.outside' => 'open=false'],
            ];
            include dirname(__DIR__, 3) . '/views/partials/core_action.php';
          ?>
          <div class="bg-dd-menu" x-show="open" x-cloak x-transition>
            <form method="post" hx-boost="false" target="_blank" action="router.php?view=blog_stats&action=blog_export&scope=stats&blog_id=<?php echo $blogId; ?>&periodo=rango&from=<?php echo s($from); ?>&to=<?php echo s($to); ?>">
              <p class="bg-label" style="padding:4px 8px 6px">Periodo actual (<?php echo s($perLabel); ?>)</p>
              <?php foreach ([
                  'csv' => ['CSV', 'file-text'],
                  'xls' => ['Excel', 'file-spreadsheet'],
                  'pdf' => ['PDF / Imprimir', 'printer'],
              ] as $formato => [$etiqueta, $icono]): ?>
                <?php
                  $coreAction = [
                      'label' => $etiqueta,
                      'variant' => 'ghost',
                      'size' => 'compact',
                      'type' => 'submit',
                      'icon' => $icono,
                      'attributes' => ['name' => 'formato', 'value' => $formato, 'data-blog-menu-action' => true],
                  ];
                  include dirname(__DIR__, 3) . '/views/partials/core_action.php';
                ?>
              <?php endforeach; ?>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- KPIs -->
    <div id="bg-guide-kpis" class="bg-kpis">
      <div class="bg-kpi">
        <div class="bg-kpi-lbl"><?php echo bg_ico('file-text'); ?> Posts</div>
        <div class="bg-kpi-val"><?php echo $totalPosts; ?></div>
        <p class="bg-kpi-sub">
          <span style="color:var(--bg-ok)">● <?php echo $byStatus['published']; ?> publicados</span>
          · <span style="color:var(--bg-warn)">● <?php echo $byStatus['scheduled']; ?> programados</span>
          · <span style="color:var(--bg-faint)">● <?php echo $byStatus['draft']; ?> borradores</span>
        </p>
      </div>
      <div class="bg-kpi">
        <div class="bg-kpi-lbl"><?php echo bg_ico('eye'); ?> Vistas</div>
        <div class="bg-kpi-val"><?php echo (int)$tot['v']; ?></div>
        <p class="bg-kpi-sub"><?php echo $perKpi['view']; ?> en el periodo (<?php echo s($perLabel); ?>)</p>
      </div>
      <div class="bg-kpi">
        <div class="bg-kpi-lbl"><?php echo bg_ico('heart'); ?> Likes</div>
        <div class="bg-kpi-val"><?php echo (int)$tot['l']; ?></div>
        <p class="bg-kpi-sub"><?php echo $perLikes; ?> en el periodo</p>
      </div>
      <div class="bg-kpi">
        <div class="bg-kpi-lbl"><?php echo bg_ico('share-2'); ?> Compartidos</div>
        <div class="bg-kpi-val"><?php echo (int)$tot['s']; ?></div>
        <p class="bg-kpi-sub" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?php echo s(implode(' · ', array_map(fn($k, $v) => ucfirst($k) . ': ' . $v, array_keys($byChannel), $byChannel)) ?: 'Sin shares en el periodo'); ?>">
          <?php if ($byChannel): ?>
            <?php echo s(implode(' · ', array_slice(array_map(fn($k, $v) => ucfirst($k) . ' ' . $v, array_keys($byChannel), $byChannel), 0, 3))); ?>
          <?php else: ?>
            <?php echo $perKpi['share']; ?> en el periodo
          <?php endif; ?>
        </p>
      </div>
    </div>

    <!-- Gráficas -->
    <div id="bg-guide-graficas" class="nxbg-charts-grid">
      <div class="bg-card bg-card-pad nxbg-chart-wide">
        <h3 class="bg-h3">Evolución diaria · vistas y likes</h3>
        <p class="bg-sub" style="margin-bottom:8px"><?php echo s($perLabel); ?></p>
        <div id="bg-chart-line" style="min-height:240px"></div>
      </div>
      <div class="bg-card bg-card-pad">
        <h3 class="bg-h3">Posts por categoría</h3>
        <p class="bg-sub" style="margin-bottom:8px">Distribución total</p>
        <div id="bg-chart-donut" style="min-height:240px"></div>
      </div>
    </div>
    <div class="bg-card bg-card-pad">
      <h3 class="bg-h3">Vistas por post</h3>
      <p class="bg-sub" style="margin-bottom:8px">Top 12 del periodo · <?php echo s($perLabel); ?></p>
      <div id="bg-chart-bar" style="min-height:260px"></div>
    </div>

    <!-- Rankings -->
    <div id="bg-guide-rankings" class="bg-grid-2">
      <?php
      $rankings = [
          ['Posts más gustados', 'heart', 'var(--bg-danger)', $topLikes, 'likes_count', 'likes'],
          ['Posts más vistos',   'eye',   '#0284c7',          $topViews, 'views_count', 'vistas'],
      ];
      foreach ($rankings as [$rTitle, $rIco, $rColor, $rRows, $rCol, $rUnit]): ?>
      <div class="bg-card">
        <div class="bg-card-hd"><h3 class="bg-h3" style="display:flex;align-items:center;gap:7px"><span style="color:<?php echo $rColor; ?>;display:inline-flex"><?php echo bg_ico($rIco); ?></span> <?php echo s($rTitle); ?></h3></div>
        <div class="bg-card-bd" style="padding:8px 10px">
          <?php if (!$rRows): ?>
            <div class="bg-empty" style="padding:26px 10px"><p>Todavía no hay posts.</p></div>
          <?php endif; ?>
          <?php foreach ($rRows as $i => $p): ?>
          <a href="router.php?view=blog_post_detail&blog_id=<?php echo (int)$p['blog_id']; ?>&id=<?php echo (int)$p['id']; ?>"
             hx-get="router.php?view=blog_post_detail&blog_id=<?php echo (int)$p['blog_id']; ?>&id=<?php echo (int)$p['id']; ?>"
             hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="nxbg-rank-row">
            <span class="nxbg-rank-num"><?php echo $i + 1; ?></span>
            <span class="bg-grow" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12.5px"><?php echo s((string)$p['title']); ?></span>
            <span style="font-size:11.5px;font-weight:700;color:<?php echo $rColor; ?>;flex:none"><?php echo (int)$p[$rCol]; ?> <?php echo $rUnit; ?></span>
          </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div></div>

  <script type="application/json" id="bg-stats-data"><?php echo json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?></script>
  <script data-fragment-script="blog-stats-1">
  (function () {
    var el = document.getElementById('bg-stats-data');
    if (!el || !window.CRMECharts || typeof window.CRMECharts.render !== 'function') return;
    var data;
    try { data = JSON.parse(el.textContent); } catch (e) { return; }

    // Instancias vivas entre swaps HTMX: el runtime destruye antes de re-crear.
    window.__bgStatsCharts = window.__bgStatsCharts || {};
    var charts = window.__bgStatsCharts;
    function render(id, opts) {
      var node = document.getElementById(id);
      if (!node) return;
      window.CRMECharts.render(node, opts).then(function (instance) {
        if (instance) charts[id] = instance;
      });
    }

    var baseFont = { fontFamily: 'Inter, ui-sans-serif, sans-serif' };

    render('bg-chart-line', {
      chart: Object.assign({ type: 'area', height: 250, toolbar: { show: false }, zoom: { enabled: false } }, baseFont),
      series: [
        { name: 'Vistas', data: data.line.views },
        { name: 'Likes',  data: data.line.likes }
      ],
      xaxis: { categories: data.line.dates, labels: { style: { fontSize: '10px' }, rotate: 0, hideOverlappingLabels: true } },
      yaxis: { labels: { style: { fontSize: '10px' } } },
      colors: ['#0ea5e9', '#f43f5e'],
      stroke: { curve: 'smooth', width: 2 },
      fill: { type: 'gradient', gradient: { opacityFrom: 0.25, opacityTo: 0.02 } },
      dataLabels: { enabled: false },
      grid: { borderColor: '#f1f5f9' },
      legend: { fontSize: '11px' }
    });

    render('bg-chart-donut', {
      chart: Object.assign({ type: 'donut', height: 250 }, baseFont),
      series: data.donut.values.length ? data.donut.values : [1],
      labels: data.donut.labels.length ? data.donut.labels : ['Sin datos'],
      colors: ['#6366f1', '#0ea5e9', '#f59e0b', '#10b981', '#f43f5e', '#8b5cf6', '#64748b'],
      legend: { position: 'bottom', fontSize: '11px' },
      dataLabels: { enabled: true, style: { fontSize: '10px' } },
      stroke: { width: 1 }
    });

    render('bg-chart-bar', {
      chart: Object.assign({ type: 'bar', height: 270, toolbar: { show: false } }, baseFont),
      series: [{ name: 'Vistas', data: data.bar.values }],
      xaxis: { categories: data.bar.labels.map(function (t) { return t.length > 28 ? t.slice(0, 27) + '…' : t; }), labels: { style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '10px' } } },
      colors: ['#6366f1'],
      plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: '60%' } },
      dataLabels: { enabled: false },
      grid: { borderColor: '#f1f5f9' },
      noData: { text: 'Sin vistas en el periodo' }
    });
  })();
  </script>

  <style>
  .nxbg-charts-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;}
  .nxbg-chart-wide{grid-column:auto;}
  .nxbg-rank-row{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:var(--bg-r-xs);transition:background .15s;}
  .nxbg-rank-row:hover{background:#f8fafc;}
  .nxbg-rank-num{width:22px;height:22px;border-radius:6px;background:#f1f5f9;color:var(--bg-muted);font-size:10.5px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;flex:none;}
  @media(max-width:900px){.nxbg-charts-grid{grid-template-columns:1fr;}}
  </style>

  <script data-fragment-script="bg-guide-steps-stats">
  window.bgGuideSteps = window.bgGuideSteps || {};
  window.bgGuideSteps.stats = [
    { sel: null, title: 'Estadísticas', text: '<?php echo $blog ? 'Rendimiento de este blog en concreto.' : 'Vista global de todos tus blogs, con un selector para entrar en las estadísticas de uno solo.'; ?>' },
    { sel: '#bg-guide-periodo', title: 'Blog y periodo', text: 'Cambia de blog (o «Todos los blogs») y elige el periodo: hoy, últimos 7 días, mes actual, año actual o un rango de fechas personalizado. El botón «Exportar dashboard» descarga el periodo actual en CSV, Excel o PDF.' },
    { sel: '#bg-guide-kpis', title: 'Indicadores', text: 'Posts por estado (publicado/programado/borrador), vistas y likes totales frente a los del periodo elegido, y compartidos por canal.' },
    { sel: '#bg-guide-graficas', title: 'Gráficas', text: 'Evolución diaria de vistas y likes en el periodo, distribución de posts por categoría y ranking de vistas por post.' },
    { sel: '#bg-guide-rankings', title: 'Rankings', text: 'Los 10 posts con más likes y los 10 con más vistas (acumulado histórico, no solo del periodo). Haz clic en uno para ir a su ficha.' }
  ];
  </script>
  <?php echo bg_guide_engine_js(); ?>
</div>
