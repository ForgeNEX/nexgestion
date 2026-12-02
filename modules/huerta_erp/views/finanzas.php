<?php
/**
 * Grupo Huerta · D4 Control financiero (hue_finanzas).
 * Por obra: baseline (PEC contratado), coste real acumulado (hue_coste_real_obra),
 * desviación € y % (hue_desviacion_obra) con estado en presupuesto/en riesgo/
 * desviada, y umbral de alerta editable inline (fin_umbral_save). KPIs:
 * desviación media, obras en riesgo, obras desviadas y margen estimado.
 * Cada fila se expande (Alpine) con el desglose del coste por categoría, un
 * chart Apex planificado-vs-real y el simulador de escenarios (fin_simular:
 * % de inflación sobre el coste pendiente, sin persistir). Export fin_export.
 * Con ?partial=table se re-renderiza solo #hue-fin-region (búsqueda en vivo).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$estadosDesv = [
    'ok'       => ['label' => 'En presupuesto', 'color' => 'emerald'],
    'riesgo'   => ['label' => 'En riesgo',      'color' => 'amber'],
    'desviada' => ['label' => 'Desviada',       'color' => 'red'],
];

// ── Filtros (la desviación se calcula en PHP: el filtro financiero también) ──
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_obra()[$est])) {
    $where .= ' AND o.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado obra: ' . hue_estados_obra()[$est]['label']];
}
$fest = (string)($_GET['fest'] ?? '');
if (isset($estadosDesv[$fest])) {
    $chips[] = ['k' => 'fest', 'label' => 'Financiero: ' . $estadosDesv[$fest]['label']];
}

$st = $pdo->prepare("SELECT o.* FROM hue_obras o WHERE $where ORDER BY o.numero");
$st->execute($params);
$obras = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Métricas por obra (baseline vs real, desglose, estado) ──────────────────
$filas = [];
foreach ($obras as $o) {
    $d   = hue_desviacion_obra($pdo, $o);
    $cat = hue_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    if ($fest !== '' && $d['estado'] !== $fest) continue;
    $filas[] = ['obra' => $o, 'd' => $d, 'cat' => $cat];
}

// ── KPIs sobre TODAS las obras con baseline (independientes de filtros) ─────
$kSumPct = 0.0; $kConBase = 0; $kRiesgo = 0; $kDesv = 0; $kMargen = 0.0;
foreach ($obras as $o) {
    $d = hue_desviacion_obra($pdo, $o);
    if ($d['baseline'] > 0) {
        $kConBase++;
        $kSumPct += $d['pct'];
        $kMargen += $d['baseline'] - $d['real'];
    }
    if ($d['estado'] === 'riesgo')   $kRiesgo++;
    if ($d['estado'] === 'desviada') $kDesv++;
}
$kMedia = $kConBase > 0 ? round($kSumPct / $kConBase, 2) : 0.0;

ob_start(); ?>
<div id="hue-fin-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Desviación media', 'value' => hue_pct($kMedia, 1), 'color' => $kMedia > 0 ? 'orange' : 'emerald', 'icon' => 'trending-up', 'sub' => $kConBase . ' obras con baseline'],
      ['label' => 'Obras en riesgo', 'value' => $kRiesgo, 'color' => 'amber', 'icon' => 'triangle-alert', 'url' => $urlFn(['fest' => 'riesgo', 'p' => 1], ['q'])],
      ['label' => 'Obras desviadas', 'value' => $kDesv, 'color' => 'red', 'icon' => 'siren', 'url' => $urlFn(['fest' => 'desviada', 'p' => 1], ['q'])],
      ['label' => 'Margen estimado', 'value' => hue_money($kMargen), 'color' => $kMargen >= 0 ? 'emerald' : 'red', 'icon' => 'euro', 'sub' => 'Baseline − coste real acumulado'],
  ], '#hue-fin-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-fin-region', 'router.php?view=hue_finanzas') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= hue_th_plain('') ?>
        <?= hue_th_plain('Obra') ?>
        <?= hue_th_plain('Estado') ?>
        <?= hue_th_plain('Baseline (PEC)', 'right') ?>
        <?= hue_th_plain('Coste real', 'right') ?>
        <?= hue_th_plain('Desviación €', 'right') ?>
        <?= hue_th_plain('Desviación %', 'right') ?>
        <?= hue_th_plain('Umbral %') ?>
        <?= hue_th_plain('Financiero') ?>
      </tr></thead>
      <?php if (!$filas): ?>
      <tbody><?= hue_empty(9, 'No hay obras que coincidan con los filtros.', 'hard-hat') ?></tbody>
      <?php endif; ?>
      <?php foreach ($filas as $f):
          $o = $f['obra']; $d = $f['d']; $cat = $f['cat'];
          $oid = (int)$o['id'];
          $detUrl = 'router.php?view=hue_proyecto_detalle&id=' . $oid;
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
          <td class="px-3 py-2"><?= hue_badge(hue_estados_obra(), $o['estado']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= hue_money($d['baseline']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap"><?= hue_money($d['real']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap font-semibold <?= $d['desviacion'] > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
            <?= ($d['desviacion'] > 0 ? '+' : '') . hue_money($d['desviacion']) ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap font-semibold <?= $d['pct'] > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
            <?= ($d['pct'] > 0 ? '+' : '') . hue_pct($d['pct'], 1) ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="inline-flex items-center gap-1">
              <input id="hue-fin-umbral-<?= $oid ?>" value="<?= s(number_format((float)$o['umbral_desviacion_pct'], 1, ',', '')) ?>" inputmode="decimal"
                     class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-14 text-right" title="Umbral de alerta (%)">
              <button type="button" onclick="hueFin.umbral(<?= $oid ?>)" title="Guardar umbral"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="check" class="w-3.5 h-3.5"></i></button>
            </span>
          </td>
          <td class="px-3 py-2"><?= hue_badge($estadosDesv, $d['estado']) ?></td>
        </tr>
        <tr x-show="open" x-cloak class="bg-slate-50/70">
          <td></td>
          <td colspan="8" class="px-3 py-4">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
              <!-- Desglose por categoría (libro mayor hue_costes) -->
              <div class="bg-white rounded-xl border border-slate-200 p-3.5">
                <p class="text-[11.5px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="list" class="w-3.5 h-3.5 text-indigo-500"></i>Coste real por categoría</p>
                <table class="w-full text-[12px]">
                  <tbody>
                    <?php foreach (hue_categorias_coste() as $ck => $cv): ?>
                    <tr class="border-b border-slate-100">
                      <td class="py-1.5"><?= hue_badge(hue_categorias_coste(), $ck) ?></td>
                      <td class="py-1.5 text-right tabular-nums font-medium"><?= hue_money($cat[$ck]) ?></td>
                      <td class="py-1.5 text-right text-secondary text-[11px] w-14"><?= $d['real'] > 0 ? hue_pct($cat[$ck] / $d['real'] * 100, 0) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr><td class="py-1.5 font-bold">Total</td><td class="py-1.5 text-right tabular-nums font-bold"><?= hue_money($d['real']) ?></td><td></td></tr>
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
                <p class="text-[11px] text-secondary mb-2">Aplica un % de inflación sobre el coste pendiente estimado (<?= hue_money(max(0, $d['baseline'] - $d['real'])) ?>). No persiste nada.</p>
                <div class="flex items-center gap-2 mb-2">
                  <input id="hue-fin-infl-<?= $oid ?>" value="5" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-16 text-right">
                  <span class="text-[12px] text-secondary">% inflación</span>
                  <button type="button" onclick="hueFin.simular(<?= $oid ?>)"
                          class="<?= s(ui_button_classes('primary', 'sm')) ?>">Simular</button>
                </div>
                <div id="hue-fin-sim-<?= $oid ?>" class="text-[12px] text-secondary">Resultado de la simulación aquí.</div>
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
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('euro', 'Control financiero', 'Baseline vs coste real por obra, desviación, umbrales y escenarios',
        hue_btn('router.php?view=hue_certificaciones', 'file-check', 'Certificaciones', 'secondary')
        . hue_btn('router.php?view=hue_tesoreria', 'wallet', 'Tesorería', 'secondary')
        . hue_export_menu('router.php?view=hue_finanzas&action=fin_export', ['q' => $q, 'est' => $est])) ?>

  <form hx-get="router.php?view=hue_finanzas" hx-target="#hue-fin-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº u obra…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados de obra</option>
      <?php foreach (hue_estados_obra() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="fest" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todo estado financiero</option>
      <?php foreach ($estadosDesv as $k => $v): ?><option value="<?= s($k) ?>" <?= $fest === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-finanzas">
(function () {
  if (window.__goFinInit) return; window.__goFinInit = true;
  var URL = 'router.php?view=hue_finanzas';
  window.hueFin = {
    umbral: function (id) {
      var inp = document.getElementById('hue-fin-umbral-' + id);
      if (!inp) return;
      huePost(URL + '&action=fin_umbral_save', { id: id, umbral: inp.value }, function (j) {
        if (j && j.ok) hueReload('#hue-fin-region');
      });
    },
    simular: function (id) {
      var inp = document.getElementById('hue-fin-infl-' + id);
      var box = document.getElementById('hue-fin-sim-' + id);
      if (!inp || !box) return;
      box.innerHTML = '<span class="text-secondary">Calculando…</span>';
      // fetch JSON puro (Accept: application/json → el router emite el array como JSON)
      var fd = new FormData(); fd.append('obra_id', id); fd.append('inflacion', inp.value);
      fetch(URL + '&action=fin_simular&ajax=1', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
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
