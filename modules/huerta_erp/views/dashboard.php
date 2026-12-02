<?php
/**
 * tec_dashboard · Dashboard gerencial (Fase 6): rentabilidad por cliente/operadora, técnico,
 * actividad, obra y mes. Toda la lógica en includes/tec_rentabilidad.php.
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_rentabilidad.php';
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$per = tec_rent_periodo($_GET);
$d1 = $per['desde'];
$d2 = $per['hasta'];
$res = tec_rent_resumen($pdo, $d1, $d2);
$porCliente = tec_rent_por_cliente($pdo, $d1, $d2);
$porTecnico = tec_rent_por_tecnico($pdo, $d1, $d2);
$porActividad = tec_rent_por_actividad($pdo, $d1, $d2);
$obrasDatos = tec_rent_obras_datos($pdo, $d1, $d2);
$porObra = $obrasDatos['obras'];
$porMes = tec_rent_por_mes($pdo, substr($d2, 0, 7), 12);

$exp = static fn(string $tabla) => tec_action_url('tec_dashboard', 'dashboard_export', $per['params'] + ['tabla' => $tabla]);
$btnExcel = static fn(string $tabla) => '<a class="' . s(tec_btn('ghost', 'sm')) . '" hx-boost="false" target="_blank" rel="noopener" href="' . s($exp($tabla)) . '">' . tec_icon('download') . 'Excel</a>';
$m = static fn(int $c) => tec_money($c);
$pctTxt = static fn(?float $p) => $p === null ? '—' : tec_fmt_num($p, 1) . ' %';
$tono = static fn(int $margen) => $margen < 0 ? 'color:#b91c1c' : 'color:#15803d';
$eur = static fn(int $c) => round($c / 100, 2);

// Periodo anterior equivalente para comparar (solo mes).
$comparativa = null;
if ($per['tipo'] === 'mes') {
    [$a1, $a2] = tec_periodo_rango((new DateTimeImmutable($d1, tec_tz()))->modify('-1 month')->format('Y-m'));
    $comparativa = tec_rent_resumen($pdo, $a1, $a2);
}
$delta = static function (int $act, ?int $prev): string {
    if ($prev === null || $prev === 0) {
        return '';
    }
    $d = round(($act - $prev) / abs($prev) * 100, 1);
    return ($d >= 0 ? '▲ ' : '▼ ') . tec_fmt_num(abs($d), 1) . ' % vs mes anterior';
};

// Gráficos ECharts (opciones completas; se montan en el script del fragmento).
$chCliente = [
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'legend' => ['top' => 0],
    'grid' => ['left' => 8, 'right' => 16, 'top' => 34, 'bottom' => 8, 'containLabel' => true],
    'xAxis' => ['type' => 'category', 'data' => array_values(array_map(static fn($r) => $r['nombre'], array_filter($porCliente, static fn($r) => $r['nivel'] === 0 && $r['tipo'] !== 'sin_imputar'))), 'axisLabel' => ['fontSize' => 11]],
    'yAxis' => ['type' => 'value', 'axisLabel' => ['formatter' => '{value} €']],
    'series' => [
        ['name' => 'Facturación', 'type' => 'bar', 'barMaxWidth' => 36, 'itemStyle' => ['color' => '#2563eb', 'borderRadius' => [4, 4, 0, 0]], 'data' => array_values(array_map(static fn($r) => round($r['facturacion'] / 100, 2), array_filter($porCliente, static fn($r) => $r['nivel'] === 0 && $r['tipo'] !== 'sin_imputar')))],
        ['name' => 'Costes', 'type' => 'bar', 'barMaxWidth' => 36, 'itemStyle' => ['color' => '#f59e0b', 'borderRadius' => [4, 4, 0, 0]], 'data' => array_values(array_map(static fn($r) => round($r['costes'] / 100, 2), array_filter($porCliente, static fn($r) => $r['nivel'] === 0 && $r['tipo'] !== 'sin_imputar')))],
        ['name' => 'Margen', 'type' => 'bar', 'barMaxWidth' => 36, 'itemStyle' => ['color' => '#16a34a', 'borderRadius' => [4, 4, 0, 0]], 'data' => array_values(array_map(static fn($r) => round($r['margen'] / 100, 2), array_filter($porCliente, static fn($r) => $r['nivel'] === 0 && $r['tipo'] !== 'sin_imputar')))],
    ],
];
$tecOrden = $porTecnico;
usort($tecOrden, static fn($a, $b) => $a['margen'] <=> $b['margen']);
$chTecnico = [
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'legend' => ['top' => 0],
    'grid' => ['left' => 8, 'right' => 24, 'top' => 34, 'bottom' => 8, 'containLabel' => true],
    'yAxis' => ['type' => 'category', 'data' => array_map(static fn($r) => $r['nombre'], $tecOrden), 'axisLabel' => ['fontSize' => 11]],
    'xAxis' => ['type' => 'value', 'axisLabel' => ['formatter' => '{value} €']],
    'series' => [
        ['name' => 'Producción', 'type' => 'bar', 'itemStyle' => ['color' => '#93c5fd'], 'data' => array_map(static fn($r) => round($r['produccion'] / 100, 2), $tecOrden)],
        ['name' => 'Coste', 'type' => 'bar', 'itemStyle' => ['color' => '#fcd34d'], 'data' => array_map(static fn($r) => round($r['coste'] / 100, 2), $tecOrden)],
        ['name' => 'Margen', 'type' => 'bar', 'itemStyle' => ['color' => '#16a34a'], 'data' => array_map(static fn($r) => ['value' => round($r['margen'] / 100, 2), 'itemStyle' => ['color' => $r['margen'] < 0 ? '#dc2626' : '#16a34a']], $tecOrden)],
    ],
];
$chMes = [
    'tooltip' => ['trigger' => 'axis'],
    'legend' => ['top' => 0],
    'grid' => ['left' => 8, 'right' => 16, 'top' => 34, 'bottom' => 8, 'containLabel' => true],
    'xAxis' => ['type' => 'category', 'data' => array_map(static fn($r) => $r['etiqueta'], $porMes)],
    'yAxis' => ['type' => 'value', 'axisLabel' => ['formatter' => '{value} €']],
    'series' => [
        ['name' => 'Ingresos', 'type' => 'bar', 'barMaxWidth' => 28, 'itemStyle' => ['color' => '#2563eb', 'borderRadius' => [4, 4, 0, 0]], 'data' => array_map(static fn($r) => round($r['ingresos'] / 100, 2), $porMes)],
        ['name' => 'Costes', 'type' => 'bar', 'barMaxWidth' => 28, 'itemStyle' => ['color' => '#f59e0b', 'borderRadius' => [4, 4, 0, 0]], 'data' => array_map(static fn($r) => round($r['costes'] / 100, 2), $porMes)],
        ['name' => 'Margen', 'type' => 'line', 'smooth' => true, 'symbolSize' => 7, 'itemStyle' => ['color' => '#16a34a'], 'lineStyle' => ['width' => 3], 'data' => array_map(static fn($r) => round($r['margen'] / 100, 2), $porMes)],
    ],
];

$tipos = ['mes' => 'Mes', 'trimestre' => 'Trimestre', 'anio' => 'Año', 'rango' => 'Rango'];
$triOpts = [];
$y = (int) substr(tec_today(), 0, 4);
for ($yy = $y; $yy >= $y - 3; $yy--) {
    for ($q = 4; $q >= 1; $q--) {
        $triOpts[] = $yy . '-Q' . $q;
    }
}
$acciones = '<a class="' . s(tec_btn('secondary')) . '" ' . tec_nav_attrs(tec_url('tec_vehiculos')) . '>' . tec_icon('truck') . 'Vehículos</a>';

tec_shell_open('tec_dashboard', 'Dashboard gerencial', 'Rentabilidad real por cliente, técnico, actividad, obra y mes: qué deja cada operadora y cada técnico después de pagar salario, furgoneta, combustible, gastos y material.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-dash-grid{display:grid;gap:16px;grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
@media (max-width:1180px){[data-module-root="huerta_erp"] .tec-dash-grid{grid-template-columns:minmax(0,1fr)}}
[data-module-root="huerta_erp"] .tec-chart{width:100%;height:300px}
[data-module-root="huerta_erp"] .tec-card__head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-card__head h2{margin:0;font-size:14px;font-weight:800;letter-spacing:.02em;text-transform:uppercase;display:flex;gap:8px;align-items:center}
[data-module-root="huerta_erp"] .tec-help-box{font-size:13px;line-height:1.55}
[data-module-root="huerta_erp"] .tec-help-box summary{cursor:pointer;font-weight:700}
[data-module-root="huerta_erp"] .tec-help-box dl{display:grid;grid-template-columns:minmax(140px,220px) 1fr;gap:6px 14px;margin:10px 0 0}
[data-module-root="huerta_erp"] .tec-help-box dt{font-weight:700}
[data-module-root="huerta_erp"] .tec-help-box dd{margin:0;opacity:.85}
@media (max-width:700px){[data-module-root="huerta_erp"] .tec-help-box dl{grid-template-columns:1fr}}
[data-module-root="huerta_erp"] tr.tec-sub td:first-child{padding-left:26px;opacity:.85}
[data-module-root="huerta_erp"] tr.tec-total td{font-weight:800;border-top:2px solid rgba(100,116,139,.35)}
[data-module-root="huerta_erp"] table.tec-table td.num{white-space:nowrap}
[data-module-root="huerta_erp"] .tec-tec-name{min-width:170px}
[data-module-root="huerta_erp"] .tec-bar{height:6px;border-radius:999px;background:rgba(100,116,139,.15);overflow:hidden;min-width:60px}
[data-module-root="huerta_erp"] .tec-bar>span{display:block;height:100%}
</style>

<section class="tec-card">
  <form class="tec-toolbar" id="tec-dash-per" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
    <input type="hidden" name="view" value="tec_dashboard">
    <div>
      <span class="<?php echo s(tec_label('sm')); ?>">Periodo</span>
      <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1" role="radiogroup" aria-label="Tipo de periodo">
        <?php foreach ($tipos as $k => $t): ?>
          <label class="<?php echo s(function_exists('ui_selectable_classes') ? ui_selectable_classes('segment') : ''); ?> inline-flex h-8 cursor-pointer items-center rounded-md px-3 text-xs font-semibold" <?php echo function_exists('ui_selected_attribute') ? ui_selected_attribute($k === $per['tipo'], 'pressed') : ''; ?> data-per-tipo="<?php echo s($k); ?>">
            <input type="radio" name="tipo" value="<?php echo s($k); ?>" class="sr-only" <?php echo $k === $per['tipo'] ? 'checked' : ''; ?>><?php echo s($t); ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div data-per="mes" <?php echo $per['tipo'] !== 'mes' ? 'hidden' : ''; ?>><label class="<?php echo s(tec_label('sm')); ?>" for="dp-mes">Mes</label><input id="dp-mes" type="month" name="mes" value="<?php echo s($per['mes']); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
    <div data-per="trimestre" <?php echo $per['tipo'] !== 'trimestre' ? 'hidden' : ''; ?>><label class="<?php echo s(tec_label('sm')); ?>" for="dp-tri">Trimestre</label><select id="dp-tri" name="trimestre" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php foreach ($triOpts as $o): ?><option value="<?php echo s($o); ?>" <?php echo $o === $per['trimestre'] ? 'selected' : ''; ?>><?php echo s(substr($o, 6) . 'º trim. ' . substr($o, 0, 4)); ?></option><?php endforeach; ?></select></div>
    <div data-per="anio" <?php echo $per['tipo'] !== 'anio' ? 'hidden' : ''; ?>><label class="<?php echo s(tec_label('sm')); ?>" for="dp-anio">Año</label><select id="dp-anio" name="anio" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php for ($yy = $y; $yy >= $y - 5; $yy--): ?><option value="<?php echo $yy; ?>" <?php echo $yy === (int) $per['anio'] ? 'selected' : ''; ?>><?php echo $yy; ?></option><?php endfor; ?></select></div>
    <div data-per="rango" <?php echo $per['tipo'] !== 'rango' ? 'hidden' : ''; ?> class="tec-toolbar">
      <div><label class="<?php echo s(tec_label('sm')); ?>" for="dp-d">Desde</label><input id="dp-d" type="date" name="desde" value="<?php echo s($d1); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
      <div><label class="<?php echo s(tec_label('sm')); ?>" for="dp-h">Hasta</label><input id="dp-h" type="date" name="hasta" value="<?php echo s($d2); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
    </div>
    <button type="submit" class="<?php echo s(tec_btn('primary', 'sm')); ?>"><?php echo tec_icon('refresh'); ?>Ver</button>
    <span class="tec-muted" style="margin-left:auto;align-self:center"><?php echo s($per['etiqueta']); ?> · <?php echo s(tec_fecha_humana($d1) . ' – ' . tec_fecha_humana($d2)); ?></span>
  </form>
</section>

<section class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Ingresos</div><div class="tec-kpi__value"><?php echo s($m($res['ingresos']['total'])); ?></div><div class="tec-kpi__sub">Fibra <?php echo s($m($res['ingresos']['fibra'])); ?> · Reformas <?php echo s($m($res['ingresos']['reformas'])); ?> · Obras <?php echo s($m($res['ingresos']['obras'])); ?></div><?php if ($comparativa): ?><div class="tec-kpi__sub"><?php echo s($delta($res['ingresos']['total'], $comparativa['ingresos']['total'])); ?></div><?php endif; ?></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Costes</div><div class="tec-kpi__value"><?php echo s($m($res['costes']['total'])); ?></div><div class="tec-kpi__sub">Personal <?php echo s($m($res['costes']['mano_obra'])); ?> · Flota <?php echo s($m($res['costes']['combustible'] + $res['costes']['renting'])); ?> · Obras <?php echo s($m($res['costes']['obras'])); ?></div><?php if ($comparativa): ?><div class="tec-kpi__sub"><?php echo s($delta($res['costes']['total'], $comparativa['costes']['total'])); ?></div><?php endif; ?></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Margen</div><div class="tec-kpi__value" style="<?php echo $tono($res['margen']); ?>"><?php echo s($m($res['margen'])); ?></div><div class="tec-kpi__sub">Margen sobre ventas: <strong><?php echo s($pctTxt($res['pct'])); ?></strong></div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Fuente de salarios</div><div class="tec-kpi__value" style="font-size:16px"><?php echo $res['nominas'] ? 'Nóminas' : 'Coste de ficha'; ?></div><div class="tec-kpi__sub"><?php echo $res['nominas'] ? 'coste empresa de hue_nominas del periodo' : 'sin nóminas del periodo: coste mensual del técnico o destajo'; ?></div></div>
</section>

<details class="tec-card tec-help-box">
  <summary>Cómo se calcula cada cifra</summary>
  <dl>
    <dt>Ingresos · fibra</dt><dd>Suma del importe de la producción <strong>validada</strong> del periodo (baremo de la operadora en el momento de registrarla; festivos con su precio). No cuenta la producción pendiente ni rechazada.</dd>
    <dt>Ingresos · reformas y averías</dt><dd>Importe total de las órdenes de reformas <strong>realizadas o certificadas</strong> cerradas en el periodo (partidas facturables).</dd>
    <dt>Ingresos · obras</dt><dd>Certificaciones de obra con fecha en el periodo (módulo de obras). La factura la emite Facturación del CRM.</dd>
    <dt>Coste de personal</dt><dd>Si hay nómina del mes del trabajador vinculado, su <strong>coste empresa</strong>; si no: fijo = coste mensual de la ficha prorrateado por días; destajo = lo que se le paga por su producción validada; mixto = ambas cosas.</dd>
    <dt>Furgoneta</dt><dd>Renting mensual prorrateado de la furgoneta que lleva el técnico + repostajes del periodo (del técnico que repostó o, si falta, del de la furgoneta).</dd>
    <dt>Gastos</dt><dd>Dietas, peajes, parking, reparaciones… registrados en Vehículos → Gastos.</dd>
    <dt>Material de empresa</dt><dd>Movimientos confirmados de instalación o consumo de artículos propiedad de la empresa (cantidad × coste). Los equipos de la operadora no son coste propio.</dd>
    <dt>Partidas de reformas</dt><dd>Coste de las partidas de material, desplazamiento y otros de las órdenes de reformas (la mano de obra ya está en el salario).</dd>
    <dt>Por cliente / operadora</dt><dd>Las partidas se imputan a la operadora de la orden; el resto del coste de cada técnico se reparte entre operadoras en proporción a lo que produjo para cada una. Técnicos sin producción y furgonetas sin técnico quedan en «Sin imputar».</dd>
    <dt>Por obra</dt><dd>Certificado y coste (hue_costes) del periodo; además el acumulado de la obra y su desviación contra lo contratado (umbral de la obra).</dd>
    <dt>Margen %</dt><dd>Margen / ingresos × 100.</dd>
  </dl>
</details>

<div class="tec-dash-grid">
  <section class="tec-card">
    <div class="tec-card__head"><h2><?php echo tec_icon('euro'); ?> Rentabilidad por cliente</h2><?php echo $btnExcel('cliente'); ?></div>
    <?php if (!$porCliente): ?><div class="tec-empty">Sin facturación ni costes en el periodo.</div><?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Cliente</th><th class="num">Facturación</th><th class="num">Costes</th><th class="num">Margen</th><th class="num">%</th></tr></thead>
      <tbody>
      <?php $tf = 0; $tc = 0; foreach ($porCliente as $r): if ($r['nivel'] === 0) { $tf += $r['facturacion']; $tc += $r['costes']; } ?>
        <tr class="<?php echo $r['nivel'] ? 'tec-sub' : ''; ?>">
          <td><?php if ($r['color'] !== ''): ?><span class="tec-dot" style="background:<?php echo s($r['color']); ?>"></span> <?php endif; ?><?php echo $r['nivel'] ? s($r['nombre']) : '<strong>' . s(mb_strtoupper($r['nombre'])) . '</strong>'; ?></td>
          <td class="num"><?php echo s($m($r['facturacion'])); ?></td>
          <td class="num"><?php echo s($m($r['costes'])); ?></td>
          <td class="num" style="<?php echo $tono($r['margen']); ?>"><strong><?php echo s($m($r['margen'])); ?></strong></td>
          <td class="num"><?php echo s($pctTxt($r['pct'])); ?></td>
        </tr>
      <?php endforeach; ?>
        <tr class="tec-total"><td>Total</td><td class="num"><?php echo s($m($tf)); ?></td><td class="num"><?php echo s($m($tc)); ?></td><td class="num" style="<?php echo $tono($tf - $tc); ?>"><?php echo s($m($tf - $tc)); ?></td><td class="num"><?php echo s($pctTxt(tec_rent_pct($tf - $tc, $tf))); ?></td></tr>
      </tbody>
    </table></div>
    <div class="tec-chart" style="margin-top:12px" data-tec-echart='<?php echo s(tec_json($chCliente)); ?>'></div>
    <?php endif; ?>
  </section>

  <section class="tec-card">
    <div class="tec-card__head"><h2><?php echo tec_icon('calendar'); ?> Evolución 12 meses</h2><?php echo $btnExcel('mes'); ?></div>
    <div class="tec-chart" style="height:330px" data-tec-echart='<?php echo s(tec_json($chMes)); ?>'></div>
    <details style="margin-top:8px"><summary class="tec-muted" style="cursor:pointer">Ver tabla mensual</summary>
      <div class="tec-table-wrap" style="margin-top:8px"><table class="tec-table">
        <thead><tr><th>Mes</th><th class="num">Ingresos</th><th class="num">Costes</th><th class="num">Margen</th><th class="num">%</th></tr></thead>
        <tbody><?php foreach (array_reverse($porMes) as $r): ?><tr><td><?php echo s($r['mes']); ?></td><td class="num"><?php echo s($m($r['ingresos'])); ?></td><td class="num"><?php echo s($m($r['costes'])); ?></td><td class="num" style="<?php echo $tono($r['margen']); ?>"><?php echo s($m($r['margen'])); ?></td><td class="num"><?php echo s($pctTxt($r['pct'])); ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    </details>
  </section>
</div>

<section class="tec-card">
  <div class="tec-card__head"><h2><?php echo tec_icon('users'); ?> Rentabilidad por técnico</h2><?php echo $btnExcel('tecnico'); ?></div>
  <?php if (!$porTecnico): ?><div class="tec-empty">Sin producción ni costes de técnicos en el periodo.</div><?php else: ?>
  <div class="tec-grid">
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Técnico</th><th class="num">Producción</th><th class="num">Personal</th><th class="num">Furgoneta</th><th class="num">Gastos y material</th><th class="num">Coste</th><th class="num">Margen</th><th class="num">%</th></tr></thead>
      <tbody>
      <?php $tp = 0; $tco = 0; foreach ($porTecnico as $r): $tp += $r['produccion']; $tco += $r['coste']; ?>
        <tr>
          <td class="tec-tec-name"><span class="tec-dot" style="background:<?php echo s($r['color'] ?: '#64748b'); ?>"></span> <strong><?php echo s($r['nombre']); ?></strong><div class="tec-muted"><?php echo s(tec_modalidades_pago()[$r['modalidad']] ?? $r['modalidad']); ?> · <?php echo (int) $r['lineas']; ?> trabajos · <?php echo s(tec_fmt_num($r['puntos'], 1)); ?> pts</div></td>
          <td class="num"><?php echo s($m($r['produccion'])); ?></td>
          <td class="num" title="<?php echo s('Fuente: ' . $r['mano_obra_fuente']); ?>"><?php echo s($m($r['mano_obra'])); ?><div class="tec-muted"><?php echo s($r['mano_obra_fuente']); ?></div></td>
          <td class="num"><?php echo s($m($r['renting'] + $r['combustible'])); ?><div class="tec-muted">comb. <?php echo s($m($r['combustible'])); ?></div></td>
          <td class="num"><?php echo s($m($r['gastos'] + $r['material'] + $r['partidas'])); ?></td>
          <td class="num"><?php echo s($m($r['coste'])); ?></td>
          <td class="num" style="<?php echo $tono($r['margen']); ?>"><strong><?php echo s($m($r['margen'])); ?></strong></td>
          <td class="num"><?php echo s($pctTxt($r['pct'])); ?></td>
        </tr>
      <?php endforeach; ?>
        <tr class="tec-total"><td>Total</td><td class="num"><?php echo s($m($tp)); ?></td><td colspan="3"></td><td class="num"><?php echo s($m($tco)); ?></td><td class="num" style="<?php echo $tono($tp - $tco); ?>"><?php echo s($m($tp - $tco)); ?></td><td class="num"><?php echo s($pctTxt(tec_rent_pct($tp - $tco, $tp))); ?></td></tr>
      </tbody>
    </table></div>
    <div class="tec-chart" style="height:<?php echo max(300, 34 * count($porTecnico) + 60); ?>px" data-tec-echart='<?php echo s(tec_json($chTecnico)); ?>'></div>
  </div>
  <?php endif; ?>
</section>

<div class="tec-dash-grid">
  <section class="tec-card">
    <div class="tec-card__head"><h2><?php echo tec_icon('barcode'); ?> Por actividad</h2><?php echo $btnExcel('actividad'); ?></div>
    <?php if (!$porActividad): ?><div class="tec-empty">Sin actividad en el periodo.</div><?php else:
        $maxImp = max(1, max(array_column($porActividad, 'importe'))); ?>
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Código</th><th>Actividad</th><th class="num">Nº</th><th class="num">Importe</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($porActividad as $r): ?>
        <tr>
          <td><?php echo tec_badge($r['codigo'], $r['linea'] === 'fibra' ? 'info' : 'special'); ?></td>
          <td><?php echo s($r['descripcion']); ?></td>
          <td class="num"><?php echo s(tec_fmt_num($r['n'], 1)); ?></td>
          <td class="num"><strong><?php echo s($m($r['importe'])); ?></strong><div class="tec-muted">medio <?php echo s($m($r['medio'])); ?></div></td>
          <td style="width:90px"><div class="tec-bar"><span style="width:<?php echo (int) round($r['importe'] / $maxImp * 100); ?>%;background:<?php echo $r['linea'] === 'fibra' ? '#2563eb' : '#7c3aed'; ?>"></span></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="tec-card">
    <div class="tec-card__head"><h2><?php echo tec_icon('box'); ?> Por obra</h2><?php echo $btnExcel('obra'); ?></div>
    <?php if (!$obrasDatos['disponible']): ?><div class="tec-empty">El módulo de obras no está instalado.</div>
    <?php elseif (!$porObra): ?><div class="tec-empty">Ninguna obra activa ni con movimientos en el periodo.</div>
    <?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Obra</th><th class="num">Presupuestado</th><th class="num">Certificado</th><th class="num">Coste</th><th class="num">Margen</th><th class="num">Desviación</th></tr></thead>
      <tbody>
      <?php foreach ($porObra as $r):
          $u = tec_url('hue_proyecto_detalle', ['id' => $r['obra_id']]);
          $dt = ['ok' => 'success', 'riesgo' => 'warning', 'desviada' => 'danger'][$r['desviacion_estado']] ?? 'neutral'; ?>
        <tr>
          <td><a <?php echo tec_nav_attrs($u); ?> style="font-weight:700"><?php echo s($r['numero']); ?></a><div class="tec-muted"><?php echo s($r['nombre']); ?> · <?php echo s($r['cliente']); ?></div></td>
          <td class="num"><?php echo s($m($r['presupuestado'])); ?></td>
          <td class="num"><?php echo s($m($r['certificado'])); ?><div class="tec-muted">acum. <?php echo s($m($r['certificado_acum'])); ?></div></td>
          <td class="num"><?php echo s($m($r['coste'])); ?><div class="tec-muted">acum. <?php echo s($m($r['coste_acum'])); ?></div></td>
          <td class="num" style="<?php echo $tono($r['margen']); ?>"><strong><?php echo s($m($r['margen'])); ?></strong><div class="tec-muted"><?php echo s($pctTxt($r['pct'])); ?></div></td>
          <td class="num"><?php echo tec_badge(($r['desviacion_pct'] > 0 ? '+' : '') . tec_fmt_num($r['desviacion_pct'], 1) . ' %', $dt); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="tec-muted" style="margin:8px 0 0">Certificado, coste y margen del periodo; «acum.» es el total de la obra. La desviación compara el coste real acumulado con lo contratado.</p>
    <?php endif; ?>
  </section>
</div>

<script data-fragment-script="huerta-tec-dashboard">
(function () {
    var root = document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_dashboard"]');
    if (!root) { return; }
    // Selector de tipo de periodo: muestra los campos del tipo elegido.
    var form = root.querySelector('#tec-dash-per');
    if (form && form.dataset.init !== '1') {
        form.dataset.init = '1';
        form.addEventListener('change', function (e) {
            if (e.target.name !== 'tipo') { return; }
            var t = e.target.value;
            form.querySelectorAll('[data-per]').forEach(function (n) { n.hidden = n.getAttribute('data-per') !== t; });
            form.querySelectorAll('[data-per-tipo]').forEach(function (l) { if (l.getAttribute('data-per-tipo') === t) { l.setAttribute('aria-pressed', 'true'); } else { l.removeAttribute('aria-pressed'); } });
        });
        form.addEventListener('submit', function () {
            // Solo viajan los campos del tipo elegido.
            form.querySelectorAll('[data-per]').forEach(function (n) { n.querySelectorAll('input,select').forEach(function (i) { i.disabled = n.hidden; }); });
        });
    }
    var nodos = root.querySelectorAll('[data-tec-echart]:not([data-init])');
    if (!nodos.length) { return; }
    var load = window.echarts ? Promise.resolve() : (window.CRMAssetLoader && window.CRMAssetLoader.load ? window.CRMAssetLoader.load('echarts') : Promise.reject(new Error('sin loader')));
    load.then(function () {
        if (!window.echarts) { return; }
        var eur = function (v) { return (Number(v) || 0).toLocaleString('es-ES', { minimumFractionDigits: 0, maximumFractionDigits: 0 }) + ' €'; };
        var charts = [];
        nodos.forEach(function (n) {
            n.setAttribute('data-init', '1');
            try {
                var opt = JSON.parse(n.getAttribute('data-tec-echart'));
                opt.tooltip = opt.tooltip || {};
                opt.tooltip.valueFormatter = function (v) { return eur(v); };
                ['xAxis', 'yAxis'].forEach(function (ax) { if (opt[ax] && opt[ax].type === 'value') { opt[ax].axisLabel = { formatter: function (v) { return eur(v); } }; } });
                var c = window.echarts.init(n);
                c.setOption(opt);
                charts.push(c);
            } catch (err) { n.textContent = 'No se pudo dibujar el gráfico.'; }
        });
        var onResize = function () {
            if (!root.isConnected) { window.removeEventListener('resize', onResize); charts.forEach(function (c) { try { c.dispose(); } catch (e) {} }); return; }
            charts.forEach(function (c) { try { c.resize(); } catch (e) {} });
        };
        window.addEventListener('resize', onResize);
    }).catch(function () {
        nodos.forEach(function (n) { n.innerHTML = '<div class="tec-empty">Gráficos no disponibles.</div>'; });
    });
})();
</script>
<?php
tec_shell_close();
