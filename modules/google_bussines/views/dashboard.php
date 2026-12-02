<?php
/**
 * GOOGLE BUSINESS · Dashboard (gb_dashboard).
 * Filtro de periodo (hoy/7/30/365 días o rango custom; default 30) + filtro
 * cliente/ficha (selects con recarga htmx). KPIs con delta vs periodo anterior
 * (vistas/clics web/llamadas/rutas de gb_metricas + nº reseñas), nº fichas con
 * estado de conexiones, completitud media, posts/fotos del mes, rating medio y
 * tiempo medio de respuesta, keywords en top-3. Tres gráficas Apache ECharts
 * (interacción diaria 4 series · evolución del ranking medio · barras
 * comparativa de vistas entre fichas) con datos embebidos en el primer render
 * y redibujado sin recargar vía fetch a la acción dash_data al cambiar el
 * periodo. Resumen IA del periodo (gb_ai_generate 'seo'; oculto si IA off) y
 * tarjetas de salud clicables (completitud <60%, reseñas sin responder,
 * tokens caducados, tareas manuales pendientes).
 * Todos los rangos de fecha se calculan en PHP y viajan como binds (SQL portable).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/ai.php';
gb_require('ver');

$flash = $module_action_result ?? null;
echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();
$pdo = $GLOBALS['pdo'];

// ── Periodo (rango actual + rango anterior de igual longitud) ────────────────
$mapa = ['dia' => 1, 'semana' => 7, 'mes' => 30, 'anio' => 365, 'año' => 365];
$raw  = trim((string)($_GET['periodo'] ?? '30'));
$esFecha = static fn($v): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime((string)$v) !== false;
if ($raw === 'custom') {
    $desde = $esFecha($_GET['desde'] ?? '') ? (string)$_GET['desde'] : date('Y-m-d', strtotime('-29 days'));
    $hasta = $esFecha($_GET['hasta'] ?? '') ? (string)$_GET['hasta'] : date('Y-m-d');
    if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
    $dias = max(1, min(730, (int)floor((strtotime($hasta) - strtotime($desde)) / 86400) + 1));
    $periodoKey = 'custom';
} else {
    $dias  = $mapa[$raw] ?? (int)$raw;
    $dias  = max(1, min(730, $dias ?: 30));
    $hasta = date('Y-m-d');
    $desde = date('Y-m-d', strtotime($hasta . ' -' . ($dias - 1) . ' days'));
    $periodoKey = (string)$dias;
}
$prevHasta = date('Y-m-d', strtotime($desde . ' -1 day'));
$prevDesde = date('Y-m-d', strtotime($desde . ' -' . $dias . ' days'));
$periodoLabel = 'Del ' . gb_date_es($desde) . ' al ' . gb_date_es($hasta) . ' · ' . $dias . ' día' . ($dias === 1 ? '' : 's');

// ── Filtros cliente / ficha ──────────────────────────────────────────────────
$fichasAll = gb_listings_activos();
$fCliente  = (int)($_GET['cliente_id'] ?? 0);
$fListing  = (int)($_GET['listing_id'] ?? 0);
if ($fListing && !isset($fichasAll[$fListing])) $fListing = 0;

$clientesConFicha = [];
foreach ($fichasAll as $f) {
    if (!empty($f['cliente_id'])) $clientesConFicha[(int)$f['cliente_id']] = true;
}
$clientes = array_filter(gb_clients_options(), fn($cid) => isset($clientesConFicha[(int)$cid]), ARRAY_FILTER_USE_KEY);

$scope = [];   // ids de fichas en el ámbito filtrado
foreach ($fichasAll as $f) {
    if ($fCliente && (int)$f['cliente_id'] !== $fCliente) continue;
    if ($fListing && (int)$f['id'] !== $fListing) continue;
    $scope[] = (int)$f['id'];
}
$in = $scope ? implode(',', $scope) : '0';

// ── KPIs de métricas con delta vs periodo anterior ───────────────────────────
$suma = static function (string $d1, string $d2) use ($pdo, $in): array {
    $st = $pdo->prepare("SELECT COALESCE(SUM(vistas),0) v, COALESCE(SUM(clicks_web),0) c,
                                COALESCE(SUM(llamadas),0) l, COALESCE(SUM(rutas),0) r
                           FROM gb_metricas WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?");
    $st->execute([$d1, $d2]);
    return array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: ['v' => 0, 'c' => 0, 'l' => 0, 'r' => 0]);
};
$deltaCalc = static function (int $cur, int $prev): array {
    if ($prev <= 0) {
        return ['pct' => null, 'dir' => $cur > 0 ? 'up' : 'flat', 'txt' => $cur > 0 ? 'nuevo' : 'sin datos previos'];
    }
    $p = ($cur - $prev) * 100 / $prev;
    $dir = $p > 0.05 ? 'up' : ($p < -0.05 ? 'down' : 'flat');
    return ['pct' => round($p, 1), 'dir' => $dir, 'txt' => ($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%'];
};
$cur  = $suma($desde, $hasta);
$prev = $suma($prevDesde, $prevHasta);

$nRes = static function (string $d1, string $d2) use ($pdo, $in): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM gb_reviews WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?");
    $st->execute([$d1, $d2 . ' 23:59:59']);
    return (int)$st->fetchColumn();
};
$resCur = $nRes($desde, $hasta);
$resPrev = $nRes($prevDesde, $prevHasta);

$metricKpis = [];
foreach ([['vistas', 'Vistas de la ficha', 'eye', 'indigo', $cur['v'], $prev['v']],
          ['clicks', 'Clics a la web', 'mouse-pointer-click', 'blue', $cur['c'], $prev['c']],
          ['llamadas', 'Llamadas', 'phone', 'emerald', $cur['l'], $prev['l']],
          ['rutas', 'Cómo llegar (rutas)', 'route', 'orange', $cur['r'], $prev['r']]] as [$k, $label, $icon, $color, $c0, $p0]) {
    $metricKpis[$k] = ['label' => $label, 'icon' => $icon, 'color' => $color,
                       'cur' => $c0, 'prev' => $p0, 'delta' => $deltaCalc($c0, $p0)];
}
$dRes = $deltaCalc($resCur, $resPrev);

// ── Resto de KPIs ────────────────────────────────────────────────────────────
$nFichas = count($scope);
$conex = [];
foreach ($pdo->query("SELECT c.estado, COUNT(DISTINCT c.id) n FROM gb_cuentas c
                       WHERE c.deleted_at IS NULL AND c.id IN (SELECT cuenta_id FROM gb_listings WHERE id IN ($in))
                       GROUP BY c.estado")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r0) {
    $conex[(string)$r0['estado']] = (int)$r0['n'];
}
$estadosCuenta = gb_estados_cuenta();
$conexChips = '';
foreach ($conex as $ek => $n0) {
    $ec = gb_color_classes($estadosCuenta[$ek]['color'] ?? 'slate');
    $conexChips .= '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border text-[10px] font-semibold mr-1 ' . $ec['badge'] . '">'
                 . $n0 . ' ' . s(strtolower($estadosCuenta[$ek]['label'] ?? $ek)) . '</span>';
}
if ($conexChips === '') $conexChips = '<span class="text-slate-400">sin conexiones</span>';

$kComp = (int)round((float)$pdo->query("SELECT COALESCE(AVG(completitud),0) FROM gb_listings WHERE id IN ($in)")->fetchColumn());

$mesIni = date('Y-m-01'); $mesFin = date('Y-m-t');
$st = $pdo->prepare("SELECT COUNT(*) FROM gb_posts WHERE listing_id IN ($in) AND estado = 'publicado' AND fecha_publicado BETWEEN ? AND ?");
$st->execute([$mesIni, $mesFin . ' 23:59:59']);
$kPostsMes = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT COUNT(*) FROM gb_fotos WHERE listing_id IN ($in) AND estado = 'subida' AND fecha_subida BETWEEN ? AND ?");
$st->execute([$mesIni, $mesFin . ' 23:59:59']);
$kFotosMes = (int)$st->fetchColumn();

$rowRes = $pdo->query("SELECT COALESCE(AVG(rating),0) r, COUNT(*) n FROM gb_reviews WHERE listing_id IN ($in)")->fetch(PDO::FETCH_ASSOC) ?: ['r' => 0, 'n' => 0];
$kRating = (float)$rowRes['r'];
$kResTotal = (int)$rowRes['n'];
$ddResp = gb_sql_datediff($pdo, 'fecha_respuesta', 'fecha');
$kTiempoResp = $pdo->query("SELECT AVG($ddResp) FROM gb_reviews WHERE listing_id IN ($in) AND respondida = 1 AND fecha_respuesta IS NOT NULL")->fetchColumn();
$kTiempoResp = $kTiempoResp === null || $kTiempoResp === false ? null : round((float)$kTiempoResp, 1);

$kTop3 = (int)$pdo->query("SELECT COUNT(*) FROM gb_keywords WHERE listing_id IN ($in) AND activo = 1 AND posicion IS NOT NULL AND posicion <= 3")->fetchColumn();

// ── Tarjetas de salud ────────────────────────────────────────────────────────
$hFichasBajas = (int)$pdo->query("SELECT COUNT(*) FROM gb_listings WHERE id IN ($in) AND completitud < 60")->fetchColumn();
$hSinResp = (int)$pdo->query("SELECT COUNT(*) FROM gb_reviews WHERE listing_id IN ($in) AND respondida = 0")->fetchColumn();
$st = $pdo->prepare("SELECT COUNT(*) FROM gb_cuentas WHERE deleted_at IS NULL AND metodo <> 'manual'
                        AND (estado = 'expirada' OR (token_expira IS NOT NULL AND token_expira < ?))");
$st->execute([date('Y-m-d H:i:s')]);
$hTokens = (int)$st->fetchColumn();
$hTareas = (int)$pdo->query("SELECT COUNT(*) FROM gb_tareas WHERE estado = 'pendiente'" . ($fListing ? ' AND listing_id IN (' . $in . ')' : ''))->fetchColumn();

// ── Series de las 3 gráficas (embebidas para el primer render) ───────────────
$st = $pdo->prepare("SELECT fecha, COALESCE(SUM(vistas),0) v, COALESCE(SUM(clicks_web),0) c,
                            COALESCE(SUM(llamadas),0) l, COALESCE(SUM(rutas),0) r
                       FROM gb_metricas WHERE listing_id IN ($in) AND fecha BETWEEN ? AND ?
                      GROUP BY fecha ORDER BY fecha");
$st->execute([$desde, $hasta]);
$porDia = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $porDia[$r['fecha']] = $r;
$cats = []; $sV = []; $sC = []; $sL = []; $sR = [];
for ($t = strtotime($desde), $finT = strtotime($hasta); $t <= $finT; $t += 86400) {
    $f0 = date('Y-m-d', $t);
    $cats[] = date('d/m', $t);
    $sV[] = (int)($porDia[$f0]['v'] ?? 0);
    $sC[] = (int)($porDia[$f0]['c'] ?? 0);
    $sL[] = (int)($porDia[$f0]['l'] ?? 0);
    $sR[] = (int)($porDia[$f0]['r'] ?? 0);
}

$st = $pdo->prepare("SELECT r.fecha, AVG(r.posicion) p
                       FROM gb_rankings r JOIN gb_keywords k ON k.id = r.keyword_id
                      WHERE k.listing_id IN ($in) AND r.posicion IS NOT NULL AND r.fecha BETWEEN ? AND ?
                      GROUP BY r.fecha ORDER BY r.fecha");
$st->execute([$desde, $hasta]);
$rkCats = []; $rkSerie = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rkCats[]  = date('d/m', strtotime((string)$r['fecha']));
    $rkSerie[] = round((float)$r['p'], 1);
}

$sqlComp = "SELECT l.id, l.nombre, COALESCE(SUM(m.vistas),0) v
              FROM gb_listings l
              LEFT JOIN gb_metricas m ON m.listing_id = l.id AND m.fecha BETWEEN ? AND ?
             WHERE l.deleted_at IS NULL" . ($fCliente ? ' AND l.cliente_id = ?' : '') . "
             GROUP BY l.id, l.nombre ORDER BY v DESC, l.nombre";
$st = $pdo->prepare($sqlComp);
$st->execute($fCliente ? [$desde, $hasta, $fCliente] : [$desde, $hasta]);
$cpCats = []; $cpSerie = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $cpCats[]  = (string)$r['nombre'];
    $cpSerie[] = (int)$r['v'];
}

$dashData = [
    'periodo' => ['desde' => $desde, 'hasta' => $hasta, 'dias' => $dias, 'label' => $periodoLabel],
    'kpis'    => array_merge(
        array_map(fn($m) => ['val' => gb_num($m['cur']), 'delta' => $m['delta']['txt'], 'dir' => $m['delta']['dir']], $metricKpis),
        ['resenas' => ['val' => gb_num($resCur), 'delta' => $dRes['txt'], 'dir' => $dRes['dir']]]
    ),
    'charts'  => [
        'interaccion' => ['categorias' => $cats, 'series' => [
            ['name' => 'Vistas', 'data' => $sV], ['name' => 'Clics web', 'data' => $sC],
            ['name' => 'Llamadas', 'data' => $sL], ['name' => 'Rutas', 'data' => $sR],
        ]],
        'ranking'     => ['categorias' => $rkCats, 'series' => [['name' => 'Posición media', 'data' => $rkSerie]]],
        'comparativa' => ['categorias' => $cpCats, 'series' => [['name' => 'Vistas del periodo', 'data' => $cpSerie]]],
    ],
];

// ── Resumen IA del periodo (oculto si IA off) ────────────────────────────────
$iaResumen = null;
if (gb_ai_disponible()) {
    $datosIa = [
        'Periodo analizado'    => gb_date_es($desde) . ' – ' . gb_date_es($hasta) . ' (' . $dias . ' días)',
        'Fichas incluidas'     => $nFichas,
        'Vistas'               => gb_num($cur['v']) . ' (' . $metricKpis['vistas']['delta']['txt'] . ' vs periodo anterior)',
        'Clics a la web'       => gb_num($cur['c']) . ' (' . $metricKpis['clicks']['delta']['txt'] . ' vs periodo anterior)',
        'Llamadas'             => gb_num($cur['l']) . ' (' . $metricKpis['llamadas']['delta']['txt'] . ' vs periodo anterior)',
        'Rutas solicitadas'    => gb_num($cur['r']) . ' (' . $metricKpis['rutas']['delta']['txt'] . ' vs periodo anterior)',
        'Reseñas nuevas'       => gb_num($resCur) . ' (' . $dRes['txt'] . ' vs periodo anterior)',
        'Rating medio'         => number_format($kRating, 1, ',', '.') . ' ★ sobre ' . gb_num($kResTotal) . ' reseñas',
        'Completitud media'    => $kComp . '%',
        'Keywords en top-3'    => $kTop3,
        'Reseñas sin responder'=> $hSinResp,
    ];
    $iaResumen = gb_ai_generate('seo',
        'Redacta un resumen ejecutivo breve (3-4 frases, español, sin listas) del rendimiento de las fichas de Google Business en el periodo, '
        . 'destacando los cambios porcentuales más relevantes frente al periodo anterior y una recomendación accionable. '
        . 'Estilo: «Este mes tu ficha recibió un 20% más de llamadas».',
        ['datos' => $datosIa, 'listing' => $fListing ? ($fichasAll[$fListing] ?? null) : null]);
    if (empty($iaResumen['ok'])) $iaResumen = null;
}

// ── Helpers de render locales ────────────────────────────────────────────────
$deltaHtml = static function (array $d, string $key): string {
    $cls = $d['dir'] === 'up' ? 'text-emerald-600' : ($d['dir'] === 'down' ? 'text-red-600' : 'text-slate-400');
    $arrow = $d['dir'] === 'up' ? '▲' : ($d['dir'] === 'down' ? '▼' : '＝');
    return '<span data-gb-kdelta="' . s($key) . '" class="text-[10.5px] font-semibold ' . $cls . '">'
         . $arrow . ' ' . s($d['txt']) . ' <span class="font-normal text-slate-400">vs anterior</span></span>';
};

$pills = [
    '1'      => 'Hoy',
    '7'      => '7 días',
    '30'     => '30 días',
    '365'    => 'Año',
    'custom' => 'Personalizado',
];
?>
<div data-module-root="google_bussines" id="gb-dash"
     data-cliente="<?= $fCliente ?>" data-listing="<?= $fListing ?>">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('layout-dashboard', 'Dashboard',
      'Rendimiento de tus fichas de Google Business Profile: interacción, reputación, SEO local y salud de las conexiones');
  ?>

  <!-- ── Filtros: periodo (fetch sin recargar) + cliente/ficha (recarga htmx) ─ -->
  <div class="flex flex-wrap items-center gap-2 mb-4">
    <div class="inline-flex items-center rounded-lg border border-slate-300 bg-surface p-0.5" id="gb-dash-pills">
      <?php foreach ($pills as $pk => $plabel): ?>
      <button type="button" data-gb-periodo="<?= s((string)$pk) ?>"
              class="px-2.5 py-1 rounded-md text-[12px] font-semibold transition-colors <?= $periodoKey === (string)$pk ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-100' ?>">
        <?= s($plabel) ?></button>
      <?php endforeach; ?>
    </div>
    <div id="gb-dash-custom" class="<?= $periodoKey === 'custom' ? '' : 'hidden' ?> inline-flex items-center gap-1.5">
      <input type="date" id="gb-dash-desde" value="<?= s($desde) ?>" class="rounded-lg border border-slate-300 px-2 py-1 text-[12px]">
      <span class="text-[11px] text-secondary">a</span>
      <input type="date" id="gb-dash-hasta" value="<?= s($hasta) ?>" class="rounded-lg border border-slate-300 px-2 py-1 text-[12px]">
      <button type="button" id="gb-dash-aplicar"
              class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[11.5px] font-semibold hover:bg-indigo-500">Aplicar</button>
    </div>

    <form id="gb-dash-filtros" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
          hx-trigger="change from:find select" class="flex flex-wrap items-center gap-2 ml-auto">
      <input type="hidden" name="view" value="gb_dashboard">
      <input type="hidden" name="periodo" id="gb-dash-periodo-h" value="<?= s($periodoKey) ?>">
      <input type="hidden" name="desde" id="gb-dash-desde-h" value="<?= $periodoKey === 'custom' ? s($desde) : '' ?>">
      <input type="hidden" name="hasta" id="gb-dash-hasta-h" value="<?= $periodoKey === 'custom' ? s($hasta) : '' ?>">
      <select name="cliente_id" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px] max-w-[190px]">
        <option value="">Cliente: todos</option>
        <?php foreach ($clientes as $cid => $cname): ?>
        <option value="<?= (int)$cid ?>" <?= $fCliente === (int)$cid ? 'selected' : '' ?>><?= s((string)$cname) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="listing_id" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px] max-w-[220px]">
        <option value="">Ficha: todas</option>
        <?php foreach ($fichasAll as $f): if ($fCliente && (int)$f['cliente_id'] !== $fCliente) continue; ?>
        <option value="<?= (int)$f['id'] ?>" <?= $fListing === (int)$f['id'] ? 'selected' : '' ?>><?= s((string)$f['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <p class="text-[11.5px] text-secondary mb-3 flex items-center gap-1.5">
    <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-indigo-500"></i>
    <span data-gb-plabel><?= s($periodoLabel) ?></span>
    <span class="text-slate-300">·</span> comparado con el periodo anterior de igual duración
  </p>

  <!-- ── KPIs de interacción del periodo (con delta, actualizables por JS) ─── -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
    <?php foreach ($metricKpis as $k => $m): $mc = gb_color_classes($m['color']); ?>
    <?php $metricKpiUrl = 'router.php?view=gb_dashboard&periodo=' . urlencode($periodoKey) . ($periodoKey === 'custom' ? '&desde=' . urlencode($desde) . '&hasta=' . urlencode($hasta) : '') . ($fCliente > 0 ? '&cliente_id=' . $fCliente : '') . ($fListing > 0 ? '&listing_id=' . $fListing : ''); ?>
    <a href="<?php echo s($metricKpiUrl); ?>" hx-get="<?php echo s($metricKpiUrl); ?>" hx-target="#main-content" hx-push-url="true" class="block bg-surface rounded-xl border border-slate-200 p-3.5 transition hover:border-indigo-300 hover:shadow-xs">
      <div class="flex items-start justify-between gap-1">
        <p class="text-[11px] text-secondary leading-tight"><?= s($m['label']) ?></p>
        <i data-lucide="<?= s($m['icon']) ?>" class="w-3.5 h-3.5 <?= $mc['text'] ?> shrink-0"></i>
      </div>
      <p class="text-xl font-bold <?= $mc['text'] ?> mt-0.5" data-gb-kval="<?= s($k) ?>"><?= gb_num($m['cur']) ?></p>
      <p class="mt-0.5"><?= $deltaHtml($m['delta'], $k) ?></p>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- ── KPIs de cartera / reputación / SEO ─────────────────────────────────── -->
  <?= gb_kpis([
      ['label' => 'Fichas en el ámbito', 'value' => gb_num($nFichas), 'color' => 'indigo', 'icon' => 'map-pin',
       'url' => 'router.php?view=gb_listings', 'sub' => $conexChips],
      ['label' => 'Completitud media', 'value' => $kComp . '%', 'color' => $kComp >= 80 ? 'emerald' : ($kComp >= 50 ? 'amber' : 'red'),
       'icon' => 'gauge', 'url' => 'router.php?view=gb_listings', 'sub' => 'de las fichas filtradas'],
      ['label' => 'Posts publicados (mes)', 'value' => gb_num($kPostsMes), 'color' => 'blue', 'icon' => 'megaphone',
       'url' => 'router.php?view=gb_posts', 'sub' => 'y ' . gb_num($kFotosMes) . ' fotos subidas en ' . date('m/Y')],
      ['label' => 'Rating medio', 'value' => number_format($kRating, 1, ',', '.') . ' ★', 'color' => 'amber', 'icon' => 'star',
       'url' => 'router.php?view=gb_reviews',
       'sub' => '<span data-gb-kval="resenas">' . gb_num($resCur) . '</span> reseñas del periodo · ' . $deltaHtml($dRes, 'resenas')],
      ['label' => 'T. medio de respuesta', 'value' => $kTiempoResp === null ? '—' : number_format($kTiempoResp, 1, ',', '.') . ' d',
       'color' => 'sky', 'icon' => 'timer', 'url' => 'router.php?view=gb_reviews&resp=0', 'sub' => 'de reseña a respuesta'],
      ['label' => 'Keywords en top-3', 'value' => gb_num($kTop3), 'color' => 'violet', 'icon' => 'trophy',
       'url' => 'router.php?view=gb_seo', 'sub' => 'posición local 1–3'],
  ]) ?>

  <?php if ($iaResumen !== null): ?>
  <!-- ── Resumen IA del periodo ─────────────────────────────────────────────── -->
  <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 mb-4">
    <div class="flex items-start gap-3">
      <span class="w-8 h-8 rounded-lg bg-indigo-100 border border-indigo-200 flex items-center justify-center shrink-0">
        <i data-lucide="sparkles" class="w-4 h-4 text-indigo-600"></i></span>
      <div class="min-w-0">
        <p class="text-[12px] font-bold text-indigo-800 mb-1">Resumen del periodo
          <span class="font-normal text-[10.5px] text-indigo-400">· IA (<?= s((string)$iaResumen['proveedor']) ?>)</span></p>
        <p class="text-[12.5px] text-slate-700 leading-relaxed whitespace-pre-line"><?= s((string)$iaResumen['texto']) ?></p>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Gráficas ───────────────────────────────────────────────────────────── -->
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-3 mb-4">
    <div class="xl:col-span-2 bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-primary mb-1 flex items-center gap-1.5">
        <i data-lucide="activity" class="w-3.5 h-3.5 text-indigo-500"></i>Interacción diaria del periodo</p>
      <div id="gb-chart-interaccion" style="min-height:250px"></div>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-primary mb-1 flex items-center gap-1.5">
        <i data-lucide="search" class="w-3.5 h-3.5 text-violet-500"></i>Ranking local medio (menos es mejor)</p>
      <div id="gb-chart-ranking" style="min-height:250px"></div>
      <?php if (!$rkSerie): ?><p class="text-[11px] text-secondary mt-1">Sin mediciones de posición en el periodo — añade keywords en SEO local.</p><?php endif; ?>
    </div>
  </div>
  <div class="bg-surface rounded-xl border border-slate-200 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-primary mb-1 flex items-center gap-1.5">
      <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-emerald-500"></i>Comparativa de vistas entre fichas (periodo)</p>
    <div id="gb-chart-comparativa" style="min-height:230px"></div>
  </div>

  <!-- ── Salud de la cartera (tarjetas clicables) ───────────────────────────── -->
  <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5">
    <i data-lucide="heart-pulse" class="w-3.5 h-3.5 text-rose-500"></i>Salud de la cartera</p>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $salud = [
        ['n' => $hFichasBajas, 'label' => 'Fichas con completitud < 60%', 'icon' => 'triangle-alert',
         'url' => 'router.php?view=gb_listings&comp=baja', 'accion' => 'Completar fichas'],
        ['n' => $hSinResp, 'label' => 'Reseñas sin responder', 'icon' => 'message-square-warning',
         'url' => 'router.php?view=gb_reviews&resp=0', 'accion' => 'Responder ahora'],
        ['n' => $hTokens, 'label' => 'Conexiones con token caducado', 'icon' => 'timer-off',
         'url' => 'router.php?view=gb_cuentas&estado=expirada', 'accion' => 'Reconectar cuentas'],
        ['n' => $hTareas, 'label' => 'Tareas manuales pendientes', 'icon' => 'list-checks',
         'url' => 'router.php?view=gb_tareas&estado=pendiente', 'accion' => 'Ver checklist'],
    ];
    foreach ($salud as $h0):
        $malo = $h0['n'] > 0; ?>
    <a href="<?= s($h0['url']) ?>" hx-get="<?= s($h0['url']) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="rounded-xl border p-3.5 transition-all hover:shadow-xs <?= $malo ? 'bg-amber-50/60 border-amber-200 hover:border-amber-400' : 'bg-surface border-slate-200 hover:border-emerald-300' ?>">
      <div class="flex items-start justify-between gap-1">
        <p class="text-[11px] <?= $malo ? 'text-amber-800' : 'text-secondary' ?> leading-tight"><?= s($h0['label']) ?></p>
        <i data-lucide="<?= s($h0['icon']) ?>" class="w-3.5 h-3.5 <?= $malo ? 'text-amber-600' : 'text-emerald-500' ?> shrink-0"></i>
      </div>
      <p class="text-xl font-bold <?= $malo ? 'text-amber-700' : 'text-emerald-600' ?> mt-0.5"><?= gb_num($h0['n']) ?></p>
      <p class="text-[10.5px] <?= $malo ? 'text-amber-600 font-semibold' : 'text-slate-400' ?> mt-0.5">
        <?= $malo ? s($h0['accion']) . ' →' : 'Todo en orden ✓' ?></p>
    </a>
    <?php endforeach; ?>
  </div>
</div>

<script data-fragment-script="gb-dashboard">
// Datos del render actual (redefinidos en cada carga/swap de la vista)
window.__gbDashData = <?= json_encode($dashData, JSON_UNESCAPED_UNICODE) ?>;

// Montaje de las 3 gráficas — redefinible: destruye instancias previas y las
// recrea sobre el DOM actual. El runtime carga Apache ECharts bajo demanda.
window.gbDashRender = function (d, tries) {
  if (!window.CRMECharts || typeof window.CRMECharts.render !== 'function') {
    if ((tries || 0) < 25) setTimeout(function () { window.gbDashRender(d, (tries || 0) + 1); }, 250);
    return;
  }
  window.__gbDashCharts = window.__gbDashCharts || {};
  var defs = {
    interaccion: { el: 'gb-chart-interaccion', cfg: {
      chart: { type: 'line', height: 250, toolbar: { show: false }, fontFamily: 'Inter, ui-sans-serif, sans-serif' },
      series: d.charts.interaccion.series,
      xaxis: { categories: d.charts.interaccion.categorias, tickAmount: 10, labels: { rotate: 0, style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '10px' } } },
      stroke: { curve: 'smooth', width: 2 },
      colors: ['#6366f1', '#3b82f6', '#10b981', '#f97316'],
      legend: { fontSize: '11px' }, dataLabels: { enabled: false },
      grid: { borderColor: '#e2e8f0', strokeDashArray: 3 }
    }},
    ranking: { el: 'gb-chart-ranking', cfg: {
      chart: { type: 'line', height: 250, toolbar: { show: false }, fontFamily: 'Inter, ui-sans-serif, sans-serif' },
      series: d.charts.ranking.series,
      xaxis: { categories: d.charts.ranking.categorias, tickAmount: 8, labels: { rotate: 0, style: { fontSize: '10px' } } },
      yaxis: { reversed: true, min: 1, forceNiceScale: true, labels: { style: { fontSize: '10px' }, formatter: function (v) { return v == null ? '' : Math.round(v * 10) / 10; } } },
      stroke: { curve: 'smooth', width: 2.5 },
      colors: ['#8b5cf6'], markers: { size: 0 },
      legend: { show: false }, dataLabels: { enabled: false },
      grid: { borderColor: '#e2e8f0', strokeDashArray: 3 },
      noData: { text: 'Sin mediciones en el periodo', style: { fontSize: '12px' } }
    }},
    comparativa: { el: 'gb-chart-comparativa', cfg: {
      chart: { type: 'bar', height: 230, toolbar: { show: false }, fontFamily: 'Inter, ui-sans-serif, sans-serif' },
      series: d.charts.comparativa.series,
      xaxis: { categories: d.charts.comparativa.categorias, labels: { rotate: -20, trim: true, style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '10px' } } },
      plotOptions: { bar: { borderRadius: 4, columnWidth: '45%', distributed: true } },
      colors: ['#6366f1', '#10b981', '#f59e0b', '#3b82f6', '#8b5cf6', '#f97316', '#14b8a6', '#ef4444'],
      legend: { show: false }, dataLabels: { enabled: false },
      grid: { borderColor: '#e2e8f0', strokeDashArray: 3 },
      noData: { text: 'Sin fichas en el ámbito', style: { fontSize: '12px' } }
    }}
  };
  Object.keys(defs).forEach(function (k) {
    var el = document.getElementById(defs[k].el);
    if (!el) return;
    window.CRMECharts.render(el, defs[k].cfg).then(function (instance) {
      if (instance) window.__gbDashCharts[k] = instance;
    });
  });
};
window.gbDashRender(window.__gbDashData);

// Actualiza KPIs + gráficas con la respuesta JSON de dash_data (sin recargar)
window.gbDashApply = function (d) {
  var label = document.querySelector('[data-gb-plabel]');
  if (label && d.periodo) label.textContent = d.periodo.label;
  Object.keys(d.kpis || {}).forEach(function (k) {
    var v = document.querySelector('[data-gb-kval="' + k + '"]');
    if (v) v.textContent = d.kpis[k].val;
    var dl = document.querySelector('[data-gb-kdelta="' + k + '"]');
    if (dl) {
      var dir = d.kpis[k].dir, arrow = dir === 'up' ? '▲' : (dir === 'down' ? '▼' : '＝');
      dl.className = 'text-[10.5px] font-semibold ' + (dir === 'up' ? 'text-emerald-600' : (dir === 'down' ? 'text-red-600' : 'text-slate-400'));
      dl.innerHTML = arrow + ' ' + d.kpis[k].delta + ' <span class="font-normal text-slate-400">vs anterior</span>';
    }
  });
  if (d.charts) window.gbDashRender(d);
};

(function () {
  if (window.__gbDashInit) return;
  window.__gbDashInit = true;

  function fetchPeriodo(periodo, desde, hasta) {
    var root = document.getElementById('gb-dash');
    if (!root) return;
    var url = 'router.php?view=gb_dashboard&action=dash_data&ajax=1&periodo=' + encodeURIComponent(periodo)
            + '&cliente_id=' + encodeURIComponent(root.getAttribute('data-cliente') || '')
            + '&listing_id=' + encodeURIComponent(root.getAttribute('data-listing') || '');
    if (periodo === 'custom') url += '&desde=' + encodeURIComponent(desde || '') + '&hasta=' + encodeURIComponent(hasta || '');
    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || j.ok === false) { gbToast((j && j.msg) || 'No se pudieron cargar los datos del periodo.', 'error'); return; }
        window.gbDashApply(j);
        // Mantener el periodo elegido si luego se cambia cliente/ficha (recarga htmx)
        var ph = document.getElementById('gb-dash-periodo-h');
        var dh = document.getElementById('gb-dash-desde-h');
        var hh = document.getElementById('gb-dash-hasta-h');
        if (ph) ph.value = periodo;
        if (dh) dh.value = periodo === 'custom' ? (desde || '') : '';
        if (hh) hh.value = periodo === 'custom' ? (hasta || '') : '';
      })
      .catch(function (e) { console.error('gb dash_data', e); gbToast('Error de red al cargar el periodo.', 'error'); });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-gb-periodo]') : null;
    if (btn) {
      var p = btn.getAttribute('data-gb-periodo');
      var pills = document.getElementById('gb-dash-pills');
      if (pills) pills.querySelectorAll('[data-gb-periodo]').forEach(function (b) {
        var on = b === btn;
        b.className = 'px-2.5 py-1 rounded-md text-[12px] font-semibold transition-colors ' + (on ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-100');
      });
      var custom = document.getElementById('gb-dash-custom');
      if (custom) custom.classList.toggle('hidden', p !== 'custom');
      if (p !== 'custom') fetchPeriodo(p);
      return;
    }
    if (e.target.closest && e.target.closest('#gb-dash-aplicar')) {
      var d1 = document.getElementById('gb-dash-desde');
      var d2 = document.getElementById('gb-dash-hasta');
      if (!d1 || !d2 || !d1.value || !d2.value) { gbToast('Indica las dos fechas del rango.', 'error'); return; }
      fetchPeriodo('custom', d1.value, d2.value);
    }
  });
})();
</script>
