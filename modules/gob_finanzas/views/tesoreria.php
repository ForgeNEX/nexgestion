<?php
/**
 * NEX Obras · gob_finanzas · D4 Tesorería (gobf_tesoreria).
 * Movimientos pago/cobro/depósito previstos, realizados y vencidos (con obra y
 * factura ligadas), KPIs (cobros pendientes, pagos previstos, neto a 30 días,
 * neto realizado), chart Apex de cash-flow mensual (realizado + previsto,
 * ventana de 6 meses) y sección de AVALES Y FIANZAS (gobf_aval_save/gobf_aval_delete,
 * estados activo/renovado/liberado, vencimiento con gob_countdown_chip).
 * Alta/edición de movimientos y avales en modal (fetch JSON con errores
 * inline). Búsqueda en vivo (?partial=table → #go-tes-region) y gobf_tes_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobf_ensure_schema($pdo);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.concepto LIKE ? OR f.numero LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gobf_tipos_tesoreria()[$tipo])) {
    $where .= ' AND t.tipo = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gobf_tipos_tesoreria()[$tipo]['label']];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobf_estados_tesoreria()[$est])) {
    $where .= ' AND t.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobf_estados_tesoreria()[$est]['label']];
}
$obraF = (int)($_GET['obra'] ?? 0);
if ($obraF > 0) {
    $where .= ' AND t.obra_id = ?'; $params[] = $obraF;
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . gob_obra_label($obraF)];
}
// Cliente/proveedor: gob_tesoreria no guarda esas columnas directamente (el
// origen ya viene de la factura ligada), se filtra vía factura_id → gob_facturas.
$clienteF = (int)($_GET['cliente'] ?? 0);
if ($clienteF > 0) {
    $where .= ' AND f.client_id = ?'; $params[] = $clienteF;
    $clienteRow = gob_fetch('clients', $clienteF);
    $chips[] = ['k' => 'cliente', 'label' => 'Cliente: ' . ($clienteRow['name'] ?? ('#' . $clienteF))];
}
$provF = (int)($_GET['proveedor'] ?? 0);
if ($provF > 0) {
    $where .= ' AND f.proveedor_id = ?'; $params[] = $provF;
    $provRow = gob_fetch('gob_proveedores', $provF);
    $chips[] = ['k' => 'proveedor', 'label' => 'Proveedor: ' . ($provRow['nombre'] ?? ('#' . $provF))];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('prevista', 'desc');
$sortMap = ['tipo' => 't.tipo', 'concepto' => 't.concepto', 'importe' => 't.importe',
            'prevista' => 't.fecha_prevista', 'real' => 't.fecha_real', 'estado' => 't.estado'];
$orderBy = ($sortMap[$sortCol] ?? 't.fecha_prevista') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_tesoreria t LEFT JOIN gob_facturas f ON f.id = t.factura_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.*, f.numero AS factura_numero FROM gob_tesoreria t
                     LEFT JOIN gob_facturas f ON f.id = t.factura_id
                     WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kCobros = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_tesoreria WHERE tipo='cobro' AND estado IN ('previsto','vencido')")->fetchColumn();
$kPagos  = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_tesoreria WHERE tipo='pago' AND estado IN ('previsto','vencido')")->fetchColumn();
$lim30   = date('Y-m-d', strtotime('+30 days'));
$kNeto30 = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0)
                               FROM gob_tesoreria WHERE estado IN ('previsto','vencido') AND fecha_prevista <= '" . $lim30 . "'")->fetchColumn();
$kNetoRe = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0)
                               FROM gob_tesoreria WHERE estado='realizado'")->fetchColumn();

// ── Cash-flow mensual (realizado + previsto, 6 meses: 3 atrás + actual + 2) ──
$meses = []; $labels = [];
$mesesEs = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
for ($i = -3; $i <= 2; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01') . " $i months"));
    $meses[$m] = ['real' => 0.0, 'prev' => 0.0];
    $labels[] = $mesesEs[(int)date('n', strtotime($m . '-01'))] . ' ' . date('y', strtotime($m . '-01'));
}
foreach ($pdo->query("SELECT " . gob_sql_month_expr($pdo, 'fecha_real') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM gob_tesoreria WHERE estado='realizado' AND fecha_real IS NOT NULL GROUP BY m") as $r) {
    if (isset($meses[$r['m']])) $meses[$r['m']]['real'] = round((float)$r['neto'], 2);
}
foreach ($pdo->query("SELECT " . gob_sql_month_expr($pdo, 'fecha_prevista') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM gob_tesoreria WHERE estado IN ('previsto','vencido') GROUP BY m") as $r) {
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
$avales = $pdo->query("SELECT a.* FROM gob_avales a ORDER BY CASE a.estado WHEN 'activo' THEN 0 WHEN 'renovado' THEN 1 ELSE 2 END, a.fecha_vencimiento")->fetchAll(PDO::FETCH_ASSOC);
$kAvalVivo = 0.0;
foreach ($avales as $a) { if ($a['estado'] !== 'liberado') $kAvalVivo += (float)$a['importe']; }

ob_start(); ?>
<div id="go-tes-region" data-url="<?= s($urlFn()) ?>">
  <?= gob_chips($chips, $urlFn, '#go-tes-region', 'router.php?view=gobf_tesoreria') ?>

  <div id="gobf-guide-tes-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th('concepto', 'Concepto', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th('importe', 'Importe', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th('prevista', 'Prevista', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th('real', 'Real', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= gob_th_plain('Obra / factura') ?>
        <?= gob_th_plain('Conciliado') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(9, 'No hay movimientos que coincidan con los filtros.', 'wallet'); ?>
        <?php foreach ($rows as $r):
            $mid  = (int)$r['id'];
            $neg  = $r['tipo'] === 'pago';
            $json = s(json_encode([
                'id' => $mid, 'tipo' => $r['tipo'], 'concepto' => $r['concepto'], 'importe' => $r['importe'],
                'fecha_prevista' => $r['fecha_prevista'], 'fecha_real' => $r['fecha_real'],
                'estado' => $r['estado'], 'obra_id' => $r['obra_id'], 'factura_id' => $r['factura_id'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><?= gob_badge(gobf_tipos_tesoreria(), $r['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($r['concepto']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap <?= $neg ? 'text-rose-600' : 'text-emerald-700' ?>">
            <?= ($neg ? '−' : '+') . gob_money($r['importe']) ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($r['estado'] === 'previsto'): ?><?= gob_countdown_chip($r['fecha_prevista']) ?>
            <?php else: ?><span class="text-secondary text-[12px]"><?= s(gob_date_es($r['fecha_prevista'])) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?= $r['fecha_real'] ? s(gob_date_es($r['fecha_real'])) : '—' ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobf_estados_tesoreria(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary">
            <?= $r['obra_id'] ? s(gob_obra_label((int)$r['obra_id'])) : '' ?>
            <?php if ($r['factura_numero']): ?><span class="block text-indigo-600"><?= s($r['factura_numero']) ?></span><?php endif; ?>
            <?php if (!$r['obra_id'] && !$r['factura_numero']): ?>—<?php endif; ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if (!empty($r['conciliado'])): ?>
            <button type="button" onclick="goTes.conciliar(<?= $mid ?>, 0)" title="Conciliado<?= !empty($r['conciliado_ref']) ? ' · ' . s($r['conciliado_ref']) : '' ?> — clic para revertir"
                    class="inline-flex items-center gap-1 text-emerald-600 text-[11.5px] font-medium hover:underline"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Sí</button>
            <?php else: ?>
            <button type="button" onclick="goTes.conciliar(<?= $mid ?>, 1)" title="Marcar conciliado manualmente"
                    class="inline-flex items-center gap-1 text-secondary text-[11.5px] hover:text-indigo-600"><i data-lucide="circle" class="w-3.5 h-3.5"></i>No</button>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] !== 'realizado'): ?>
            <button type="button" onclick="goTes.realizar(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Marcar realizado"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-emerald-600 hover:border-emerald-300"><i data-lucide="circle-check" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <button type="button" onclick='goTes.edit(<?= $json ?>)' title="Editar"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="goTes.del(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Eliminar"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-tes-region', 'movimientos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt    = gob_obras_options(false);
$clientesOpt = gob_clients_options();
$provsOpt    = $pdo->query("SELECT id, nombre FROM gob_proveedores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<div data-module-root="gob_finanzas" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('wallet', 'Tesorería', 'Cash-flow previsto y realizado, cobros/pagos y avales',
        '<button type="button" id="gobf-guide-tes-conciliacion" onclick="goTes.abrirConciliacion()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="scale" class="w-3.5 h-3.5"></i>Conciliación bancaria</button>'
        . '<span id="gobf-guide-tes-export">' . gob_export_menu('router.php?view=gobf_tesoreria&action=gobf_tes_export', ['q' => $q, 'tipo' => $tipo, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobf-guide-tes-nuevo" onclick="goTes.nueva()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo movimiento</button>'
        . gobf_guide_button('tesoreria')) ?>

  <div id="gobf-guide-tes-kpis"><?= gob_kpis([
      ['label' => 'Cobros pendientes', 'value' => gob_money($kCobros), 'color' => 'emerald', 'icon' => 'arrow-down-left'],
      ['label' => 'Pagos previstos', 'value' => gob_money($kPagos), 'color' => 'rose', 'icon' => 'arrow-up-right'],
      ['label' => 'Neto próximos 30 días', 'value' => gob_money($kNeto30), 'color' => $kNeto30 >= 0 ? 'emerald' : 'red', 'icon' => 'calendar-clock'],
      ['label' => 'Neto realizado acumulado', 'value' => gob_money($kNetoRe), 'color' => 'indigo', 'icon' => 'piggy-bank'],
  ]) ?></div>

  <div id="gobf-guide-tes-chart" class="bg-surface rounded-xl border border-slate-200 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-500"></i>Cash-flow mensual (neto realizado + previsto)</p>
    <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:250px"></div>
  </div>

  <form id="gobf-guide-tes-filtros" hx-get="router.php?view=gobf_tesoreria" hx-target="#go-tes-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar concepto o factura…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gobf_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobf_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="cliente" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los clientes</option>
      <?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>" <?= $clienteF === (int)$cid ? 'selected' : '' ?>><?= s($cn) ?></option><?php endforeach; ?>
    </select>
    <select name="proveedor" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los proveedores</option>
      <?php foreach ($provsOpt as $pid => $pn): ?><option value="<?= (int)$pid ?>" <?= $provF === (int)$pid ? 'selected' : '' ?>><?= s($pn) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- ── Avales y fianzas ─────────────────────────────────────────────────── -->
  <div id="gobf-guide-tes-avales" class="flex items-center justify-between mt-6 mb-3">
    <h2 class="text-[14px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="shield-check" class="w-4 h-4 text-indigo-500"></i>Avales y fianzas
      <span class="text-[11.5px] font-medium text-secondary">(<?= gob_money($kAvalVivo) ?> comprometidos)</span>
    </h2>
    <button type="button" onclick="goAval.nuevo()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo aval / fianza</button>
  </div>
  <div id="gobf-guide-tes-avales-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Tipo') ?>
        <?= gob_th_plain('Concepto') ?>
        <?= gob_th_plain('Entidad') ?>
        <?= gob_th_plain('Importe', 'right') ?>
        <?= gob_th_plain('Obra') ?>
        <?= gob_th_plain('Vencimiento') ?>
        <?= gob_th_plain('Estado') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$avales) echo gob_empty(8, 'No hay avales ni fianzas registrados.', 'shield'); ?>
        <?php foreach ($avales as $a):
            $aid   = (int)$a['id'];
            $ajson = s(json_encode([
                'id' => $aid, 'tipo' => $a['tipo'], 'concepto' => $a['concepto'], 'entidad' => $a['entidad'],
                'importe' => $a['importe'], 'obra_id' => $a['obra_id'],
                'fecha_vencimiento' => $a['fecha_vencimiento'], 'estado' => $a['estado'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $a['estado'] === 'liberado' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><?= gob_badge(gobf_tipos_aval(), $a['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($a['concepto']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($a['entidad'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= gob_money($a['importe']) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary"><?= $a['obra_id'] ? s(gob_obra_label((int)$a['obra_id'])) : '—' ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($a['estado'] === 'liberado'): ?><span class="text-secondary text-[12px]"><?= $a['fecha_vencimiento'] ? s(gob_date_es($a['fecha_vencimiento'])) : '—' ?></span>
            <?php else: ?><?= gob_countdown_chip($a['fecha_vencimiento']) ?><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobf_estados_aval(), $a['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='goAval.edit(<?= $ajson ?>)' title="Editar / renovar / liberar"
                    class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> inline-flex items-center justify-center w-7 h-7"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="goAval.del(<?= $aid ?>, '<?= s(addslashes($a['concepto'])) ?>')" title="Eliminar"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Modal movimiento -->
  <div id="go-tes-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="go-tes-form" class="p-5" onsubmit="return goTes.submit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="factura_id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-tes-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo movimiento</h3>
          <button type="button" onclick="goTes.close()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Tipo', true) ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Estado', true) ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="estado" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Cobro 2ª certificación reforma Asunción" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="concepto" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="importe" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra (opcional)') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha prevista', true) ?><input name="fecha_prevista" type="date" value="<?= date('Y-m-d') ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"><p data-err="fecha_prevista" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha real (si realizado)') ?><input name="fecha_real" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha_real" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goTes.close()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal aval -->
  <div id="go-aval-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="go-aval-form" class="p-5" onsubmit="return goAval.submit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-aval-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo aval / fianza</h3>
          <button type="button" onclick="goAval.close()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Tipo', true) ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_tipos_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Estado', true) ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_estados_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p class="text-[10px] text-secondary mt-1">Renovar = «Renovado» + nueva fecha · Liberar = «Liberado».</p><p data-err="estado" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Fianza 5% obra C/ Asunción" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="concepto" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Entidad') ?><input name="entidad" placeholder="Ej. CaixaBank" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="importe" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra (opcional)') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha de vencimiento') ?><input name="fecha_vencimiento" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha_vencimiento" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goAval.close()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal conciliación bancaria: importar extracto CSV + sugerencias de match -->
  <div id="go-conciliacion-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-3xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-[15px] font-bold text-slate-900 flex items-center gap-2"><i data-lucide="scale" class="w-4 h-4 text-indigo-500"></i>Conciliación bancaria</h3>
          <button type="button" onclick="goTes.closeConciliacion()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <!-- Aviso permanente: banner informativo sobrio, NO un toast (debe seguir
             visible mientras se usa la conciliación, no desaparecer solo). -->
        <div class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 mb-3">
          <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
          <p class="text-[11.5px] text-amber-900 leading-snug">
            <b>Función en desarrollo:</b> sin conexión bancaria directa, solo importación manual de CSV.
          </p>
        </div>
        <p class="text-[11.5px] text-secondary mb-3">Sube un extracto bancario en CSV con columnas <b>fecha;concepto;importe</b> (separador «;», fecha AAAA-MM-DD o DD/MM/AAAA). Por cada línea se sugieren movimientos de tesorería con importe y fecha dentro de las tolerancias de abajo — la conciliación es manual: confirma cada sugerencia.</p>
        <form hx-boost="false" id="go-extracto-form" onsubmit="return goTes.subirExtracto(event)" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2 mb-3">
          <div class="grow min-w-[200px]"><?= gob_label('Extracto CSV', true) ?><input type="file" name="extracto" accept=".csv,text/csv" required class="text-[12px] w-full"></div>
          <div class="w-[130px]"><?= gob_label('Tolerancia importe (€)') ?>
            <input name="tol_importe" inputmode="decimal" value="<?= s(number_format(gobf_conc_tol_importe(), 2, ',', '')) ?>" title="Diferencia máxima admitida entre el importe del extracto y el del movimiento"
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"></div>
          <div class="w-[120px]"><?= gob_label('Tolerancia fecha (días)') ?>
            <input name="tol_dias" type="number" min="0" max="365" step="1" value="<?= (int)gobf_conc_tol_dias() ?>" title="Días de diferencia máxima entre la fecha del extracto y la del movimiento"
                   class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"></div>
          <button type="submit" class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white bg-slate-900 hover:bg-slate-700 inline-flex items-center gap-1.5"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Analizar extracto</button>
        </form>
        <p class="text-[10.5px] text-secondary mb-3">Las tolerancias se guardan como ajuste de la empresa (<code>gobf_conc_tol_importe</code> / <code>gobf_conc_tol_dias</code>) y se reutilizan en el siguiente análisis.</p>
        <div id="go-extracto-result" class="space-y-2 max-h-[50vh] overflow-y-auto"></div>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobf-guide-steps-tesoreria">
window.gobfGuideSteps = window.gobfGuideSteps || {};
window.gobfGuideSteps.tesoreria = [
  { sel: null, title: 'Tesorería', text: 'Cobros y pagos previstos y realizados, con vencimiento y conciliación bancaria, más el control de avales y fianzas comprometidos.' },
  { sel: '#gobf-guide-tes-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Cobros pendientes, pagos previstos, el neto a 30 días vista y el neto realizado acumulado hasta hoy.' },
  { sel: '#gobf-guide-tes-chart', title: 'Cash-flow mensual', text: 'Compara, mes a mes, el neto ya realizado con el neto todavía previsto (cobros menos pagos), para anticipar meses con tensión de caja.' },
  { sel: '#gobf-guide-tes-filtros', title: 'Buscador y filtros', text: 'Busca por concepto o número de factura, y filtra por tipo de movimiento, estado, obra, cliente o proveedor.' },
  { sel: '#gobf-guide-tes-tabla', title: 'Movimientos', text: 'Cada fila es un cobro, pago o depósito previsto. La columna «Conciliado» indica si ya se ha casado manualmente con una línea del extracto bancario.' },
  { sel: '#go-tes-region tbody tr:first-child [title="Marcar realizado"]', title: 'Marcar realizado', text: 'Confirma que el movimiento ya se ha producido de verdad (con fecha real de hoy), separando lo previsto de lo efectivamente cobrado o pagado.' },
  { sel: '#gobf-guide-tes-nuevo', title: 'Nuevo movimiento', text: 'Registra manualmente un cobro, pago o depósito previsto, opcionalmente ligado a una obra.' },
  { sel: '#gobf-guide-tes-conciliacion', title: 'Conciliación bancaria', text: 'Sube un extracto bancario en CSV (fecha;concepto;importe) y el sistema sugiere qué movimientos de tesorería casan con cada línea, dentro de una tolerancia de importe y de días configurable. La conciliación es siempre manual: tú confirmas cada sugerencia.' },
  { sel: '#gobf-guide-tes-export', title: 'Exportar', text: 'Descarga el listado de movimientos (con los filtros aplicados) en Excel o PDF.' },
  { sel: '#gobf-guide-tes-avales', title: 'Avales y fianzas', text: 'Garantías comprometidas frente a clientes o entidades (avales, fianzas, garantías bancarias), con su vencimiento y estado: activo, renovado o liberado.' },
  { sel: '#gobf-guide-tes-avales-tabla tbody tr:first-child [title="Editar / renovar / liberar"]', title: 'Editar, renovar o liberar', text: 'Cambia el estado del aval: pasa a «Renovado» con una nueva fecha de vencimiento, o a «Liberado» cuando ya no está comprometido.' }
];
</script>
<?= gobf_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-tesoreria">
(function () {
  if (window.__goTesInit) return; window.__goTesInit = true;
  var URL = 'router.php?view=gobf_tesoreria';
  function reloadAll() {
    // La vista tiene datos fuera de la región (KPIs, chart, avales): recarga completa
    if (window.htmx) htmx.ajax('GET', URL, { target: '#main-content', swap: 'innerHTML' });
  }
  function wireModal(prefix, action, onDone) {
    var modal = function () { return document.getElementById('go-' + prefix + '-modal'); };
    var form  = function () { return document.getElementById('go-' + prefix + '-form'); };
    var clearErrs = function () { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); };
    return {
      modal: modal, form: form, clearErrs: clearErrs,
      open: function (title) {
        var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
        document.getElementById('go-' + prefix + '-modal-title').textContent = title;
        modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
      },
      fill: function (d, title, keys) {
        var f = form(); f.reset(); clearErrs();
        keys.forEach(function (k) { if (f.elements[k] && d[k] != null) f.elements[k].value = d[k]; });
        document.getElementById('go-' + prefix + '-modal-title').textContent = title;
        modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
      },
      close: function () { modal().classList.add('hidden'); },
      submit: function (e) {
        e.preventDefault(); clearErrs();
        gobPost(URL + '&action=' + action, new FormData(form()), function (j) {
          if (j && j.ok) { modal().classList.add('hidden'); onDone(); }
          else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
            var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
          });
        });
        return false;
      }
    };
  }

  var tesM  = wireModal('tes', 'gobf_tes_save', reloadAll);
  var avalM = wireModal('aval', 'gobf_aval_save', reloadAll);

  window.goTes = {
    nueva: function () { tesM.open('Nuevo movimiento'); },
    edit: function (d) { tesM.fill(d, 'Editar movimiento', ['id','tipo','concepto','importe','fecha_prevista','fecha_real','estado','obra_id','factura_id']); },
    close: tesM.close,
    submit: tesM.submit,
    realizar: function (id, concepto) {
      gobConfirm('Se marcará como REALIZADO «' + concepto + '» con fecha real hoy.', function () {
        gobPost(URL + '&action=gobf_tes_estado', { id: id, estado: 'realizado' }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { danger: false, title: 'Marcar realizado', okLabel: 'Marcar realizado' });
    },
    del: function (id, concepto) {
      gobConfirm('Se eliminará el movimiento «' + concepto + '».', function () {
        gobPost(URL + '&action=gobf_tes_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar movimiento?' });
    },
    conciliar: function (id, conciliar, ref) {
      gobPost(URL + '&action=gobf_tes_conciliar', { id: id, conciliar: conciliar, ref: ref || '' }, function (j) { if (j && j.ok !== false) reloadAll(); });
    },
    abrirConciliacion: function () {
      document.getElementById('go-extracto-result').innerHTML = '';
      document.getElementById('go-extracto-form').reset();
      document.getElementById('go-conciliacion-modal').classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    },
    closeConciliacion: function () { document.getElementById('go-conciliacion-modal').classList.add('hidden'); },
    subirExtracto: function (e) {
      e.preventDefault();
      var form = document.getElementById('go-extracto-form');
      var box = document.getElementById('go-extracto-result');
      box.innerHTML = '<span class="text-secondary text-[12px]">Analizando extracto…</span>';
      fetch(URL + '&action=gobf_tes_extracto_sugerir&ajax=1', { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) { box.innerHTML = '<span class="text-red-600 text-[12px]">' + ((j && j.msg) || 'Error al analizar el extracto.') + '</span>'; return; }
          var cab = '<p class="text-[11px] text-secondary">' + j.lineas.length + ' línea(s) · tolerancias aplicadas: ±' + j.tol_importe + ' € y ±' + j.tol_dias + ' días.</p>';
          if (!j.lineas.length) { box.innerHTML = '<p class="text-[12px] text-secondary">El extracto no contiene líneas reconocibles.</p>'; return; }
          box.innerHTML = cab + j.lineas.map(function (l) {
            var sug = l.sugerencias.length
              ? l.sugerencias.map(function (s) {
                  return '<button type="button" onclick="goTes.conciliarSugerencia(' + s.id + ', this)" '
                    + 'class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700 text-[11.5px] font-medium hover:bg-emerald-100 mr-1 mb-1">'
                    + '<i data-lucide="link" class="w-3 h-3"></i>' + s.tipo + ' ' + s.importe_fmt + ' · ' + s.fecha_fmt + (s.factura_numero ? ' · ' + s.factura_numero : '') + ' (Δ' + s.dias_diferencia + 'd)</button>';
                }).join('')
              : '<span class="text-[11.5px] text-secondary">Sin sugerencias.</span>';
            return '<div class="border border-slate-200 rounded-lg p-2.5">'
              + '<p class="text-[12px] font-medium">' + l.fecha_fmt + ' · ' + (l.concepto || 'Sin concepto') + ' <span class="tabular-nums font-semibold">' + l.importe_fmt + '</span></p>'
              + '<div class="mt-1.5">' + sug + '</div></div>';
          }).join('');
          if (window.lucide) lucide.createIcons();
        })
        .catch(function () { box.innerHTML = '<span class="text-red-600 text-[12px]">Error de red.</span>'; });
      return false;
    },
    conciliarSugerencia: function (movId, btn) {
      gobPost(URL + '&action=gobf_tes_conciliar', { id: movId, conciliar: 1, ref: 'Extracto importado' }, function (j) {
        if (j && j.ok) { btn.outerHTML = '<span class="text-emerald-600 text-[11.5px] font-medium inline-flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i>Conciliado</span>'; if (window.lucide) lucide.createIcons(); }
      });
    }
  };

  window.goAval = {
    nuevo: function () { avalM.open('Nuevo aval / fianza'); },
    edit: function (d) { avalM.fill(d, 'Editar aval / fianza', ['id','tipo','concepto','entidad','importe','obra_id','fecha_vencimiento','estado']); },
    close: avalM.close,
    submit: avalM.submit,
    del: function (id, concepto) {
      gobConfirm('Se eliminará el aval «' + concepto + '».', function () {
        gobPost(URL + '&action=gobf_aval_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar aval?' });
    }
  };
})();
</script>
