<?php
/**
 * Grupo Huerta · TESORERÍA Y COBROS (hue_tesoreria) — «COBROS» del organigrama.
 * La facturación la aporta el CORE: aquí no se emiten facturas. Se siguen los
 * cobros previstos y realizados por cliente, obra y certificación (con el nº
 * de la factura del core como referencia), los pagos (p. ej. facturas de
 * proveedor) y los depósitos. KPIs (pendiente de cobro, vencido, cobrado en el
 * mes, neto a 30 días), pendiente por cliente, certificaciones facturadas sin
 * cobro registrado (alta en un clic), cash-flow mensual realizado + previsto y
 * AVALES Y FIANZAS. Un previsto con fecha pasada cuenta como vencido.
 * Búsqueda en vivo (?partial=table → #hue-tes-region) y tes_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/hue_cobros.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$hoy     = date('Y-m-d');

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips (compartidos con tes_export) ─────────────────────
[$where, $params, $chips] = hue_tes_filtros($_GET);
$q    = trim((string)($_GET['q'] ?? ''));
$tipo = (string)($_GET['tipo'] ?? '');
$est  = (string)($_GET['est'] ?? '');
$cliF = (int)($_GET['cli'] ?? 0);
$obraF = (int)($_GET['obra'] ?? 0);
$from = hue_tes_from_sql();

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('prevista', 'desc');
$sortMap = ['tipo' => 't.tipo', 'concepto' => 't.concepto', 'importe' => 't.importe', 'cliente' => 'cl.name',
            'prevista' => 't.fecha_prevista', 'real' => 't.fecha_real', 'estado' => 't.estado'];
$orderBy = ($sortMap[$sortCol] ?? 't.fecha_prevista') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) $from WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.*, f.numero AS factura_numero, cl.id AS cli_id, cl.name AS cliente_nombre, ce.numero AS cert_numero
                     $from WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs (estado efectivo: previsto con fecha pasada = vencido) ──────────────
$kpi = static function (string $sql, array $p = []) use ($pdo): array {
    $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetch(PDO::FETCH_NUM) ?: [0, 0];
    return [(float)$r[0], (int)$r[1]];
};
[$kCobros, $kCobrosN]   = $kpi("SELECT COALESCE(SUM(importe),0), COUNT(*) FROM hue_tesoreria WHERE tipo='cobro' AND estado IN ('previsto','vencido')");
[$kVencido, $kVencidoN] = $kpi("SELECT COALESCE(SUM(importe),0), COUNT(*) FROM hue_tesoreria WHERE tipo='cobro' AND (estado='vencido' OR (estado='previsto' AND fecha_prevista < ?))", [$hoy]);
[$kCobradoMes, $kCobradoMesN] = $kpi("SELECT COALESCE(SUM(importe),0), COUNT(*) FROM hue_tesoreria WHERE tipo='cobro' AND estado='realizado' AND fecha_real >= ?", [date('Y-m-01')]);
$lim30   = date('Y-m-d', strtotime('+30 days'));
[$kNeto30] = $kpi("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0), COUNT(*)
                   FROM hue_tesoreria WHERE estado IN ('previsto','vencido') AND fecha_prevista <= ?", [$lim30]);

// ── Pendiente de cobro por cliente (top 8) ───────────────────────────────────
$porCliente = $pdo->query("SELECT cl.id, cl.name,
                                  SUM(t.importe) AS pendiente,
                                  SUM(CASE WHEN t.estado = 'vencido' OR t.fecha_prevista < '" . $hoy . "' THEN t.importe ELSE 0 END) AS vencido,
                                  MIN(t.fecha_prevista) AS proximo
                             " . hue_tes_from_sql() . "
                            WHERE t.tipo = 'cobro' AND t.estado IN ('previsto','vencido') AND cl.id IS NOT NULL
                            GROUP BY cl.id, cl.name
                            ORDER BY pendiente DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);

// ── Certificaciones facturadas en el core sin cobro registrado ───────────────
$certSinCobro = $pdo->query("SELECT ce.id, ce.numero, ce.fase, ce.importe, ce.factura_ref, ce.facturada_at, ce.obra_id, o.client_id, o.numero AS obra_numero
                               FROM hue_certificaciones ce
                               LEFT JOIN hue_obras o ON o.id = ce.obra_id
                              WHERE ce.estado = 'facturada'
                                AND NOT EXISTS (SELECT 1 FROM hue_tesoreria tx WHERE tx.certificacion_id = ce.id)
                              ORDER BY ce.fecha DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// ── Cash-flow mensual (realizado + previsto, 6 meses: 3 atrás + actual + 2) ──
$meses = []; $labels = [];
$mesesEs = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
for ($i = -3; $i <= 2; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01') . " $i months"));
    $meses[$m] = ['real' => 0.0, 'prev' => 0.0];
    $labels[] = $mesesEs[(int)date('n', strtotime($m . '-01'))] . ' ' . date('y', strtotime($m . '-01'));
}
foreach ($pdo->query("SELECT " . hue_sql_month_expr($pdo, 'fecha_real') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM hue_tesoreria WHERE estado='realizado' AND fecha_real IS NOT NULL GROUP BY m") as $r) {
    if (isset($meses[$r['m']])) $meses[$r['m']]['real'] = round((float)$r['neto'], 2);
}
foreach ($pdo->query("SELECT " . hue_sql_month_expr($pdo, 'fecha_prevista') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM hue_tesoreria WHERE estado IN ('previsto','vencido') GROUP BY m") as $r) {
    if (isset($meses[$r['m']])) $meses[$r['m']]['prev'] = round((float)$r['neto'], 2);
}
$chartCfg = [
    'chart' => ['type' => 'bar', 'height' => 250, 'stacked' => true, 'toolbar' => ['show' => false]],
    'series' => [
        ['name' => 'Realizado (neto)', 'data' => array_values(array_map(fn($x) => $x['real'], $meses))],
        ['name' => 'Previsto (neto)',  'data' => array_values(array_map(fn($x) => $x['prev'], $meses))],
    ],
    'xaxis' => ['categories' => $labels],
    'colors' => ['#10b981', '#94a3b8'],
    'plotOptions' => ['bar' => ['columnWidth' => '50%', 'borderRadius' => 3]],
    'dataLabels' => ['enabled' => false],
    'legend' => ['position' => 'top'],
];

// ── Avales y fianzas ─────────────────────────────────────────────────────────
$avales = $pdo->query("SELECT a.* FROM hue_avales a ORDER BY CASE a.estado WHEN 'activo' THEN 0 WHEN 'renovado' THEN 1 ELSE 2 END, a.fecha_vencimiento")->fetchAll(PDO::FETCH_ASSOC);
$kAvalVivo = 0.0;
foreach ($avales as $a) { if ($a['estado'] !== 'liberado') $kAvalVivo += (float)$a['importe']; }

ob_start(); ?>
<div id="hue-tes-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_chips($chips, $urlFn, '#hue-tes-region', 'router.php?view=hue_tesoreria') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('concepto', 'Concepto', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('importe', 'Importe', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('prevista', 'Prevista', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('real', 'Real', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-tes-region') ?>
        <?= hue_th_plain('Obra / origen') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(9, 'No hay movimientos que coincidan con los filtros.', 'wallet'); ?>
        <?php foreach ($rows as $r):
            $mid  = (int)$r['id'];
            $neg  = $r['tipo'] === 'pago';
            $estEf = hue_tes_estado_efectivo($r);
            $json = s(json_encode([
                'id' => $mid, 'tipo' => $r['tipo'], 'concepto' => $r['concepto'], 'importe' => $r['importe'],
                'fecha_prevista' => $r['fecha_prevista'], 'fecha_real' => $r['fecha_real'],
                'estado' => $r['estado'], 'obra_id' => $r['obra_id'], 'factura_id' => $r['factura_id'],
                'client_id' => $r['client_id'], 'certificacion_id' => $r['certificacion_id'], 'factura_ref' => $r['factura_ref'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2"><?= hue_badge(hue_tipos_tesoreria(), $r['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($r['concepto']) ?></td>
          <td class="px-3 py-2 text-[12px]"><?php if ($r['cli_id']): $cu = 'router.php?view=hue_cliente_detalle&id=' . (int)$r['cli_id'] . '&tab=cobros'; ?><a href="<?= s($cu) ?>" hx-get="<?= s($cu) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="hover:underline"><?= s((string)$r['cliente_nombre']) ?></a><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap text-primary">
            <?= ($neg ? '−' : '+') . hue_money($r['importe']) ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($r['estado'] !== 'realizado'): ?><?= hue_countdown_chip($r['fecha_prevista']) ?>
            <?php else: ?><span class="text-secondary text-[12px]"><?= s(hue_date_es($r['fecha_prevista'])) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?= $r['fecha_real'] ? s(hue_date_es($r['fecha_real'])) : '—' ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_tesoreria(), $estEf) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary">
            <?= $r['obra_id'] ? s(hue_obra_label((int)$r['obra_id'])) : '' ?>
            <?php if ($r['cert_numero']): ?><span class="block text-tertiary"><?= s($r['cert_numero']) ?></span><?php endif; ?>
            <?php if (!empty($r['factura_ref'])): ?><span class="block text-tertiary">Factura <?= s($r['factura_ref']) ?></span><?php endif; ?>
            <?php if ($r['factura_numero']): ?><span class="block text-tertiary">Fra. proveedor <?= s($r['factura_numero']) ?></span><?php endif; ?>
            <?php if (!$r['obra_id'] && !$r['factura_numero'] && !$r['cert_numero'] && empty($r['factura_ref'])): ?>—<?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] !== 'realizado'): ?>
            <button type="button" aria-label="Marcar cobrado o pagado" onclick="hueTes.realizar(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Marcar cobrado / pagado"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="circle-check" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <button type="button" aria-label="Editar movimiento" onclick='hueTes.edit(<?= $json ?>)' title="Editar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar movimiento" onclick="hueTes.del(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-tes-region', 'movimientos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = hue_obras_options(false);
$clientesOpt = hue_clients_options();
$certsOpt = [];
foreach ($pdo->query("SELECT ce.id, ce.numero, ce.fase, o.numero AS obra_numero FROM hue_certificaciones ce LEFT JOIN hue_obras o ON o.id = ce.obra_id ORDER BY ce.id DESC LIMIT 200") as $c) {
    $certsOpt[(int)$c['id']] = $c['numero'] . ' · ' . ($c['obra_numero'] ?: '') . ' · ' . $c['fase'];
}
$coreFacUrl = hue_core_facturacion_url();
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('wallet', 'Tesorería y cobros', 'Cobros previstos y realizados por cliente, obra y certificación; pagos y avales. Las facturas se emiten en la facturación del core.',
        '<a href="' . s($coreFacUrl) . '" hx-get="' . s($coreFacUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Facturación del core</a>'
        . hue_export_menu('router.php?view=hue_tesoreria&action=tes_export', ['q' => $q, 'tipo' => $tipo, 'est' => $est, 'cli' => $cliF ?: '', 'obra' => $obraF ?: ''])
        . '<button type="button" onclick="hueTes.nueva()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo cobro / pago</button>') ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $tesKpiUrl = static fn(array $p) => 'router.php?view=hue_tesoreria&' . http_build_query($p);
    $coreKpis = [
        ['id' => 'tesoreria_cobros_pendientes', 'label' => 'Pendiente de cobro', 'value' => hue_money($kCobros), 'hint' => $kCobrosN . ' cobro(s)', 'tone' => 'neutral', 'url' => $tesKpiUrl(['tipo' => 'cobro'])],
        ['id' => 'tesoreria_cobros_vencidos', 'label' => 'Cobros vencidos', 'value' => hue_money($kVencido), 'hint' => $kVencidoN . ' cobro(s)', 'tone' => $kVencidoN > 0 ? 'danger' : 'neutral', 'emphasis' => $kVencidoN > 0, 'url' => $tesKpiUrl(['tipo' => 'cobro', 'est' => 'vencido'])],
        ['id' => 'tesoreria_cobrado_mes', 'label' => 'Cobrado este mes', 'value' => hue_money($kCobradoMes), 'hint' => $kCobradoMesN . ' cobro(s)', 'tone' => 'success', 'url' => $tesKpiUrl(['tipo' => 'cobro', 'est' => 'realizado'])],
        ['id' => 'tesoreria_neto_30_dias', 'label' => 'Previsión neta 30 días', 'value' => hue_money($kNeto30), 'hint' => 'Cobros − pagos pendientes', 'tone' => $kNeto30 >= 0 ? 'success' : 'danger'],
    ];
    foreach ($coreKpis as $coreKpiCard) {
        if (!empty($coreKpiCard['url'])) {
            $coreKpiCard['href'] = $coreKpiCard['url'];
            $coreKpiCard['hx'] = ['get' => $coreKpiCard['url'], 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true'];
        }
        unset($coreKpiCard['url']);
        $coreKpiCard['surface'] = true;
        $coreKpiCard['density'] = 'compact';
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($coreKpiCard, $coreKpis);
    ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <p class="px-3.5 py-2.5 border-b border-secondary/10 text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="users" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Pendiente de cobro por cliente</p>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Cliente') ?><?= hue_th_plain('Pendiente', 'right') ?><?= hue_th_plain('Vencido', 'right') ?><?= hue_th_plain('Próximo') ?></tr></thead>
        <tbody>
          <?php if (!$porCliente) echo hue_empty(4, 'No hay cobros pendientes.', 'check-circle'); ?>
          <?php foreach ($porCliente as $pc): $pcUrl = 'router.php?view=hue_tesoreria&cli=' . (int)$pc['id']; ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><a href="<?= s($pcUrl) ?>" hx-get="<?= s($pcUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-medium hover:underline"><?= s((string)$pc['name']) ?></a></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(hue_money($pc['pendiente'])) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= (float)$pc['vencido'] > 0 ? '<span data-ds-accent="danger" data-ds-accent-role="text" class="font-semibold">' . s(hue_money($pc['vencido'])) . '</span>' : '<span class="text-secondary">—</span>' ?></td>
            <td class="px-3 py-2"><?= hue_countdown_chip($pc['proximo']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <p class="px-3.5 py-2.5 border-b border-secondary/10 text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="clipboard-check" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Certificaciones facturadas sin cobro registrado</p>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Certificación') ?><?= hue_th_plain('Factura (core)') ?><?= hue_th_plain('Base', 'right') ?><?= hue_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$certSinCobro) echo hue_empty(4, 'Todas las certificaciones facturadas tienen su cobro registrado.', 'check-circle'); ?>
          <?php foreach ($certSinCobro as $cs):
              $ivaDef = (float)hue_setting_get('hue_iva_def', 21);
              $pref = s(json_encode([
                  'tipo' => 'cobro', 'estado' => 'previsto', 'concepto' => 'Cobro ' . $cs['numero'] . ' · ' . $cs['fase'],
                  'importe' => number_format(round((float)$cs['importe'] * (1 + $ivaDef / 100), 2), 2, ',', ''),
                  'fecha_prevista' => date('Y-m-d', strtotime(($cs['facturada_at'] ?: date('Y-m-d')) . ' +30 days')),
                  'obra_id' => $cs['obra_id'], 'client_id' => $cs['client_id'], 'certificacion_id' => $cs['id'], 'factura_ref' => $cs['factura_ref'],
              ], JSON_UNESCAPED_UNICODE)); ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$cs['numero']) ?></span><span class="block text-[11px] text-secondary"><?= s((string)$cs['obra_numero']) ?> · <?= s((string)$cs['fase']) ?></span></td>
            <td class="px-3 py-2 font-mono text-[11.5px]"><?= s((string)($cs['factura_ref'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= s(hue_money($cs['importe'])) ?></td>
            <td class="px-3 py-2 text-right"><button type="button" onclick='hueTes.desdeCert(<?= $pref ?>)' class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Cobro</button></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/10 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Cash-flow mensual (neto realizado + previsto)</p>
    <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:250px"></div>
  </div>

  <form hx-get="router.php?view=hue_tesoreria" hx-target="#hue-tes-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar concepto, cliente, certificación o factura…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (hue_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="cli" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los clientes</option>
      <?php foreach ($clientesOpt as $cid => $cname): ?><option value="<?= (int)$cid ?>" <?= $cliF === (int)$cid ? 'selected' : '' ?>><?= s($cname) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- ── Avales y fianzas ─────────────────────────────────────────────────── -->
  <div class="flex items-center justify-between mt-6 mb-3">
    <h2 class="text-[14px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="shield-check" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Avales y fianzas
      <span class="text-[11.5px] font-medium text-secondary">(<?= hue_money($kAvalVivo) ?> comprometidos)</span>
    </h2>
    <button type="button" onclick="hueAval.nuevo()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo aval / fianza</button>
  </div>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th_plain('Tipo') ?>
        <?= hue_th_plain('Concepto') ?>
        <?= hue_th_plain('Entidad') ?>
        <?= hue_th_plain('Importe', 'right') ?>
        <?= hue_th_plain('Obra') ?>
        <?= hue_th_plain('Vencimiento') ?>
        <?= hue_th_plain('Estado') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$avales) echo hue_empty(8, 'No hay avales ni fianzas registrados.', 'shield'); ?>
        <?php foreach ($avales as $a):
            $aid   = (int)$a['id'];
            $ajson = s(json_encode([
                'id' => $aid, 'tipo' => $a['tipo'], 'concepto' => $a['concepto'], 'entidad' => $a['entidad'],
                'importe' => $a['importe'], 'obra_id' => $a['obra_id'],
                'fecha_vencimiento' => $a['fecha_vencimiento'], 'estado' => $a['estado'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20 <?= $a['estado'] === 'liberado' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><?= hue_badge(hue_tipos_aval(), $a['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($a['concepto']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($a['entidad'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= hue_money($a['importe']) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary"><?= $a['obra_id'] ? s(hue_obra_label((int)$a['obra_id'])) : '—' ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($a['estado'] === 'liberado'): ?><span class="text-secondary text-[12px]"><?= $a['fecha_vencimiento'] ? s(hue_date_es($a['fecha_vencimiento'])) : '—' ?></span>
            <?php else: ?><?= hue_countdown_chip($a['fecha_vencimiento']) ?><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_aval(), $a['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" aria-label="Editar o gestionar aval" onclick='hueAval.edit(<?= $ajson ?>)' title="Editar / renovar / liberar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar aval" onclick="hueAval.del(<?= $aid ?>, '<?= s(addslashes($a['concepto'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Modal movimiento -->
  <div id="hue-tes-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-tes-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-tes-form" class="core-pines-modal__form" onsubmit="return hueTes.submit(event)">
        <header class="core-pines-modal__header">
          <h3 id="hue-tes-modal-title" class="core-pines-modal__title">Nuevo movimiento</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar movimiento" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <input type="hidden" name="id">
        <input type="hidden" name="factura_id">
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= hue_label('Tipo', true) ?><select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Estado', true) ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="estado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Cobro 2ª certificación reforma Rambla Nova" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="concepto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Cliente') ?><select name="client_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin cliente —</option><?php foreach ($clientesOpt as $cid => $cname): ?><option value="<?= (int)$cid ?>"><?= s($cname) ?></option><?php endforeach; ?></select><p data-err="client_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Obra (opcional)') ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Certificación (opcional)') ?><select name="certificacion_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin certificación —</option><?php foreach ($certsOpt as $ceid => $celbl): ?><option value="<?= (int)$ceid ?>"><?= s($celbl) ?></option><?php endforeach; ?></select><p data-err="certificacion_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Nº factura del core') ?><input name="factura_ref" placeholder="Ej. F-2026-0142" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="factura_ref" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha prevista', true) ?><input name="fecha_prevista" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_prevista" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha real (si realizado)') ?><input name="fecha_real" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_real" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal aval -->
  <div id="hue-aval-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-aval-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-aval-form" class="core-pines-modal__form" onsubmit="return hueAval.submit(event)">
        <header class="core-pines-modal__header">
          <h3 id="hue-aval-modal-title" class="core-pines-modal__title">Nuevo aval / fianza</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar aval" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <input type="hidden" name="id">
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= hue_label('Tipo', true) ?><select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_tipos_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Estado', true) ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_estados_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p class="text-[10px] text-secondary mt-1">Renovar = «Renovado» + nueva fecha · Liberar = «Liberado».</p><p data-err="estado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Fianza 5% obra Rambla Nova" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="concepto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Entidad') ?><input name="entidad" placeholder="Ej. CaixaBank" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Obra (opcional)') ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de vencimiento') ?><input name="fecha_vencimiento" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_vencimiento" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-tesoreria">
(function () {
  if (window.__goTesInit) return; window.__goTesInit = true;
  var URL = 'router.php?view=hue_tesoreria';
  function reloadAll() {
    // La vista tiene datos fuera de la región (KPIs, chart, avales): recarga completa
    if (window.htmx) htmx.ajax('GET', URL, { target: '#main-content', swap: 'innerHTML' });
  }
  function wireModal(prefix, action, onDone) {
    var modal = function () { return document.getElementById('hue-' + prefix + '-modal'); };
    var form  = function () { return document.getElementById('hue-' + prefix + '-form'); };
    var clearErrs = function () { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); };
    return {
      modal: modal, form: form, clearErrs: clearErrs,
      open: function (title) {
        var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
        document.getElementById('hue-' + prefix + '-modal-title').textContent = title;
        if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="concepto"]' });
        if (window.lucide) lucide.createIcons();
      },
      fill: function (d, title, keys) {
        var f = form(); f.reset(); clearErrs();
        keys.forEach(function (k) { if (f.elements[k] && d[k] != null) f.elements[k].value = d[k]; });
        document.getElementById('hue-' + prefix + '-modal-title').textContent = title;
        if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="concepto"]' });
        if (window.lucide) lucide.createIcons();
      },
      close: function () { if (window.CorePines) window.CorePines.closeModal(modal()); },
      submit: function (e) {
        e.preventDefault(); clearErrs();
        huePost(URL + '&action=' + action, new FormData(form()), function (j) {
          if (j && j.ok) { if (window.CorePines) window.CorePines.closeModal(modal()); onDone(); }
          else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
            var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
          });
        });
        return false;
      }
    };
  }

  var tesM  = wireModal('tes', 'tes_save', reloadAll);
  var avalM = wireModal('aval', 'aval_save', reloadAll);

  window.hueTes = {
    nueva: function () { tesM.open('Nuevo cobro / pago'); },
    edit: function (d) { tesM.fill(d, 'Editar movimiento', ['id','tipo','concepto','importe','fecha_prevista','fecha_real','estado','obra_id','factura_id','client_id','certificacion_id','factura_ref']); },
    desdeCert: function (d) { tesM.fill(d, 'Cobro de certificación', ['tipo','concepto','importe','fecha_prevista','estado','obra_id','client_id','certificacion_id','factura_ref']); },
    close: tesM.close,
    submit: tesM.submit,
    realizar: function (id, concepto) {
      hueConfirm('Se marcará como COBRADO / PAGADO «' + concepto + '» con fecha real hoy.', function () {
        huePost(URL + '&action=tes_estado', { id: id, estado: 'realizado' }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { danger: false, title: 'Marcar realizado', okLabel: 'Marcar realizado' });
    },
    del: function (id, concepto) {
      hueConfirm('Se eliminará el movimiento «' + concepto + '».', function () {
        huePost(URL + '&action=tes_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar movimiento?' });
    }
  };

  window.hueAval = {
    nuevo: function () { avalM.open('Nuevo aval / fianza'); },
    edit: function (d) { avalM.fill(d, 'Editar aval / fianza', ['id','tipo','concepto','entidad','importe','obra_id','fecha_vencimiento','estado']); },
    close: avalM.close,
    submit: avalM.submit,
    del: function (id, concepto) {
      hueConfirm('Se eliminará el aval «' + concepto + '».', function () {
        huePost(URL + '&action=aval_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar aval?' });
    }
  };
})();
</script>
