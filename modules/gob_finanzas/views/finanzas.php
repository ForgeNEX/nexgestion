<?php
/**
 * NEX Obras · gob_finanzas · D4 Control financiero (gobf_finanzas).
 * Por obra: baseline (PEC contratado), coste real acumulado (gob_coste_real_obra),
 * desviación € y % (gob_desviacion_obra) con estado en presupuesto/en riesgo/
 * desviada, y umbral de alerta editable inline (gobf_fin_umbral_save). KPIs:
 * desviación media, obras en riesgo, obras desviadas y margen estimado.
 * Cada fila se expande (Alpine) con el desglose del coste por categoría, un
 * chart Apex planificado-vs-real y el simulador de escenarios (gobf_fin_simular:
 * % de inflación sobre el coste pendiente, sin persistir). Export gobf_fin_export.
 * Con ?partial=table se re-renderiza solo #go-fin-region (búsqueda en vivo).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

// La vista de desviaciones se apoya en el motor del módulo Obras (gobo_desviacion_obra,
// catálogo de estados). Sin gob_obras instalado, degradar con empty-state honesto.
if (!gob_module_active('gob_obras') || !is_file(__DIR__ . '/../../gob_obras/lib.php')) {
    echo '<div data-module-root="gob_finanzas">' . gob_page_header('trending-down', 'Control financiero', 'Desviaciones por obra')
       . '<div class="bg-surface rounded-xl border border-slate-200 p-8 text-center text-[13px] text-slate-500">'
       . 'Instala el módulo <b>NEX Obras · Obras y proyectos</b> para ver desviaciones de coste por obra. '
       . 'Certificaciones, facturas y tesorería siguen disponibles en sus pestañas.</div></div>';
    return;
}
require_once __DIR__ . '/../../gob_obras/lib.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$estadosDesv = [
    'ok'       => ['label' => 'En presupuesto', 'color' => 'emerald'],
    'riesgo'   => ['label' => 'En riesgo',      'color' => 'amber'],
    'desviada' => ['label' => 'Desviada',       'color' => 'red'],
];
// Etiqueta de solo-lectura para el badge de la fila cuando la obra aún no
// tiene coste real: NO es un estado filtrable (fest solo admite $estadosDesv).
$sinDatosBadge = ['sin_datos' => ['label' => 'Sin datos', 'color' => 'slate']];

// ── Filtros (la desviación se calcula en PHP: el filtro financiero también) ──
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobo_estados_obra()[$est])) {
    $where .= ' AND o.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado obra: ' . gobo_estados_obra()[$est]['label']];
}
$fest = (string)($_GET['fest'] ?? '');
if (isset($estadosDesv[$fest])) {
    $chips[] = ['k' => 'fest', 'label' => 'Financiero: ' . $estadosDesv[$fest]['label']];
}

$st = $pdo->prepare("SELECT o.* FROM gob_obras o WHERE $where ORDER BY o.numero");
$st->execute($params);
$obras = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Métricas por obra (baseline vs real, desglose, estado) ──────────────────
$filas = [];
foreach ($obras as $o) {
    $d   = gobo_desviacion_obra($pdo, $o);
    $cat = gobo_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    if ($fest !== '' && $d['estado'] !== $fest) continue;
    $filas[] = ['obra' => $o, 'd' => $d, 'cat' => $cat];
}

// ── KPIs sobre TODAS las obras con baseline (independientes de filtros) ─────
$kSumPct = 0.0; $kConBase = 0; $kRiesgo = 0; $kDesv = 0; $kMargen = 0.0;
foreach ($obras as $o) {
    $d = gobo_desviacion_obra($pdo, $o);
    if ($d['baseline'] > 0) {
        $kMargen += $d['baseline'] - $d['real'];
        // Las obras sin coste real aún no aportan una desviación real: cuentan
        // como -100% y sesgarían la media hacia "ahorro" sin serlo.
        if (!$d['sin_datos']) {
            $kConBase++;
            $kSumPct += $d['pct'];
        }
    }
    if ($d['estado'] === 'riesgo')   $kRiesgo++;
    if ($d['estado'] === 'desviada') $kDesv++;
}
$kMedia = $kConBase > 0 ? round($kSumPct / $kConBase, 2) : 0.0;

// ── Desglose de costes agregado por categoría (suma de todas las obras del
// filtro actual, no solo por obra individual — gobo_coste_real_obra ya trae
// por_categoria por obra; aquí se agrega) ───────────────────────────────────
$catAgg = ['materiales' => 0.0, 'mano_obra' => 0.0, 'subcontratas' => 0.0, 'otros' => 0.0];
$catAggTotal = 0.0;
foreach ($filas as $f) {
    foreach ($f['cat'] as $ck => $cv) { $catAgg[$ck] = ($catAgg[$ck] ?? 0) + $cv; }
    $catAggTotal += $f['d']['real'];
}
$catAggChart = [
    'chart' => ['type' => 'donut', 'height' => 230],
    'series' => array_values($catAgg),
    'labels' => array_map(fn($ck) => gob_categorias_coste()[$ck]['label'] ?? $ck, array_keys($catAgg)),
    'colors' => ['#6366f1', '#f59e0b', '#0ea5e9', '#94a3b8'],
    'legend' => ['position' => 'bottom'],
    'dataLabels' => ['enabled' => true],
];

// ── Proyección de flujo de caja (cobros/pagos futuros, 6 meses) ─────────────
// Cobros: facturas EMITIDAS pendientes de cobro, por mes de vencimiento (si no
// hay vencimiento, se asume cobro a 30 días de la fecha de factura).
// Pagos: facturas RECIBIDAS pendientes de pago (siempre disponibles en este
// módulo) + pedidos pendientes de gob_compras si está instalado (degrada sin él).
$cfMeses = []; $cfLabels = [];
$mesesEs = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
for ($i = 0; $i <= 5; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01') . " +$i months"));
    $cfMeses[$m] = ['cobros' => 0.0, 'pagos' => 0.0];
    $cfLabels[] = $mesesEs[(int)date('n', strtotime($m . '-01'))] . ' ' . date('y', strtotime($m . '-01'));
}
$cfAddCobro = function (string $fechaRef, float $importe) use (&$cfMeses) {
    $m = date('Y-m', strtotime($fechaRef));
    if (isset($cfMeses[$m])) $cfMeses[$m]['cobros'] += $importe;
};
$cfAddPago = function (string $fechaRef, float $importe) use (&$cfMeses) {
    $m = date('Y-m', strtotime($fechaRef));
    if (isset($cfMeses[$m])) $cfMeses[$m]['pagos'] += $importe;
};
foreach ($pdo->query("SELECT total, fecha, vencimiento FROM gob_facturas WHERE direccion='emitida' AND estado IN ('emitida','vencida')") as $r) {
    $fref = $r['vencimiento'] ?: date('Y-m-d', strtotime($r['fecha'] . ' +30 days'));
    $cfAddCobro($fref, (float)$r['total']);
}
foreach ($pdo->query("SELECT total, fecha, vencimiento FROM gob_facturas WHERE direccion='recibida' AND estado IN ('emitida','vencida')") as $r) {
    $fref = $r['vencimiento'] ?: date('Y-m-d', strtotime($r['fecha'] . ' +30 days'));
    $cfAddPago($fref, (float)$r['total']);
}
// Pedidos de gob_compras aún no facturados (una vez facturados, su coste ya
// vive en gob_facturas 'recibida' y se contaría dos veces si se sumara aquí):
// se proyecta el pago a 30 días de la fecha del pedido (no hay fecha de
// entrega prevista en el esquema de gob_pedidos).
$cfCompras = false;
if (gob_module_active('gob_compras') && gob_table_exists($pdo, 'gob_pedidos')) {
    $cfCompras = true;
    try {
        foreach ($pdo->query("SELECT importe, fecha FROM gob_pedidos WHERE estado IN ('borrador','enviado','recibido')") as $r) {
            $cfAddPago(date('Y-m-d', strtotime($r['fecha'] . ' +30 days')), (float)$r['importe']);
        }
    } catch (Throwable $e) {
        // Esquema de gob_pedidos distinto al esperado: degrada sin romper la proyección.
        $cfCompras = false;
    }
}
$cfChartCfg = [
    'chart' => ['type' => 'bar', 'height' => 250, 'toolbar' => ['show' => false]],
    'series' => [
        ['name' => 'Cobros previstos', 'data' => array_values(array_map(fn($x) => round($x['cobros'], 2), $cfMeses))],
        ['name' => 'Pagos previstos',  'data' => array_values(array_map(fn($x) => round($x['pagos'], 2), $cfMeses))],
    ],
    'xaxis' => ['categories' => $cfLabels],
    'colors' => ['#10b981', '#ef4444'],
    'plotOptions' => ['bar' => ['columnWidth' => '55%', 'borderRadius' => 3]],
    'dataLabels' => ['enabled' => false],
    'legend' => ['position' => 'top'],
];

ob_start(); ?>
<div id="go-fin-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobf-guide-kpis"><?= gob_kpis([
      ['label' => 'Desviación media', 'value' => gob_pct($kMedia, 1), 'color' => $kMedia > 0 ? 'orange' : 'emerald', 'icon' => 'trending-up', 'sub' => $kConBase . ' obras con coste real'],
      ['label' => 'Obras en riesgo', 'value' => $kRiesgo, 'color' => 'amber', 'icon' => 'triangle-alert', 'url' => $urlFn(['fest' => 'riesgo', 'p' => 1], ['q'])],
      ['label' => 'Obras desviadas', 'value' => $kDesv, 'color' => 'red', 'icon' => 'siren', 'url' => $urlFn(['fest' => 'desviada', 'p' => 1], ['q'])],
      ['label' => 'Margen estimado', 'value' => gob_money($kMargen), 'color' => $kMargen >= 0 ? 'emerald' : 'red', 'icon' => 'euro', 'sub' => 'Baseline − coste real acumulado'],
  ], '#go-fin-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-fin-region', 'router.php?view=gobf_finanzas') ?>

  <div id="gobf-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('') ?>
        <?= gob_th_plain('Obra') ?>
        <?= gob_th_plain('Estado') ?>
        <?= gob_th_plain('Baseline (PEC)', 'right') ?>
        <?= gob_th_plain('Coste real', 'right') ?>
        <?= gob_th_plain('Desviación €', 'right') ?>
        <?= gob_th_plain('Desviación %', 'right') ?>
        <?= gob_th_plain('Umbral %') ?>
        <?= gob_th_plain('Financiero') ?>
      </tr></thead>
      <?php if (!$filas): ?>
      <tbody><?= gob_empty(9, 'No hay obras que coincidan con los filtros.', 'hard-hat') ?></tbody>
      <?php endif; ?>
      <?php foreach ($filas as $f):
          $o = $f['obra']; $d = $f['d']; $cat = $f['cat'];
          $oid = (int)$o['id'];
          $detUrl = 'router.php?view=gobo_proyecto_detalle&id=' . $oid;
          // Chart planificado-vs-real: total + desglose real por categoría
          $chartCfg = [
              'chart' => ['type' => 'bar', 'height' => 230, 'toolbar' => ['show' => false]],
              'series' => [
                  ['name' => 'Planificado (baseline)', 'data' => [round($d['baseline'], 2), null, null, null, null]],
                  ['name' => 'Coste real', 'data' => [round($d['real'], 2), $cat['materiales'], $cat['mano_obra'], $cat['subcontratas'], $cat['otros']]],
              ],
              'xaxis' => ['categories' => ['Total', 'Materiales', 'Mano de obra', 'Subcontratas', 'Otros']],
              'colors' => ['#6366f1', $d['estado'] === 'ok' ? '#10b981' : ($d['estado'] === 'riesgo' ? '#f59e0b' : '#ef4444')],
              'plotOptions' => ['bar' => ['columnWidth' => '55%', 'borderRadius' => 3]],
              'dataLabels' => ['enabled' => false],
              'legend' => ['position' => 'top'],
          ];
      ?>
      <tbody x-data="{open:false}" class="border-b border-slate-100">
        <tr class="hover:bg-indigo-50/40">
          <td class="px-3 py-2 w-8">
            <button type="button" @click="open=!open" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Desglose y simulador">
              <span x-show="!open">＋</span><span x-show="open" x-cloak>－</span>
            </button>
          </td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline"><?= s($o['numero']) ?></a>
            <span class="block text-[11px] text-secondary"><?= s($o['nombre']) ?></span>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobo_estados_obra(), $o['estado']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= gob_money($d['baseline']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap"><?= gob_money($d['real']) ?></td>
          <?php if ($d['sin_datos']): ?>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap text-secondary" title="Aún no hay coste real imputado a esta obra">Sin datos</td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap text-secondary" title="Aún no hay coste real imputado a esta obra">Sin datos</td>
          <?php else: ?>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap font-semibold <?= $d['desviacion'] > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
            <?= ($d['desviacion'] > 0 ? '+' : '') . gob_money($d['desviacion']) ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap font-semibold <?= $d['pct'] > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
            <?= ($d['pct'] > 0 ? '+' : '') . gob_pct($d['pct'], 1) ?>
          </td>
          <?php endif; ?>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="inline-flex items-center gap-1">
              <input id="go-fin-umbral-<?= $oid ?>" value="<?= s(number_format((float)$o['umbral_desviacion_pct'], 1, ',', '')) ?>" inputmode="decimal"
                     class="w-14 px-1.5 py-1 rounded-lg border border-slate-300 text-[12px] text-right" title="Umbral de alerta (%)">
              <button type="button" onclick="goFin.umbral(<?= $oid ?>)" title="Guardar umbral"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="check" class="w-3.5 h-3.5"></i></button>
            </span>
          </td>
          <td class="px-3 py-2"><?= $d['sin_datos'] ? gob_badge($sinDatosBadge, 'sin_datos') : gob_badge($estadosDesv, $d['estado']) ?></td>
        </tr>
        <tr x-show="open" x-cloak class="bg-slate-50/70">
          <td></td>
          <td colspan="8" class="px-3 py-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
              <!-- Desglose por categoría (libro mayor gob_costes) -->
              <div class="bg-white rounded-xl border border-slate-200 p-3.5">
                <p class="text-[11.5px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="list" class="w-3.5 h-3.5 text-indigo-500"></i>Coste real por categoría</p>
                <table class="w-full text-[12px]">
                  <tbody>
                    <?php foreach (gob_categorias_coste() as $ck => $cv): ?>
                    <tr class="border-b border-slate-100">
                      <td class="py-1.5"><?= gob_badge(gob_categorias_coste(), $ck) ?></td>
                      <td class="py-1.5 text-right tabular-nums font-medium"><?= gob_money($cat[$ck]) ?></td>
                      <td class="py-1.5 text-right text-secondary text-[11px] w-14"><?= $d['real'] > 0 ? gob_pct($cat[$ck] / $d['real'] * 100, 0) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr><td class="py-1.5 font-bold">Total</td><td class="py-1.5 text-right tabular-nums font-bold"><?= gob_money($d['real']) ?></td><td></td></tr>
                  </tbody>
                </table>
              </div>
              <!-- Chart planificado vs real -->
              <div class="bg-white rounded-xl border border-slate-200 p-3.5">
                <p class="text-[11.5px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-500"></i>Planificado vs real</p>
                <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:230px"></div>
              </div>
              <!-- Simulador de escenarios -->
              <div class="bg-white rounded-xl border border-slate-200 p-3.5">
                <p class="text-[11.5px] font-semibold text-slate-600 mb-1 flex items-center gap-1.5"><i data-lucide="flask-conical" class="w-3.5 h-3.5 text-indigo-500"></i>Simulador de escenarios</p>
                <p class="text-[11px] text-secondary mb-2">Aplica un % de inflación sobre el coste pendiente estimado (<?= gob_money(max(0, $d['baseline'] - $d['real'])) ?>). No persiste nada.</p>
                <div class="flex items-center gap-2 mb-2">
                  <input id="go-fin-infl-<?= $oid ?>" value="5" inputmode="decimal" class="w-16 px-2 py-1.5 rounded-lg border border-slate-300 text-[12.5px] text-right">
                  <span class="text-[12px] text-secondary">% inflación</span>
                  <button type="button" onclick="goFin.simular(<?= $oid ?>)"
                          class="px-2.5 py-1.5 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700">Simular</button>
                </div>
                <div id="go-fin-sim-<?= $oid ?>" class="text-[12px] text-secondary">Resultado de la simulación aquí.</div>
              </div>
            </div>
          </td>
        </tr>
      </tbody>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_finanzas" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('euro', 'Control financiero', 'Baseline vs coste real por obra, desviación, umbrales y escenarios',
        '<button type="button" id="gobf-guide-comprobar" onclick="goFin.comprobarDesviaciones()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 text-amber-800 text-[12.5px] font-semibold hover:bg-amber-100"><i data-lucide="siren" class="w-3.5 h-3.5"></i>Comprobar desviaciones</button>'
        . '<span id="gobf-guide-certificaciones">' . gob_btn('router.php?view=gobf_certificaciones', 'file-check', 'Certificaciones', 'secondary') . '</span>'
        . '<span id="gobf-guide-tesoreria">' . gob_btn('router.php?view=gobf_tesoreria', 'wallet', 'Tesorería', 'secondary') . '</span>'
        . '<span id="gobf-guide-export">' . gob_export_menu('router.php?view=gobf_finanzas&action=gobf_fin_export', ['q' => $q, 'est' => $est]) . '</span>'
        . gobf_guide_button('finanzas')) ?>
  <div id="gobf-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_finanzas') ?></div>

  <!-- Proyección de flujo de caja (6 meses) + desglose de coste agregado por categoría -->
  <div id="gobf-guide-flujo" class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="line-chart" class="w-3.5 h-3.5 text-indigo-500"></i>Proyección de flujo de caja (próximos 6 meses)</p>
      <p class="text-[11px] text-secondary mb-2">Cobros: facturas emitidas pendientes por vencimiento. Pagos: facturas recibidas pendientes<?= $cfCompras ? ' + pedidos de compras aún no facturados (a 30 días)' : '' ?>.<?= gob_module_active('gob_compras') ? '' : ' Instala <b>NEX Obras · Compras</b> para incluir pedidos pendientes.' ?></p>
      <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfChartCfg)) ?>" style="min-height:250px"></div>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="pie-chart" class="w-3.5 h-3.5 text-indigo-500"></i>Coste real por categoría (todas las obras del filtro)</p>
      <?php if ($catAggTotal > 0): ?>
      <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($catAggChart)) ?>" style="min-height:230px"></div>
      <?php else: ?>
      <p class="text-[12px] text-secondary text-center py-8">Sin coste real imputado todavía.</p>
      <?php endif; ?>
    </div>
  </div>

  <form id="gobf-guide-filtros" hx-get="router.php?view=gobf_finanzas" hx-target="#go-fin-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº u obra…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados de obra</option>
      <?php foreach (gobo_estados_obra() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="fest" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todo estado financiero</option>
      <?php foreach ($estadosDesv as $k => $v): ?><option value="<?= s($k) ?>" <?= $fest === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal: informe de desviaciones (bajo demanda) -->
  <div id="go-fin-desv-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-[15px] font-bold text-slate-900 flex items-center gap-2"><i data-lucide="siren" class="w-4 h-4 text-amber-500"></i>Informe de desviaciones</h3>
          <button type="button" onclick="goFin.closeDesv()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div id="go-fin-desv-body" class="text-[12.5px] text-secondary">Cargando…</div>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobf-guide-steps-finanzas">
window.gobfGuideSteps = window.gobfGuideSteps || {};
window.gobfGuideSteps.finanzas = [
  { sel: null, title: 'Control financiero', text: 'Compara para cada obra el «baseline» (el PEC contratado) contra el coste real acumulado en el libro de costes, con un umbral de alerta configurable por obra. Desde aquí también accedes a Certificaciones y Tesorería.' },
  { sel: '#gobf-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Desviación media (solo de obras con coste real, para no sesgar con obras que aún no han gastado nada), obras en riesgo, obras desviadas y el margen estimado (baseline menos coste real). Haz clic en «En riesgo» o «Desviadas» para filtrar la tabla.' },
  { sel: '#gobf-guide-flujo', title: 'Proyección de flujo de caja', text: 'A la izquierda, cobros previstos (facturas emitidas pendientes) frente a pagos previstos (facturas recibidas y, si tienes el módulo de Compras, pedidos aún no facturados), a 6 meses vista. A la derecha, el coste real agregado por categoría de todas las obras del filtro actual.' },
  { sel: '#gobf-guide-filtros', title: 'Buscador y filtros', text: 'Filtra por número/nombre de obra, por estado de la obra o por su estado financiero (en presupuesto, en riesgo o desviada).' },
  { sel: '#gobf-guide-tabla', title: 'Tabla de desviaciones por obra', text: 'Cada fila compara el baseline contratado contra el coste real y su desviación en € y en %. El botón «＋» de la izquierda despliega el desglose de coste por categoría, un gráfico planificado-vs-real y un simulador de escenarios (aplica un % de inflación sobre el coste pendiente, sin guardar nada).' },
  { sel: '#go-fin-region [id^="go-fin-umbral-"]', title: 'Umbral de desviación', text: 'Cada obra tiene su propio umbral de alerta (%): por debajo de la mitad va «En presupuesto», hasta el umbral pasa a «En riesgo» y al superarlo, «Desviada». Edítalo aquí mismo y pulsa el check para guardarlo.' },
  { sel: '#gobf-guide-comprobar', title: 'Comprobar desviaciones', text: 'Genera al vuelo un informe con todas las obras que superan su umbral configurado, con el importe y el porcentaje de desviación de cada una.' },
  { sel: '#gobf-guide-certificaciones', title: 'Certificaciones', text: 'Certificaciones de avance de obra por fase o hito, con doble aprobación y facturación parcial en un clic.' },
  { sel: '#gobf-guide-tesoreria', title: 'Tesorería', text: 'Cobros y pagos previstos/realizados, avales y fianzas, y conciliación bancaria manual con extractos CSV.' },
  { sel: '#gobf-guide-export', title: 'Exportar', text: 'Descarga la tabla de desviaciones (con los filtros aplicados) en Excel o PDF.' },
  { sel: '#gobf-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Control financiero: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gobf_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-finanzas">
(function () {
  if (window.__goFinInit) return; window.__goFinInit = true;
  var URL = 'router.php?view=gobf_finanzas';
  window.goFin = {
    comprobarDesviaciones: function () {
      var modal = document.getElementById('go-fin-desv-modal');
      var body = document.getElementById('go-fin-desv-body');
      body.innerHTML = '<span class="text-secondary">Calculando…</span>';
      modal.classList.remove('hidden'); if (window.lucide) lucide.createIcons();
      fetch(URL + '&action=gobf_fin_desviaciones&ajax=1', { method: 'POST', body: new FormData(), headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || j.ok === false) { body.innerHTML = '<span class="text-red-600">' + ((j && j.msg) || 'Error al generar el informe.') + '</span>'; return; }
          if (!j.total) { body.innerHTML = '<p class="text-emerald-600 font-medium">Ninguna obra supera su umbral de desviación. Generado ' + j.generado + '.</p>'; return; }
          var estColor = { riesgo: 'text-amber-600', desviada: 'text-red-600' };
          var rows = j.items.map(function (it) {
            return '<tr class="border-b border-slate-100"><td class="py-1.5 pr-2 font-medium">' + it.numero + '<span class="block text-[10.5px] text-secondary font-normal">' + it.nombre + '</span></td>'
              + '<td class="py-1.5 pr-2 text-right tabular-nums">' + it.baseline_fmt + '</td>'
              + '<td class="py-1.5 pr-2 text-right tabular-nums">' + it.real_fmt + '</td>'
              + '<td class="py-1.5 pr-2 text-right tabular-nums font-semibold ' + (estColor[it.estado] || '') + '">' + it.desviacion_fmt + ' (' + it.pct_fmt + ')</td>'
              + '<td class="py-1.5 text-right"><span class="' + (estColor[it.estado] || '') + ' font-semibold">' + it.estado_label + '</span></td></tr>';
          }).join('');
          body.innerHTML = '<p class="mb-2">Generado ' + j.generado + ' · umbral global ' + j.umbral_global + '% · <strong>' + j.total + '</strong> obra(s) fuera de rango · desviación agregada <strong class="text-red-600">' + j.total_desviacion_fmt + '</strong></p>'
            + '<div class="overflow-x-auto"><table class="w-full text-[12px]"><thead><tr class="text-secondary text-left border-b border-slate-200">'
            + '<th class="py-1.5">Obra</th><th class="py-1.5 text-right">Baseline</th><th class="py-1.5 text-right">Real</th><th class="py-1.5 text-right">Desviación</th><th class="py-1.5 text-right">Estado</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
        })
        .catch(function () { body.innerHTML = '<span class="text-red-600">Error de red.</span>'; });
    },
    closeDesv: function () { document.getElementById('go-fin-desv-modal').classList.add('hidden'); },
    umbral: function (id) {
      var inp = document.getElementById('go-fin-umbral-' + id);
      if (!inp) return;
      gobPost(URL + '&action=gobf_fin_umbral_save', { id: id, umbral: inp.value }, function (j) {
        if (j && j.ok) gobReload('#go-fin-region');
      });
    },
    simular: function (id) {
      var inp = document.getElementById('go-fin-infl-' + id);
      var box = document.getElementById('go-fin-sim-' + id);
      if (!inp || !box) return;
      box.innerHTML = '<span class="text-secondary">Calculando…</span>';
      // fetch JSON puro (Accept: application/json → el router emite el array como JSON)
      var fd = new FormData(); fd.append('obra_id', id); fd.append('inflacion', inp.value);
      fetch(URL + '&action=gobf_fin_simular&ajax=1', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || j.ok === false) { box.innerHTML = '<span class="text-red-600">' + ((j && j.error) || 'Error en la simulación.') + '</span>'; return; }
          var estados = { ok: ['En presupuesto', 'text-emerald-600'], riesgo: ['En riesgo', 'text-amber-600'], desviada: ['Desviada', 'text-red-600'] };
          var e = estados[j.estado] || [j.estado, 'text-slate-600'];
          box.innerHTML =
            '<div class="space-y-1">' +
            '<p>Coste pendiente: <strong>' + j.pendiente_fmt + '</strong></p>' +
            '<p>Coste final proyectado (+' + j.inflacion + '%): <strong>' + j.proyeccion_fmt + '</strong></p>' +
            '<p>Desviación proyectada: <strong class="' + (j.desviacion > 0 ? 'text-red-600' : 'text-emerald-600') + '">' + j.desviacion_fmt + ' (' + j.pct_fmt + ')</strong></p>' +
            '<p>Estado proyectado: <strong class="' + e[1] + '">' + e[0] + '</strong></p>' +
            '</div>';
        })
        .catch(function () { box.innerHTML = '<span class="text-red-600">Error de red.</span>'; });
    }
  };
})();
</script>
