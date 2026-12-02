<?php
/**
 * Grupo Huerta ERP · Contabilidad de gestión (hue_contabilidad).
 *
 * Cuenta de resultados por mes (12 meses + acumulado) con INGRESOS (producción
 * de fibra por operadora, reformas y averías, certificaciones de obra), GASTOS
 * (personal, vehículos, compras, material consumido, gastos generales),
 * RESULTADO y margen %; gráfico de ingresos/gastos/resultado; libro de gastos
 * generales propios (hue_gastos_generales) con alta/edición/borrado; enlaces a
 * Facturación del CORE (no se duplica), Cobros y Rentabilidad; export XLSX.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/hue_flujo.php';
hue_require('ver');
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];

$hoy = tec_today();
$anioActual = (int) substr($hoy, 0, 4);
$anio = (int) ($_GET['anio'] ?? $anioActual);
if ($anio < 2000 || $anio > $anioActual) {
    $anio = $anioActual;
}
$gestiona = tec_puede('hue_contabilidad.gestionar');
$c = hue_conta_anual($pdo, $anio);
$mn = hue_conta_meses_nombre();
$cats = hue_gg_categorias();
$mesActual = $c['mes_actual'];
$facturacionUrl = hue_facturacion_core_url($pdo);

// Mes de referencia para los KPI: el actual si es este año; si no, diciembre.
$mesRef = $anio === $anioActual ? $mesActual : $anio . '-12';
$eur0 = static fn(int|float $cents): string => number_format(((float) $cents) / 100, 0, ',', '.') . ' €';
$celda = static function (int $cents, bool $futuro) : string {
    if ($futuro && $cents === 0) {
        return '<span class="hue-cb-dim">·</span>';
    }
    if ($cents === 0) {
        return '<span class="hue-cb-dim">0</span>';
    }
    return number_format($cents / 100, 0, ',', '.');
};
$pct = static fn(?float $p): string => $p === null ? '—' : number_format($p, 1, ',', '.') . ' %';
$tono = static fn(int|float|null $v): string => $v === null || $v == 0 ? '' : ($v < 0 ? 'is-neg' : 'is-pos');

// ── Libro de gastos generales (filtros) ─────────────────────────────────────
$gmes = (string) ($_GET['gmes'] ?? '');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $gmes) || substr($gmes, 0, 4) !== (string) $anio) {
    $gmes = '';
}
$gcat = (string) ($_GET['gcat'] ?? '');
if (!array_key_exists($gcat, $cats)) {
    $gcat = '';
}
$gastos = [];
$ggOk = true;
try {
    $w = 'fecha BETWEEN ? AND ?';
    $p = $gmes !== '' ? [$gmes . '-01', $gmes . '-31'] : [$anio . '-01-01', $anio . '-12-31'];
    if ($gcat !== '') {
        $w .= ' AND categoria = ?';
        $p[] = $gcat;
    }
    $st = $pdo->prepare("SELECT * FROM hue_gastos_generales WHERE $w ORDER BY fecha DESC, id DESC LIMIT 500");
    $st->execute($p);
    $gastos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $ggOk = false;
}
$ggBase = array_sum(array_map(static fn($r) => (int) $r['base_cents'], $gastos));
$ggTotal = array_sum(array_map(static fn($r) => (int) $r['total_cents'], $gastos));
$ggPend = array_sum(array_map(static fn($r) => (int) $r['pagado'] ? 0 : (int) $r['total_cents'], $gastos));

$urlVista = static fn(array $q = []): string => tec_url('hue_contabilidad', array_merge(['anio' => $anio, 'gmes' => $gmes, 'gcat' => $gcat], $q));
$exportUrl = tec_action_url('hue_contabilidad', 'contabilidad_export', ['anio' => $anio]);
$exportGgUrl = tec_action_url('hue_contabilidad', 'contabilidad_export', ['anio' => $anio, 'hoja' => 'gastos']);

// ── Gráfico ─────────────────────────────────────────────────────────────────
$cat = [];
$sI = $sG = $sR = [];
foreach ($c['meses'] as $i => $m) {
    $cat[] = $mn[$i + 1];
    $fut = $m > $mesActual || ($c['inicio'] !== null && $m < $c['inicio'] && $c['tot_gastos'][$m] === 0);
    $sI[] = $fut ? null : round($c['tot_ingresos'][$m] / 100);
    $sG[] = $fut ? null : round($c['tot_gastos'][$m] / 100);
    $sR[] = $fut ? null : round($c['resultado'][$m] / 100);
}
$chart = [
    'chart' => ['type' => 'bar', 'height' => 300],
    'series' => [
        ['name' => 'Ingresos', 'type' => 'bar', 'data' => $sI],
        ['name' => 'Gastos', 'type' => 'bar', 'data' => $sG],
        ['name' => 'Resultado', 'type' => 'line', 'data' => $sR],
    ],
    'xaxis' => ['categories' => $cat],
    'colors' => ['#0284c7', '#dc2626', '#1e3a8a'],
    'yaxis' => ['title' => ['text' => '€']],
];

// ── Cabecera ────────────────────────────────────────────────────────────────
$acciones = '<div class="flex flex-wrap items-center gap-2">'
    . '<div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1">'
    . '<a ' . tec_nav_attrs($urlVista(['anio' => $anio - 1, 'gmes' => null])) . ' class="' . s(tec_btn('ghost', 'sm', true)) . '" title="Año anterior" aria-label="Año anterior">‹</a>'
    . '<span class="px-2 text-sm font-bold" style="font-variant-numeric:tabular-nums">' . $anio . '</span>'
    . ($anio < $anioActual ? '<a ' . tec_nav_attrs($urlVista(['anio' => $anio + 1, 'gmes' => null])) . ' class="' . s(tec_btn('ghost', 'sm', true)) . '" title="Año siguiente" aria-label="Año siguiente">›</a>' : '<span class="' . s(tec_btn('ghost', 'sm', true)) . '" style="opacity:.3" aria-hidden="true">›</span>')
    . '</div>'
    . '<a href="' . s($exportUrl) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(tec_btn('secondary', 'sm')) . '">' . hue_fl_icon('download', 'hue-fl-ico hue-fl-ico--sm') . 'Exportar Excel</a>'
    . ($gestiona && $ggOk ? '<button type="button" class="' . s(tec_btn('primary', 'sm')) . '" data-hue-cb-nuevo>' . hue_fl_icon('plus', 'hue-fl-ico hue-fl-ico--sm') . 'Nuevo gasto general</button>' : '')
    . '</div>';

echo hue_page_header('book-open', 'Contabilidad', 'Cuenta de resultados de gestión por meses: lo que entra por producción y obras frente a lo que cuesta el personal, la flota, las compras y la estructura.', $acciones);
tec_shared_css();

$kI = $c['total_ingresos'];
$kG = $c['total_gastos'];
$kR = $c['total_resultado'];
$kMR = (int) ($c['resultado'][$mesRef] ?? 0);
$kMM = $c['margen'][$mesRef] ?? null;
$mesRefNombre = $mn[(int) substr($mesRef, 5, 2)] . ' ' . $anio;
?>
<div data-module-root="huerta_erp" class="hue-cb" data-tec-url="<?= s($urlVista()) ?>">
<style>
.hue-cb{--cb-line:rgba(100,116,139,.2);--cb-muted:rgba(71,85,105,.9);display:flex;flex-direction:column;gap:16px}
.hue-cb .hue-fl-ico{width:18px;height:18px;flex:none}
.hue-cb .hue-fl-ico--sm{width:15px;height:15px}
.hue-cb .hue-cb-kpis{display:grid;gap:12px;grid-template-columns:repeat(5,minmax(0,1fr))}
.hue-cb .tec-kpi{position:relative;overflow:hidden;border-top:3px solid var(--c,#64748b)}
.hue-cb .tec-kpi__value{font-variant-numeric:tabular-nums}
.hue-cb .is-neg{color:#dc2626}
.hue-cb .is-pos{color:#15803d}
.hue-cb .hue-cb-grid{display:grid;gap:16px;grid-template-columns:minmax(0,1fr) 320px;align-items:start}
.hue-cb .hue-cb-links{display:flex;flex-direction:column;gap:10px}
.hue-cb .hue-cb-link{display:flex;gap:12px;align-items:center;padding:12px 14px;border-radius:13px;border:1px solid var(--cb-line);border-left:4px solid var(--c);background:var(--color-surface,#fff);text-decoration:none;color:inherit;transition:transform .15s,box-shadow .15s}
.hue-cb a.hue-cb-link:hover{transform:translateY(-1px);box-shadow:0 8px 20px color-mix(in srgb,var(--c) 18%,transparent)}
.hue-cb .hue-cb-link__i{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--c);background:color-mix(in srgb,var(--c) 12%,transparent);flex:none}
.hue-cb .hue-cb-link__t{font-weight:700;font-size:13.5px;display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.hue-cb .hue-cb-link__s{font-size:11.5px;color:var(--cb-muted);line-height:1.4}
.hue-cb .hue-cb-link.is-locked{opacity:.5;filter:grayscale(1)}
.hue-cb .hue-cb-pill{font-size:9.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:2px 7px;border-radius:99px;background:color-mix(in srgb,var(--c) 14%,transparent);color:var(--c)}
.hue-cb .hue-cb-pyg{overflow-x:auto;border:1px solid var(--cb-line);border-radius:12px}
.hue-cb table.hue-cb-t{width:100%;border-collapse:separate;border-spacing:0;font-size:12.5px;min-width:1180px}
.hue-cb .hue-cb-t th,.hue-cb .hue-cb-t td{padding:7px 9px;border-bottom:1px solid rgba(100,116,139,.12);text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.hue-cb .hue-cb-t th{font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:var(--cb-muted);background:rgba(100,116,139,.07);position:sticky;top:0}
.hue-cb .hue-cb-t th:first-child,.hue-cb .hue-cb-t td:first-child{text-align:left;position:sticky;left:0;background:var(--color-surface,#fff);z-index:1;min-width:260px;white-space:normal}
.hue-cb .hue-cb-t th:first-child{background:color-mix(in srgb,rgba(100,116,139,.07) 100%,var(--color-surface,#fff));background:var(--color-surface,#fff)}
.hue-cb .hue-cb-t .is-cur{background:rgba(37,99,235,.07)}
.hue-cb .hue-cb-t th.is-cur{color:#1d4ed8}
.hue-cb .hue-cb-t .is-fut{opacity:.45}
.hue-cb .hue-cb-t td.hue-cb-tot,.hue-cb .hue-cb-t th.hue-cb-tot{font-weight:800;background:rgba(100,116,139,.06);border-left:1px solid var(--cb-line)}
.hue-cb .hue-cb-t tr.hue-cb-sec td{font-weight:800;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--c);background:color-mix(in srgb,var(--c) 8%,var(--color-surface,#fff));border-bottom:1px solid color-mix(in srgb,var(--c) 25%,transparent)}
.hue-cb .hue-cb-t tr.hue-cb-sub td{font-weight:800;border-top:1px solid var(--cb-line);background:rgba(100,116,139,.05)}
.hue-cb .hue-cb-t tr.hue-cb-sub td:first-child{background:color-mix(in srgb,rgba(100,116,139,.05) 100%,var(--color-surface,#fff))}
.hue-cb .hue-cb-t tr.hue-cb-res td{font-weight:800;font-size:13.5px;background:rgba(30,58,138,.07);border-top:2px solid #1e3a8a}
.hue-cb .hue-cb-t tr.hue-cb-mar td{font-weight:700;color:var(--cb-muted)}
.hue-cb .hue-cb-t td .hue-cb-grp{display:inline-block;font-size:10px;font-weight:700;padding:1px 6px;border-radius:99px;background:rgba(100,116,139,.12);color:var(--cb-muted);margin-left:6px;vertical-align:1px}
.hue-cb .hue-cb-t td .hue-cb-est{font-size:10px;font-weight:700;color:#b45309;margin-left:6px}
.hue-cb .hue-cb-dim{opacity:.35}
.hue-cb .hue-cb-note{display:flex;gap:8px;align-items:flex-start;font-size:12px;color:var(--cb-muted);line-height:1.5}
.hue-cb .hue-cb-filtros{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;justify-content:space-between;margin-bottom:10px}
.hue-cb .hue-cb-sum{display:flex;flex-wrap:wrap;gap:6px 16px;font-size:12.5px;color:var(--cb-muted)}
.hue-cb .hue-cb-sum b{color:inherit;font-variant-numeric:tabular-nums;color:var(--tw-prose-body,inherit)}
.hue-cb .hue-cb-actions{display:flex;justify-content:flex-end;gap:4px}
.hue-cb .hue-cb-legend{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12px;color:var(--cb-muted)}
.hue-cb .hue-cb-legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px;vertical-align:-1px}
@media (max-width:1280px){.hue-cb .hue-cb-grid{grid-template-columns:minmax(0,1fr)}.hue-cb .hue-cb-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:900px){.hue-cb .hue-cb-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.hue-cb .hue-cb-kpis > :last-child{grid-column:span 2}}
@media (max-width:640px){.hue-cb .hue-cb-links{grid-template-columns:minmax(0,1fr)}.hue-cb .hue-cb-t th:first-child,.hue-cb .hue-cb-t td:first-child{min-width:170px}.hue-cb table.hue-cb-t{min-width:980px}}
</style>

  <div class="hue-cb-kpis">
    <div class="tec-kpi" style="--c:#0284c7"><div class="tec-kpi__label">Ingresos <?= $anio ?></div><div class="tec-kpi__value"><?= s($eur0($kI)) ?></div><div class="tec-kpi__sub">Producción, averías y obras</div></div>
    <div class="tec-kpi" style="--c:#dc2626"><div class="tec-kpi__label">Gastos <?= $anio ?></div><div class="tec-kpi__value"><?= s($eur0($kG)) ?></div><div class="tec-kpi__sub">Personal, flota, compras y estructura</div></div>
    <div class="tec-kpi" style="--c:#1e3a8a"><div class="tec-kpi__label">Resultado <?= $anio ?></div><div class="tec-kpi__value <?= $tono($kR) ?>"><?= s($eur0($kR)) ?></div><div class="tec-kpi__sub">Margen <?= s($pct($c['total_margen'])) ?></div></div>
    <div class="tec-kpi" style="--c:#1e3a8a"><div class="tec-kpi__label">Resultado <?= s($mesRefNombre) ?></div><div class="tec-kpi__value <?= $tono($kMR) ?>"><?= s($eur0($kMR)) ?></div><div class="tec-kpi__sub">Margen del mes <?= s($pct($kMM)) ?></div></div>
    <div class="tec-kpi" style="--c:#d97706"><div class="tec-kpi__label">Gastos generales</div><div class="tec-kpi__value"><?= s($eur0(array_sum(array_map(static fn($l) => $l['grupo'] === 'Generales' ? $l['total'] : 0, $c['gastos'])))) ?></div><div class="tec-kpi__sub">Base sin IVA en <?= $anio ?></div></div>
  </div>

  <div class="hue-cb-grid">
    <div class="tec-card">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h2 class="tec-card__title" style="margin:0"><?= hue_fl_icon('chart', 'hue-fl-ico') ?> Evolución mensual <?= $anio ?></h2>
      </div>
      <div data-crm-chart="echarts" data-chart-config="<?= s((string) json_encode($chart, JSON_UNESCAPED_UNICODE)) ?>" style="min-height:300px"></div>
    </div>
    <div class="hue-cb-links">
      <?php
      $links = [
          ['c' => '#1e3a8a', 'i' => 'receipt', 't' => 'Facturación', 's' => 'Emite las facturas a operadoras y clientes desde la facturación del CRM.', 'ext' => true],
          ['c' => '#0f766e', 'i' => 'coins', 't' => 'Cobros', 's' => 'Tesorería: vencimientos, cobros y pagos previstos.', 'v' => 'hue_tesoreria'],
          ['c' => '#7c3aed', 'i' => 'trending', 't' => 'Rentabilidad', 's' => 'Margen por cliente, técnico, actividad y obra.', 'v' => 'tec_dashboard'],
          ['c' => '#b45309', 'i' => 'package', 't' => 'Facturas de proveedor', 's' => 'Compras recibidas que alimentan los gastos.', 'v' => 'hue_facturas_proveedor'],
      ];
      foreach ($links as $l):
          $ext = !empty($l['ext']);
          $ok = $ext || tec_puede($l['v'] . '.ver');
          $inner = '<span class="hue-cb-link__i">' . hue_fl_icon($l['i']) . '</span><span><span class="hue-cb-link__t">' . s($l['t'])
              . ($ext ? ' <span class="hue-cb-pill">en el core</span>' : '') . '</span><span class="hue-cb-link__s">' . s($l['s']) . '</span></span>';
          if (!$ok): ?>
        <div class="hue-cb-link is-locked" style="--c:<?= s($l['c']) ?>" title="Sin permiso"><?= $inner ?></div>
          <?php elseif ($ext): ?>
        <a class="hue-cb-link" style="--c:<?= s($l['c']) ?>" href="<?= s($facturacionUrl) ?>" hx-boost="false"><?= $inner ?></a>
          <?php else: ?>
        <a class="hue-cb-link" style="--c:<?= s($l['c']) ?>" <?= tec_nav_attrs(tec_url($l['v'])) ?>><?= $inner ?></a>
          <?php endif; endforeach; ?>
    </div>
  </div>

  <div class="tec-card">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
      <h2 class="tec-card__title" style="margin:0"><?= hue_fl_icon('book', 'hue-fl-ico') ?> Cuenta de resultados <?= $anio ?></h2>
      <span class="tec-muted">Importes en euros sin IVA · pasa el ratón por cada línea para ver de dónde sale</span>
    </div>
    <div class="hue-cb-pyg">
      <table class="hue-cb-t">
        <thead><tr>
          <th scope="col">Concepto</th>
          <?php foreach ($c['meses'] as $i => $m): $cls = ($m === $mesActual ? 'is-cur' : '') . ($m > $mesActual ? ' is-fut' : ''); ?>
          <th scope="col" class="<?= $cls ?>"><?= s($mn[$i + 1]) ?></th>
          <?php endforeach; ?>
          <th scope="col" class="hue-cb-tot">Total</th>
        </tr></thead>
        <tbody>
          <?php foreach ([['INGRESOS', '#0284c7', $c['ingresos'], $c['tot_ingresos'], $c['total_ingresos'], 'Total ingresos'], ['GASTOS', '#dc2626', $c['gastos'], $c['tot_gastos'], $c['total_gastos'], 'Total gastos']] as [$tit, $col, $lineas, $tot, $totAnual, $totLabel]): ?>
          <tr class="hue-cb-sec" style="--c:<?= $col ?>"><td colspan="14"><?= s($tit) ?></td></tr>
          <?php foreach ($lineas as $l): ?>
          <tr title="<?= s($l['nota']) ?>">
            <td><?= s($l['label']) ?><?= !empty($l['estimado']) ? '<span class="hue-cb-est">estimado</span>' : '' ?></td>
            <?php foreach ($c['meses'] as $m): $cls = ($m === $mesActual ? 'is-cur' : '') . ($m > $mesActual ? ' is-fut' : ''); ?>
            <td class="<?= $cls ?>"><?= $celda((int) $l['m'][$m], $m > $mesActual) ?></td>
            <?php endforeach; ?>
            <td class="hue-cb-tot"><?= $celda((int) $l['total'], false) ?></td>
          </tr>
          <?php endforeach; ?>
          <tr class="hue-cb-sub">
            <td><?= s($totLabel) ?></td>
            <?php foreach ($c['meses'] as $m): $cls = ($m === $mesActual ? 'is-cur' : '') . ($m > $mesActual ? ' is-fut' : ''); ?>
            <td class="<?= $cls ?>"><?= $celda((int) $tot[$m], $m > $mesActual) ?></td>
            <?php endforeach; ?>
            <td class="hue-cb-tot"><?= $celda((int) $totAnual, false) ?></td>
          </tr>
          <?php endforeach; ?>
          <tr class="hue-cb-res">
            <td>RESULTADO</td>
            <?php foreach ($c['meses'] as $m): $cls = ($m === $mesActual ? 'is-cur' : '') . ($m > $mesActual ? ' is-fut' : ''); $v = (int) $c['resultado'][$m]; ?>
            <td class="<?= $cls ?> <?= $m > $mesActual ? '' : $tono($v) ?>"><?= $celda($v, $m > $mesActual) ?></td>
            <?php endforeach; ?>
            <td class="hue-cb-tot <?= $tono($c['total_resultado']) ?>"><?= $celda((int) $c['total_resultado'], false) ?></td>
          </tr>
          <tr class="hue-cb-mar">
            <td>Margen sobre ingresos</td>
            <?php foreach ($c['meses'] as $m): $cls = ($m === $mesActual ? 'is-cur' : '') . ($m > $mesActual ? ' is-fut' : ''); $v = $c['margen'][$m]; ?>
            <td class="<?= $cls ?> <?= $tono($v) ?>"><?= $v === null ? '<span class="hue-cb-dim">—</span>' : s($pct($v)) ?></td>
            <?php endforeach; ?>
            <td class="hue-cb-tot <?= $tono($c['total_margen']) ?>"><?= s($pct($c['total_margen'])) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="hue-cb-note mt-3">
      <?= hue_fl_icon('clipboard', 'hue-fl-ico hue-fl-ico--sm') ?>
      <span>
        Personal: los meses con nóminas registradas usan su coste empresa real; los meses sin nóminas se <b>estiman</b> con el coste mensual de la ficha de cada técnico más su pago a destajo.<?= $c['fuente_personal'] === 'nominas' ? '' : ' Todavía no hay nóminas registradas este año.' ?>
        Los costes fijos estimados (personal y renting) se cuentan desde el primer mes con ingresos<?= $c['inicio'] ? ' (' . s($mn[(int) substr((string) $c['inicio'], 5, 2)] . ' ' . substr((string) $c['inicio'], 0, 4)) . ')' : '' ?>.
        Las facturas se emiten en la <a href="<?= s($facturacionUrl) ?>" hx-boost="false" class="underline">facturación del CRM</a>; aquí se mide el resultado de gestión por devengo.
        <?php foreach ($c['avisos'] as $a): ?><br><b>Aviso:</b> <?= s($a) ?><?php endforeach; ?>
      </span>
    </div>
  </div>

  <div class="tec-card" id="hue-cb-libro">
    <div class="hue-cb-filtros">
      <div>
        <h2 class="tec-card__title" style="margin:0 0 4px"><?= hue_fl_icon('wallet', 'hue-fl-ico') ?> Libro de gastos generales</h2>
        <div class="hue-cb-sum"><span><?= count($gastos) ?> apuntes</span><span>Base <b><?= s(tec_money($ggBase)) ?></b></span><span>Total con IVA <b><?= s(tec_money($ggTotal)) ?></b></span><span>Pendiente de pago <b class="<?= $ggPend > 0 ? 'is-neg' : '' ?>"><?= s(tec_money($ggPend)) ?></b></span></div>
      </div>
      <form class="flex flex-wrap items-end gap-2" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-trigger="change" hx-push-url="true">
        <input type="hidden" name="view" value="hue_contabilidad">
        <input type="hidden" name="anio" value="<?= $anio ?>">
        <label class="block"><span class="<?= s(tec_label('sm')) ?>">Mes</span>
          <select name="gmes" class="<?= s(tec_field('select', 'sm', 'auto')) ?>">
            <option value="">Todo <?= $anio ?></option>
            <?php foreach ($c['meses'] as $i => $m): if ($m > $mesActual) { continue; } ?><option value="<?= $m ?>" <?= $gmes === $m ? 'selected' : '' ?>><?= s($mn[$i + 1] . ' ' . $anio) ?></option><?php endforeach; ?>
          </select></label>
        <label class="block"><span class="<?= s(tec_label('sm')) ?>">Categoría</span>
          <select name="gcat" class="<?= s(tec_field('select', 'sm', 'auto')) ?>">
            <option value="">Todas</option>
            <?php foreach ($cats as $k => $lab): ?><option value="<?= s($k) ?>" <?= $gcat === $k ? 'selected' : '' ?>><?= s($lab) ?></option><?php endforeach; ?>
          </select></label>
        <a href="<?= s($exportGgUrl) ?>" hx-boost="false" target="_blank" rel="noopener" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= hue_fl_icon('download', 'hue-fl-ico hue-fl-ico--sm') ?>Excel</a>
      </form>
    </div>
    <?php if (!$ggOk): ?>
      <div class="tec-empty">El libro de gastos generales se crea al actualizar el módulo (Gestión → Módulos → Actualizar).</div>
    <?php else: ?>
    <div class="tec-table-wrap">
      <table class="tec-table">
        <thead><tr><th>Fecha</th><th>Categoría</th><th>Proveedor · concepto</th><th class="num">Base</th><th class="num">IVA</th><th class="num">Total</th><th>Pago</th><?php if ($gestiona): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php if (!$gastos): ?>
          <tr><td colspan="<?= $gestiona ? 8 : 7 ?>"><div class="tec-empty">No hay gastos generales <?= $gmes !== '' || $gcat !== '' ? 'con estos filtros' : 'en ' . $anio ?>. <?= $gestiona ? 'Registra el alquiler, la gestoría, los seguros o los suministros con «Nuevo gasto general».' : '' ?></div></td></tr>
        <?php endif; ?>
        <?php foreach ($gastos as $r):
            $json = ['id' => (int) $r['id'], 'fecha' => (string) $r['fecha'], 'categoria' => (string) $r['categoria'], 'proveedor' => (string) ($r['proveedor'] ?? ''),
                'concepto' => (string) $r['concepto'], 'num_factura' => (string) ($r['num_factura'] ?? ''), 'base' => number_format((int) $r['base_cents'] / 100, 2, ',', ''),
                'iva_pct' => rtrim(rtrim(number_format((float) $r['iva_pct'], 2, ',', ''), '0'), ','), 'pagado' => (int) $r['pagado'], 'fecha_pago' => (string) ($r['fecha_pago'] ?? ''), 'notas' => (string) ($r['notas'] ?? '')]; ?>
          <tr>
            <td style="white-space:nowrap"><?= s(tec_fecha_humana((string) $r['fecha'])) ?></td>
            <td><?= tec_badge($cats[$r['categoria']] ?? (string) $r['categoria'], 'neutral') ?></td>
            <td><strong><?= s((string) ($r['proveedor'] ?: '—')) ?></strong><div class="tec-muted"><?= s((string) $r['concepto']) ?><?= $r['num_factura'] ? ' · Fra. ' . s((string) $r['num_factura']) : '' ?></div></td>
            <td class="num"><?= s(tec_money((int) $r['base_cents'])) ?></td>
            <td class="num"><?= s(tec_money((int) $r['iva_cents'])) ?><div class="tec-muted"><?= s(tec_fmt_num((float) $r['iva_pct'])) ?> %</div></td>
            <td class="num"><strong><?= s(tec_money((int) $r['total_cents'])) ?></strong></td>
            <td><?= (int) $r['pagado'] ? tec_badge('Pagado' . ($r['fecha_pago'] ? ' ' . tec_fecha_humana((string) $r['fecha_pago']) : ''), 'success') : tec_badge('Pendiente', 'warning') ?></td>
            <?php if ($gestiona): ?>
            <td><div class="hue-cb-actions">
              <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-hue-cb-editar="<?= s((string) json_encode($json, JSON_UNESCAPED_UNICODE)) ?>" title="Editar" aria-label="Editar gasto"><?= hue_fl_icon('edit', 'hue-fl-ico hue-fl-ico--sm') ?></button>
              <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('hue_contabilidad', 'gasto_general_eliminar')) ?>" data-tec-confirm="¿Eliminar el gasto «<?= s((string) $r['concepto']) ?>»?">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button type="submit" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Eliminar" aria-label="Eliminar gasto"><?= hue_fl_icon('trash', 'hue-fl-ico hue-fl-ico--sm') ?></button>
              </form>
            </div></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($gestiona && $ggOk): ?>
  <div class="tec-modal" id="hue-cb-modal" hidden>
    <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="hue-cb-modal-t">
      <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('hue_contabilidad', 'gasto_general_guardar')) ?>" id="hue-cb-form">
        <div class="tec-modal__head"><strong id="hue-cb-modal-t">Nuevo gasto general</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar">✕</button></div>
        <div class="tec-modal__body">
          <input type="hidden" name="id" value="">
          <div class="tec-form-grid">
            <label class="block"><span class="<?= s(tec_label()) ?>">Fecha *</span><input type="date" name="fecha" required value="<?= s($hoy) ?>" class="<?= s(tec_field()) ?>"></label>
            <label class="block"><span class="<?= s(tec_label()) ?>">Categoría *</span>
              <select name="categoria" class="<?= s(tec_field('select')) ?>"><?php foreach ($cats as $k => $lab): ?><option value="<?= s($k) ?>"><?= s($lab) ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="<?= s(tec_label()) ?>">Proveedor</span><input name="proveedor" maxlength="191" placeholder="Gestoría López, Endesa…" class="<?= s(tec_field()) ?>"></label>
            <label class="block"><span class="<?= s(tec_label()) ?>">Nº de factura</span><input name="num_factura" maxlength="80" class="<?= s(tec_field()) ?>"></label>
          </div>
          <label class="block mt-3"><span class="<?= s(tec_label()) ?>">Concepto *</span><input name="concepto" required maxlength="255" placeholder="Alquiler nave septiembre" class="<?= s(tec_field()) ?>"></label>
          <div class="tec-form-grid mt-3">
            <label class="block"><span class="<?= s(tec_label()) ?>">Base imponible (€) *</span><input name="base" required inputmode="decimal" placeholder="0,00" class="<?= s(tec_field()) ?>" data-hue-cb-base></label>
            <label class="block"><span class="<?= s(tec_label()) ?>">IVA %</span>
              <select name="iva_pct" class="<?= s(tec_field('select')) ?>" data-hue-cb-iva><option value="21">21 %</option><option value="10">10 %</option><option value="4">4 %</option><option value="0">Exento (0 %)</option></select></label>
            <div><span class="<?= s(tec_label()) ?>">Total con IVA</span><div class="text-lg font-extrabold" style="font-variant-numeric:tabular-nums;padding-top:4px" data-hue-cb-total>0,00 €</div></div>
          </div>
          <div class="tec-form-grid mt-3">
            <label class="flex items-center gap-2" style="padding-top:22px"><input type="checkbox" name="pagado" value="1" class="<?= s(tec_field('choice')) ?>"> <span class="text-sm font-semibold">Pagado</span></label>
            <label class="block"><span class="<?= s(tec_label()) ?>">Fecha de pago</span><input type="date" name="fecha_pago" class="<?= s(tec_field()) ?>"></label>
          </div>
          <label class="block mt-3"><span class="<?= s(tec_label()) ?>">Notas</span><textarea name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea></label>
        </div>
        <div class="tec-modal__foot">
          <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button>
          <button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>">Guardar gasto</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php tec_shared_js(); ?>
<script data-fragment-script="huerta-hue_contabilidad">
(function () {
    function num(v) { v = String(v || '').trim(); if (v.indexOf(',') >= 0) { v = v.replace(/\./g, '').replace(',', '.'); } var n = parseFloat(v.replace(/[^0-9.\-]/g, '')); return isNaN(n) ? 0 : n; }
    function fmt(n) { return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; }
    function total(f) { var o = f.querySelector('[data-hue-cb-total]'); if (!o) { return; } var b = num(f.querySelector('[data-hue-cb-base]').value), i = num(f.querySelector('[data-hue-cb-iva]').value); o.textContent = fmt(Math.round(b * (1 + i / 100) * 100) / 100); }
    function abrir(d) {
        var f = document.getElementById('hue-cb-form'); if (!f) { return; }
        f.reset();
        d = d || {};
        f.querySelector('[name=id]').value = d.id || '';
        var hoy = f.querySelector('[name=fecha]').defaultValue;
        f.querySelector('[name=fecha]').value = d.fecha || hoy;
        ['categoria', 'proveedor', 'concepto', 'num_factura', 'base', 'fecha_pago', 'notas'].forEach(function (k) { if (d[k] !== undefined) { f.querySelector('[name=' + k + ']').value = d[k]; } });
        var iva = f.querySelector('[name=iva_pct]');
        if (d.iva_pct !== undefined) {
            var v = String(d.iva_pct).replace(',', '.');
            if (!Array.prototype.some.call(iva.options, function (o) { return o.value === v; })) { var o = document.createElement('option'); o.value = v; o.textContent = String(d.iva_pct) + ' %'; iva.appendChild(o); }
            iva.value = v;
        }
        f.querySelector('[name=pagado]').checked = !!d.pagado;
        document.getElementById('hue-cb-modal-t').textContent = d.id ? 'Editar gasto general' : 'Nuevo gasto general';
        total(f);
        window.tecModal.open('hue-cb-modal');
    }
    if (!window.__hueCbDelegado) {
        window.__hueCbDelegado = true;
        document.addEventListener('click', function (e) {
            var n = e.target.closest && e.target.closest('[data-hue-cb-nuevo]');
            if (n) { e.preventDefault(); abrir({}); return; }
            var ed = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] [data-hue-cb-editar]');
            if (ed) { e.preventDefault(); try { abrir(JSON.parse(ed.getAttribute('data-hue-cb-editar'))); } catch (err) { abrir({}); } }
        });
        document.addEventListener('input', function (e) {
            var f = e.target.closest && e.target.closest('#hue-cb-form');
            if (f) { total(f); }
        });
        document.addEventListener('change', function (e) {
            var f = e.target.closest && e.target.closest('#hue-cb-form');
            if (f) { total(f); }
        });
    }
})();
</script>
