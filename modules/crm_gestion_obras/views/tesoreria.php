<?php
/**
 * CORECONS · D4 Tesorería (obras_tesoreria).
 * Movimientos pago/cobro/depósito previstos, realizados y vencidos (con obra y
 * factura ligadas), KPIs (cobros pendientes, pagos previstos, neto a 30 días,
 * neto realizado), chart Apex de cash-flow mensual (realizado + previsto,
 * ventana de 6 meses) y sección de AVALES Y FIANZAS (aval_save/aval_delete,
 * estados activo/renovado/liberado, vencimiento con go_countdown_chip).
 * Alta/edición de movimientos y avales en modal (fetch JSON con errores
 * inline). Búsqueda en vivo (?partial=table → #go-tes-region) y tes_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.concepto LIKE ? OR f.numero LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(go_tipos_tesoreria()[$tipo])) {
    $where .= ' AND t.tipo = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . go_tipos_tesoreria()[$tipo]['label']];
}
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_tesoreria()[$est])) {
    $where .= ' AND t.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_tesoreria()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('prevista', 'desc');
$sortMap = ['tipo' => 't.tipo', 'concepto' => 't.concepto', 'importe' => 't.importe',
            'prevista' => 't.fecha_prevista', 'real' => 't.fecha_real', 'estado' => 't.estado'];
$orderBy = ($sortMap[$sortCol] ?? 't.fecha_prevista') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_tesoreria t LEFT JOIN go_facturas f ON f.id = t.factura_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.*, f.numero AS factura_numero FROM go_tesoreria t
                     LEFT JOIN go_facturas f ON f.id = t.factura_id
                     WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kCobros = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM go_tesoreria WHERE tipo='cobro' AND estado IN ('previsto','vencido')")->fetchColumn();
$kPagos  = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM go_tesoreria WHERE tipo='pago' AND estado IN ('previsto','vencido')")->fetchColumn();
$lim30   = date('Y-m-d', strtotime('+30 days'));
$kNeto30 = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0)
                               FROM go_tesoreria WHERE estado IN ('previsto','vencido') AND fecha_prevista <= '" . $lim30 . "'")->fetchColumn();
$kNetoRe = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0)
                               FROM go_tesoreria WHERE estado='realizado'")->fetchColumn();

// ── Cash-flow mensual (realizado + previsto, 6 meses: 3 atrás + actual + 2) ──
$meses = []; $labels = [];
$mesesEs = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
for ($i = -3; $i <= 2; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01') . " $i months"));
    $meses[$m] = ['real' => 0.0, 'prev' => 0.0];
    $labels[] = $mesesEs[(int)date('n', strtotime($m . '-01'))] . ' ' . date('y', strtotime($m . '-01'));
}
foreach ($pdo->query("SELECT " . go_sql_month_expr($pdo, 'fecha_real') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM go_tesoreria WHERE estado='realizado' AND fecha_real IS NOT NULL GROUP BY m") as $r) {
    if (isset($meses[$r['m']])) $meses[$r['m']]['real'] = round((float)$r['neto'], 2);
}
foreach ($pdo->query("SELECT " . go_sql_month_expr($pdo, 'fecha_prevista') . " AS m, SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END) AS neto
                      FROM go_tesoreria WHERE estado IN ('previsto','vencido') GROUP BY m") as $r) {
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
$avales = $pdo->query("SELECT a.* FROM go_avales a ORDER BY CASE a.estado WHEN 'activo' THEN 0 WHEN 'renovado' THEN 1 ELSE 2 END, a.fecha_vencimiento")->fetchAll(PDO::FETCH_ASSOC);
$kAvalVivo = 0.0;
foreach ($avales as $a) { if ($a['estado'] !== 'liberado') $kAvalVivo += (float)$a['importe']; }

ob_start(); ?>
<div id="go-tes-region" data-url="<?= s($urlFn()) ?>">
  <?= go_chips($chips, $urlFn, '#go-tes-region', 'router.php?view=obras_tesoreria') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th('concepto', 'Concepto', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th('importe', 'Importe', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th('prevista', 'Prevista', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th('real', 'Real', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-tes-region') ?>
        <?= go_th_plain('Obra / factura') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(8, 'No hay movimientos que coincidan con los filtros.', 'wallet'); ?>
        <?php foreach ($rows as $r):
            $mid  = (int)$r['id'];
            $neg  = $r['tipo'] === 'pago';
            $json = s(json_encode([
                'id' => $mid, 'tipo' => $r['tipo'], 'concepto' => $r['concepto'], 'importe' => $r['importe'],
                'fecha_prevista' => $r['fecha_prevista'], 'fecha_real' => $r['fecha_real'],
                'estado' => $r['estado'], 'obra_id' => $r['obra_id'], 'factura_id' => $r['factura_id'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2"><?= go_badge(go_tipos_tesoreria(), $r['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($r['concepto']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap text-primary">
            <?= ($neg ? '−' : '+') . go_money($r['importe']) ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($r['estado'] === 'previsto'): ?><?= go_countdown_chip($r['fecha_prevista']) ?>
            <?php else: ?><span class="text-secondary text-[12px]"><?= s(go_date_es($r['fecha_prevista'])) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?= $r['fecha_real'] ? s(go_date_es($r['fecha_real'])) : '—' ?></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_tesoreria(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary">
            <?= $r['obra_id'] ? s(go_obra_label((int)$r['obra_id'])) : '' ?>
            <?php if ($r['factura_numero']): ?><span class="block text-tertiary"><?= s($r['factura_numero']) ?></span><?php endif; ?>
            <?php if (!$r['obra_id'] && !$r['factura_numero']): ?>—<?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] !== 'realizado'): ?>
            <button type="button" aria-label="Marcar realizado" onclick="goTes.realizar(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Marcar realizado"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="circle-check" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <button type="button" aria-label="Editar movimiento" onclick='goTes.edit(<?= $json ?>)' title="Editar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar movimiento" onclick="goTes.del(<?= $mid ?>, '<?= s(addslashes($r['concepto'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-tes-region', 'movimientos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = go_obras_options(false);
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('wallet', 'Tesorería', 'Cash-flow previsto y realizado, cobros/pagos y avales',
        go_export_menu('router.php?view=obras_tesoreria&action=tes_export', ['q' => $q, 'tipo' => $tipo, 'est' => $est])
        . '<button type="button" onclick="goTes.nueva()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo movimiento</button>') ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $coreKpis = [
        ['id' => 'tesoreria_cobros_pendientes', 'label' => 'Cobros pendientes', 'value' => go_money($kCobros), 'tone' => 'neutral'],
        ['id' => 'tesoreria_pagos_previstos', 'label' => 'Pagos previstos', 'value' => go_money($kPagos), 'tone' => 'neutral'],
        ['id' => 'tesoreria_neto_30_dias', 'label' => 'Neto próximos 30 días', 'value' => go_money($kNeto30), 'tone' => $kNeto30 >= 0 ? 'success' : 'danger', 'emphasis' => true],
        ['id' => 'tesoreria_neto_realizado', 'label' => 'Neto realizado acumulado', 'value' => go_money($kNetoRe), 'tone' => 'neutral'],
    ];
    foreach ($coreKpis as $coreKpiCard) {
        $coreKpiCard['surface'] = true;
        $coreKpiCard['density'] = 'compact';
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($coreKpiCard, $coreKpis);
    ?>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/10 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Cash-flow mensual (neto realizado + previsto)</p>
    <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:250px"></div>
  </div>

  <form hx-get="router.php?view=obras_tesoreria" hx-target="#go-tes-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar concepto o factura…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (go_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- ── Avales y fianzas ─────────────────────────────────────────────────── -->
  <div class="flex items-center justify-between mt-6 mb-3">
    <h2 class="text-[14px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="shield-check" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Avales y fianzas
      <span class="text-[11.5px] font-medium text-secondary">(<?= go_money($kAvalVivo) ?> comprometidos)</span>
    </h2>
    <button type="button" onclick="goAval.nuevo()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo aval / fianza</button>
  </div>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th_plain('Tipo') ?>
        <?= go_th_plain('Concepto') ?>
        <?= go_th_plain('Entidad') ?>
        <?= go_th_plain('Importe', 'right') ?>
        <?= go_th_plain('Obra') ?>
        <?= go_th_plain('Vencimiento') ?>
        <?= go_th_plain('Estado') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$avales) echo go_empty(8, 'No hay avales ni fianzas registrados.', 'shield'); ?>
        <?php foreach ($avales as $a):
            $aid   = (int)$a['id'];
            $ajson = s(json_encode([
                'id' => $aid, 'tipo' => $a['tipo'], 'concepto' => $a['concepto'], 'entidad' => $a['entidad'],
                'importe' => $a['importe'], 'obra_id' => $a['obra_id'],
                'fecha_vencimiento' => $a['fecha_vencimiento'], 'estado' => $a['estado'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20 <?= $a['estado'] === 'liberado' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><?= go_badge(go_tipos_aval(), $a['tipo']) ?></td>
          <td class="px-3 py-2 font-medium"><?= s($a['concepto']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($a['entidad'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= go_money($a['importe']) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary"><?= $a['obra_id'] ? s(go_obra_label((int)$a['obra_id'])) : '—' ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($a['estado'] === 'liberado'): ?><span class="text-secondary text-[12px]"><?= $a['fecha_vencimiento'] ? s(go_date_es($a['fecha_vencimiento'])) : '—' ?></span>
            <?php else: ?><?= go_countdown_chip($a['fecha_vencimiento']) ?><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= go_badge(go_estados_aval(), $a['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" aria-label="Editar o gestionar aval" onclick='goAval.edit(<?= $ajson ?>)' title="Editar / renovar / liberar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar aval" onclick="goAval.del(<?= $aid ?>, '<?= s(addslashes($a['concepto'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Modal movimiento -->
  <div id="go-tes-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-tes-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-tes-form" class="core-pines-modal__form" onsubmit="return goTes.submit(event)">
        <header class="core-pines-modal__header">
          <h3 id="go-tes-modal-title" class="core-pines-modal__title">Nuevo movimiento</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar movimiento" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <input type="hidden" name="id">
        <input type="hidden" name="factura_id">
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Tipo', true) ?><select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_tipos_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Estado', true) ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_estados_tesoreria() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="estado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Cobro 2ª certificación reforma Asunción" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="concepto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Obra (opcional)') ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha prevista', true) ?><input name="fecha_prevista" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_prevista" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha real (si realizado)') ?><input name="fecha_real" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_real" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal aval -->
  <div id="go-aval-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-aval-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-aval-form" class="core-pines-modal__form" onsubmit="return goAval.submit(event)">
        <header class="core-pines-modal__header">
          <h3 id="go-aval-modal-title" class="core-pines-modal__title">Nuevo aval / fianza</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar aval" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <input type="hidden" name="id">
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Tipo', true) ?><select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_tipos_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="tipo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Estado', true) ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_estados_aval() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p class="text-[10px] text-secondary mt-1">Renovar = «Renovado» + nueva fecha · Liberar = «Liberado».</p><p data-err="estado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Fianza 5% obra C/ Asunción" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="concepto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Entidad') ?><input name="entidad" placeholder="Ej. CaixaBank" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= go_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Obra (opcional)') ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha de vencimiento') ?><input name="fecha_vencimiento" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_vencimiento" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-tesoreria">
(function () {
  if (window.__goTesInit) return; window.__goTesInit = true;
  var URL = 'router.php?view=obras_tesoreria';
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
        if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="concepto"]' });
        if (window.lucide) lucide.createIcons();
      },
      fill: function (d, title, keys) {
        var f = form(); f.reset(); clearErrs();
        keys.forEach(function (k) { if (f.elements[k] && d[k] != null) f.elements[k].value = d[k]; });
        document.getElementById('go-' + prefix + '-modal-title').textContent = title;
        if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="concepto"]' });
        if (window.lucide) lucide.createIcons();
      },
      close: function () { if (window.CorePines) window.CorePines.closeModal(modal()); },
      submit: function (e) {
        e.preventDefault(); clearErrs();
        goPost(URL + '&action=' + action, new FormData(form()), function (j) {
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

  window.goTes = {
    nueva: function () { tesM.open('Nuevo movimiento'); },
    edit: function (d) { tesM.fill(d, 'Editar movimiento', ['id','tipo','concepto','importe','fecha_prevista','fecha_real','estado','obra_id','factura_id']); },
    close: tesM.close,
    submit: tesM.submit,
    realizar: function (id, concepto) {
      goConfirm('Se marcará como REALIZADO «' + concepto + '» con fecha real hoy.', function () {
        goPost(URL + '&action=tes_estado', { id: id, estado: 'realizado' }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { danger: false, title: 'Marcar realizado', okLabel: 'Marcar realizado' });
    },
    del: function (id, concepto) {
      goConfirm('Se eliminará el movimiento «' + concepto + '».', function () {
        goPost(URL + '&action=tes_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar movimiento?' });
    }
  };

  window.goAval = {
    nuevo: function () { avalM.open('Nuevo aval / fianza'); },
    edit: function (d) { avalM.fill(d, 'Editar aval / fianza', ['id','tipo','concepto','entidad','importe','obra_id','fecha_vencimiento','estado']); },
    close: avalM.close,
    submit: avalM.submit,
    del: function (id, concepto) {
      goConfirm('Se eliminará el aval «' + concepto + '».', function () {
        goPost(URL + '&action=aval_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadAll(); });
      }, { title: '¿Eliminar aval?' });
    }
  };
})();
</script>
