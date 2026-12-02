<?php
/**
 * NEX Obras · gob_finanzas · D4 Facturación (gobf_facturas).
 * Tabs EMITIDAS (a cliente) / RECIBIDAS (de proveedor) con contadores.
 * Columnas: nº, cliente/proveedor, obra, base, IVA, total, forma de pago,
 * estado (emitida/pagada/vencida/rectificada) y vencimiento con chip de
 * cuenta atrás (gob_countdown_chip). Acciones: PDF (gobf_fac_pdf), editar
 * (factura_form), marcar pagada / revertir (gobf_fac_estado — imputa coste real y
 * mueve tesorería), rectificar (gobf_fac_rectificar → R- negativa ligada) y
 * eliminar. KPIs por dirección, filtros con chips, búsqueda en vivo
 * (?partial=table → #go-fac-region) y export gobf_fac_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobf_ensure_schema($pdo);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$permissionGroupId = isset($current_group_id) ? (int)$current_group_id : null;
$canFacturasAction = static fn(string $permission): bool => isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_finanzas', 'gobf_facturas.' . $permission, $permissionGroupId);
$canFormSave = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_finanzas', 'gobf_factura_form.editar', $permissionGroupId);
$canEdit = $canFacturasAction('editar');
$canDelete = $canFacturasAction('eliminar');
$canExport = $canFacturasAction('exportar');

$dir = (string)($_GET['dir'] ?? 'emitida');
if (!isset(gobf_direcciones_factura()[$dir])) $dir = 'emitida';
$esEmitidas = $dir === 'emitida';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table', 'dir' => $dir], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = 'f.direccion = ?'; $params = [$dir]; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (f.numero LIKE ? OR f.concepto LIKE ? OR c.name LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobf_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobf_estados_factura()[$est]['label']];
}
$obraF = (int)($_GET['obra'] ?? 0);
if ($obraF > 0) {
    $where .= ' AND f.obra_id = ?'; $params[] = $obraF;
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . gob_obra_label($obraF)];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['numero' => 'f.numero', 'tercero' => $esEmitidas ? 'c.name' : 'p.nombre', 'base' => 'f.base',
            'total' => 'f.total', 'estado' => 'f.estado', 'fecha' => 'f.fecha', 'vence' => 'f.vencimiento'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$joins = 'LEFT JOIN clients c ON c.id = f.client_id LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id';
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_facturas f $joins WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, c.name AS cliente, p.nombre AS proveedor, pe.numero AS pedido_numero,
                            (SELECT COUNT(*) FROM gob_factura_documentos fd WHERE fd.factura_id = f.id) AS n_docs
                     FROM gob_facturas f $joins
                     LEFT JOIN gob_pedidos pe ON pe.id = f.pedido_id
                     WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Counts de tabs + KPIs de la dirección activa ─────────────────────────────
$counts = $pdo->query('SELECT direccion, COUNT(*) AS n FROM gob_facturas GROUP BY direccion')->fetchAll(PDO::FETCH_KEY_PAIR);
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion=? AND estado IN ('emitida','vencida')");
$stk->execute([$dir]); $kPend = (float)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COUNT(*) FROM gob_facturas WHERE direccion=? AND estado='vencida'");
$stk->execute([$dir]); $kVenc = (int)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion=? AND estado='pagada'");
$stk->execute([$dir]); $kPag = (float)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion=? AND estado != 'rectificada'");
$stk->execute([$dir]); $kTot = (float)$stk->fetchColumn();

ob_start(); ?>
<div id="go-fac-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobf-guide-fac-kpis"><?= gob_kpis([
      ['label' => $esEmitidas ? 'Pendiente de cobro' : 'Pendiente de pago', 'value' => gob_money($kPend), 'color' => 'amber', 'icon' => 'hourglass', 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q'])],
      ['label' => 'Vencidas', 'value' => $kVenc, 'color' => 'red', 'icon' => 'calendar-x', 'url' => $urlFn(['est' => 'vencida', 'p' => 1], ['q'])],
      ['label' => $esEmitidas ? 'Cobrado' : 'Pagado', 'value' => gob_money($kPag), 'color' => 'emerald', 'icon' => 'circle-check', 'url' => $urlFn(['est' => 'pagada', 'p' => 1], ['q'])],
      ['label' => 'Total facturado (neto)', 'value' => gob_money($kTot), 'color' => 'indigo', 'icon' => 'euro'],
  ], '#go-fac-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-fac-region', 'router.php?view=gobf_facturas&dir=' . $dir) ?>

  <div id="gobf-guide-fac-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th('tercero', $esEmitidas ? 'Cliente' : 'Proveedor', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th_plain('Obra') ?>
        <?= gob_th('base', 'Base', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th_plain('IVA', 'right') ?>
        <?= gob_th('total', 'Total', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th_plain('Forma') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th('vence', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay facturas ' . ($esEmitidas ? 'emitidas' : 'recibidas') . ' que coincidan.', 'receipt'); ?>
        <?php foreach ($rows as $r):
            $fid     = (int)$r['id'];
            $editUrl = 'router.php?view=gobf_factura_form&id=' . $fid;
            $esRect  = !empty($r['rectifica_id']);
            $cerrada = in_array($r['estado'], ['pagada', 'rectificada'], true); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'rectificada' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2 font-semibold whitespace-nowrap <?= $esRect ? 'text-violet-700' : 'text-indigo-700' ?>">
            <?= s($r['numero']) ?>
            <?php if (!empty($r['certificacion_id'])): ?><span class="block text-[10.5px] font-normal text-secondary">Certificación</span><?php endif; ?>
            <?php if ($r['pedido_numero']): ?><span class="block text-[10.5px] font-normal text-secondary">Pedido <?= s($r['pedido_numero']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s((string)($esEmitidas ? ($r['cliente'] ?? '—') : ($r['proveedor'] ?? '—'))) ?>
            <?php if (!empty($r['concepto'])): ?><span class="block text-[11px] text-secondary truncate max-w-[240px]" title="<?= s($r['concepto']) ?>"><?= s($r['concepto']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-[12px]"><?= $r['obra_id'] ? s(gob_obra_label((int)$r['obra_id'])) : '<span class="text-secondary">—</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap"><?= gob_money($r['base']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap text-secondary"><?= gob_money($r['iva']) ?> <span class="text-[10.5px]">(<?= gob_pct($r['iva_pct'], 0) ?>)</span></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap <?= (float)$r['total'] < 0 ? 'text-red-600' : '' ?>"><?= gob_money($r['total']) ?></td>
          <td class="px-3 py-2 text-[12px]"><?= s(gob_formas_pago()[$r['forma_pago']]['label'] ?? $r['forma_pago']) ?>
            <?php if (!empty($r['condicion_pago'])): ?><span class="block text-[10.5px] text-secondary"><?= s(gobf_condiciones_pago()[$r['condicion_pago']]['label'] ?? $r['condicion_pago']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobf_estados_factura(), $r['estado']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($r['estado'] === 'pagada'): ?><span class="text-[11.5px] text-emerald-600 font-medium"><?= s(gob_date_es($r['pagada_at'] ?: $r['fecha'])) ?></span>
            <?php elseif ($r['vencimiento'] && $r['estado'] !== 'rectificada'): ?><?= gob_countdown_chip($r['vencimiento']) ?>
            <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($canExport): ?>
            <a href="router.php?view=gobf_facturas&action=gobf_fac_pdf&id=<?= $fid ?>" hx-boost="false" target="_blank" title="Factura PDF"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="file-text" class="w-3.5 h-3.5"></i></a>
            <?php endif; ?>
            <?php if (!$esEmitidas): ?>
            <button type="button" onclick='goFacDoc.open(<?= $fid ?>, <?= s(json_encode($r['numero'])) ?>)' title="Justificante / factura original (<?= (int)$r['n_docs'] ?>)"
                    class="relative <?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>">
              <i data-lucide="paperclip" class="w-3.5 h-3.5"></i>
              <?php if ((int)$r['n_docs'] > 0): ?><span class="absolute -top-1.5 -right-1.5 min-w-[15px] h-[15px] px-0.5 rounded-full bg-indigo-600 text-white text-[9px] font-bold flex items-center justify-center"><?= (int)$r['n_docs'] ?></span><?php endif; ?>
            </button>
            <?php endif; ?>
            <?php if ($canEdit && !$cerrada): ?>
            <button type="button" onclick="goFac.pagar(<?= $fid ?>, '<?= s(addslashes($r['numero'])) ?>', <?= $esEmitidas ? "'emitida'" : "'recibida'" ?>)" title="Marcar pagada"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="circle-check" class="w-3.5 h-3.5"></i></button>
            <a href="<?= s($editUrl) ?>" hx-get="<?= s($editUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
            <?php endif; ?>
            <?php if ($canEdit && $r['estado'] !== 'rectificada' && !$esRect): ?>
            <button type="button" onclick="goFac.rectificar(<?= $fid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Rectificar (R- negativa)"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="undo-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php if ($canDelete && $r['estado'] !== 'pagada'): ?>
            <button type="button" onclick="goFac.del(<?= $fid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-fac-region', 'facturas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt   = gob_obras_options(false);
$clientesOpt = gob_clients_options();

// ── Contratos de mantenimiento (facturación recurrente) ──────────────────────
$contratos = $pdo->query("SELECT cm.*, c.name AS cliente FROM gob_contratos_mantenimiento cm
                          LEFT JOIN clients c ON c.id = cm.client_id ORDER BY cm.activo DESC, cm.proxima_fecha")->fetchAll(PDO::FETCH_ASSOC);
// Contratos con auto_generar=1 y ciclo ya vencido: cola del botón «Generar todas
// las pendientes» (NO hay cron: la ejecución es siempre bajo demanda).
$autoPendientes = count(gobf_contratos_auto_pendientes($pdo));

// ── Facturas vencidas pendientes de cobro (para el botón de recordatorios) ──
$stVenc = $pdo->prepare("SELECT COUNT(*) FROM gob_facturas WHERE direccion='emitida' AND estado IN ('emitida','vencida') AND vencimiento IS NOT NULL AND vencimiento < ?");
$stVenc->execute([date('Y-m-d')]);
$kVencidasCobro = (int)$stVenc->fetchColumn();
?>
<div data-module-root="gob_finanzas" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('receipt', 'Facturación', 'Facturas emitidas a cliente y recibidas de proveedor',
        ($canEdit && $kVencidasCobro > 0
          ? '<button type="button" id="gobf-guide-fac-recordatorios" onclick="goFac.recordatorios(' . $kVencidasCobro . ')" class="' . s(ui_button_classes('secondary', 'sm')) . ' inline-flex"><i data-lucide="bell" class="w-3.5 h-3.5"></i>Recordatorios (' . $kVencidasCobro . ')</button>'
          : '')
        . ($canExport ? '<form method="POST" action="router.php?view=gobf_facturas&action=gobf_fac_export_contable" hx-boost="false" target="_blank" class="inline" id="gobf-guide-fac-contable">'
          . '<input type="hidden" name="dir" value="' . s($dir) . '"><input type="hidden" name="period" value="all">'
          . '<button type="submit" class="' . s(ui_button_classes('secondary', 'sm')) . ' inline-flex" title="CSV con fecha, número, cliente/NIF, base, IVA y total — listo para importar en contabilidad externa"><i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>Export contable</button></form>' : '')
        . ($canExport ? '<span id="gobf-guide-fac-export">' . gob_export_menu('router.php?view=gobf_facturas&action=gobf_fac_export', ['dir' => $dir, 'q' => $q, 'est' => $est]) . '</span>' : '')
        . ($canFormSave ? '<span id="gobf-guide-fac-nueva">' . gob_btn('router.php?view=gobf_factura_form&dir=' . $dir, 'plus', 'Nueva factura') . '</span>' : '')
        . gobf_guide_button('facturas')) ?>

  <div id="gobf-guide-fac-tabs"><?= gob_tabs([
      'emitida'  => ['label' => 'Emitidas',  'icon' => 'arrow-up-right',   'count' => (int)($counts['emitida'] ?? 0),  'url' => 'router.php?view=gobf_facturas&dir=emitida'],
      'recibida' => ['label' => 'Recibidas', 'icon' => 'arrow-down-left',  'count' => (int)($counts['recibida'] ?? 0), 'url' => 'router.php?view=gobf_facturas&dir=recibida'],
  ], $dir) ?></div>

  <form id="gobf-guide-fac-filtros" hx-get="router.php?view=gobf_facturas" hx-target="#go-fac-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="dir" value="<?= s($dir) ?>">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, concepto o <?= $esEmitidas ? 'cliente' : 'proveedor' ?>…" aria-label="Buscar facturas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3">
    </div>
    <select name="est" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobf_estados_factura() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- ── Contratos de mantenimiento (facturación recurrente) ────────────────── -->
  <div id="gobf-guide-fac-contratos" class="flex items-center justify-between mt-6 mb-3">
    <h2 class="text-[14px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="repeat" class="w-4 h-4 text-indigo-500"></i>Contratos de mantenimiento
      <span class="text-[11.5px] font-medium text-secondary">(facturación recurrente, emisión bajo demanda)</span>
    </h2>
    <div class="flex items-center gap-2">
      <?php if ($canEdit && $autoPendientes > 0): ?>
      <button type="button" onclick="goContrato.generarPendientes(<?= $autoPendientes ?>)" title="Emite el ciclo vencido de los contratos con generación automática activada"
              class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="zap" class="w-3.5 h-3.5"></i>Generar todas las pendientes (<?= $autoPendientes ?>)</button>
      <?php endif; ?>
      <?php if ($canEdit): ?><button type="button" onclick="goContrato.nuevo()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo contrato</button><?php endif; ?>
    </div>
  </div>
  <p class="text-[11px] text-secondary -mt-2 mb-3">La generación automática marca qué contratos entran en el botón «Generar todas las pendientes». <b>No hay ejecución programada</b> (el core no invoca jobs de este módulo): el botón manual «Generar factura del ciclo» sigue disponible siempre, contrato a contrato.</p>
  <div id="gobf-guide-fac-contratos-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Cliente') ?>
        <?= gob_th_plain('Concepto') ?>
        <?= gob_th_plain('Importe', 'right') ?>
        <?= gob_th_plain('Periodicidad') ?>
        <?= gob_th_plain('Próximo ciclo') ?>
        <?= gob_th_plain('Auto') ?>
        <?= gob_th_plain('Estado') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$contratos) echo gob_empty(8, 'No hay contratos de mantenimiento registrados.', 'repeat'); ?>
        <?php foreach ($contratos as $c):
            $ccid = (int)$c['id'];
            $cjson = s(json_encode([
                'id' => $ccid, 'client_id' => $c['client_id'], 'obra_id' => $c['obra_id'], 'concepto' => $c['concepto'],
                'importe' => $c['importe'], 'iva_pct' => $c['iva_pct'], 'periodicidad' => $c['periodicidad'],
                'proxima_fecha' => $c['proxima_fecha'], 'activo' => $c['activo'],
                'auto_generar' => (int)($c['auto_generar'] ?? 0),
            ], JSON_UNESCAPED_UNICODE));
            $cAuto = (int)($c['auto_generar'] ?? 0);
            $cVencido = $cAuto && (int)$c['activo'] && (string)$c['proxima_fecha'] <= date('Y-m-d'); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= (int)$c['activo'] ? '' : 'opacity-60' ?>">
          <td class="px-3 py-2 font-medium"><?= s((string)($c['cliente'] ?? '—')) ?></td>
          <td class="px-3 py-2"><?= s($c['concepto']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= gob_money($c['importe']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobf_periodicidades_contrato(), $c['periodicidad']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($c['proxima_fecha'])) ?>
            <?php if ($cVencido): ?><span class="block text-[10.5px] font-semibold text-amber-700">Ciclo vencido</span><?php endif; ?>
          </td>
          <td class="px-3 py-2">
            <?php if ($canEdit): ?><button type="button" aria-pressed="<?= $cAuto ? 'true' : 'false' ?>" onclick="goContrato.toggleAuto(<?= $ccid ?>, <?= $cAuto ? 0 : 1 ?>, '<?= s(addslashes($c['concepto'])) ?>')"
                    title="<?= $cAuto ? 'Generación automática ACTIVADA — clic para desactivar' : 'Generación automática desactivada — clic para activar' ?>"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
              <i data-lucide="<?= $cAuto ? 'toggle-right' : 'toggle-left' ?>" class="w-4 h-4"></i><?= $cAuto ? 'Sí' : 'No' ?>
            </button>
            <?php else: ?><span class="text-secondary text-[11.5px]"><?= $cAuto ? 'Sí' : 'No' ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= (int)$c['activo'] ? '<span class="text-emerald-600 text-[11.5px] font-medium">Activo</span>' : '<span class="text-secondary text-[11.5px]">Inactivo</span>' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($canEdit && (int)$c['activo']): ?>
            <button type="button" onclick="goContrato.generar(<?= $ccid ?>, '<?= s(addslashes($c['concepto'])) ?>', '<?= s(addslashes(gob_money($c['importe']))) ?>')" title="Generar factura del ciclo"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="receipt-euro" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php if ($canEdit): ?>
            <button type="button" onclick='goContrato.edit(<?= $cjson ?>)' title="Editar"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php if ($canDelete): ?>
            <button type="button" onclick="goContrato.del(<?= $ccid ?>, '<?= s(addslashes($c['concepto'])) ?>')" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Modal contrato de mantenimiento -->
  <?php if ($canEdit): ?><div id="go-contrato-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-contrato-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form hx-boost="false" id="go-contrato-form" class="core-pines-modal__form" onsubmit="return goContrato.submit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header"><h3 id="go-contrato-modal-title" class="text-[15px] font-bold text-primary">Nuevo contrato de mantenimiento</h3>
          <button type="button" data-core-pines-modal-close="1" onclick="goContrato.close()" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Cliente', true) ?>
            <select name="client_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">— Selecciona cliente —</option>
              <?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>"><?= s($cn) ?></option><?php endforeach; ?>
            </select><p data-err="client_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Concepto', true) ?><input name="concepto" placeholder="Ej. Mantenimiento preventivo mensual" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="concepto" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra (opcional)') ?><select name="obra_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="0">— Sin obra —</option><?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Importe base (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="importe" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('IVA', true) ?><select name="iva_pct" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="10">10%</option><option value="21" selected>21%</option></select></div>
          <div><?= gob_label('Periodicidad', true) ?><select name="periodicidad" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_periodicidades_contrato() as $pk => $pv): ?><option value="<?= s($pk) ?>"><?= s($pv['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Próxima fecha de emisión', true) ?><input name="proxima_fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="proxima_fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="flex items-center gap-2 pt-5"><label class="inline-flex items-center gap-1.5 text-[12.5px]"><input type="checkbox" name="activo" value="1" checked class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"> Contrato activo</label></div>
          <div class="md:col-span-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2">
            <label class="inline-flex items-start gap-1.5 text-[12.5px]"><input type="checkbox" name="auto_generar" value="1" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?> mt-0.5">
              <span>Generar la factura del ciclo automáticamente
                <span class="block text-[10.5px] text-secondary">Al activarlo, este contrato entra en el botón «Generar todas las pendientes» cuando su ciclo vence. No hay ejecución programada: el botón manual «Generar factura del ciclo» sigue disponible siempre.</span>
              </span>
            </label>
          </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" onclick="goContrato.close()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </section></div>
  </div><?php endif; ?>

  <!-- Modal justificante / factura original (solo facturas RECIBIDAS) -->
  <div id="go-facdoc-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-facdoc-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="go-facdoc-title" class="text-[15px] font-bold text-primary flex items-center gap-2"><i data-lucide="paperclip" class="w-4 h-4"></i>Justificantes</h3>
        <button type="button" data-core-pines-modal-close="1" onclick="goFacDoc.close()" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <div class="core-pines-modal__body">
        <p class="text-[11px] text-secondary mb-2">Adjunta la factura original del proveedor y sus justificantes de pago. Los documentos son <b>versionados</b>: volver a subir uno con el mismo nombre crea una versión nueva y conserva la anterior.</p>
        <div id="go-facdoc-list" class="space-y-2 mb-4 max-h-64 overflow-y-auto">Cargando…</div>
        <?php if ($canEdit): ?><form hx-boost="false" id="go-facdoc-form" onsubmit="return goFacDoc.upload(event)" enctype="multipart/form-data" class="core-pines-modal__form grid grid-cols-1 md:grid-cols-2 gap-2 items-end">
          <input type="hidden" name="factura_id">
          <input type="hidden" name="version_de" value="">
          <div class="md:col-span-2"><?= gob_label('Nombre del documento', true) ?><input name="nombre" placeholder="Ej. Factura original proveedor" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Tipo') ?><select name="tipo" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobf_tipos_documento_factura() as $tk => $tv): ?><option value="<?= s($tk) ?>"><?= s($tv['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Fichero (opcional)') ?><input type="file" name="fichero" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" class="<?= htmlspecialchars(ui_field_classes('file'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2"><?= gob_label('Notas') ?><input name="notas" placeholder="Opcional" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2 flex items-center justify-between">
            <span id="go-facdoc-version-hint" class="text-[11px] text-amber-700 hidden"></span>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex ml-auto"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Adjuntar</button>
          </div>
        </form>
        <?php endif; ?>
      </div>
    </section></div>
  </div>
</div>
<script data-fragment-script="gobf-guide-steps-facturas">
window.gobfGuideSteps = window.gobfGuideSteps || {};
window.gobfGuideSteps.facturas = [
  { sel: null, title: 'Facturación', text: 'Gestiona facturas EMITIDAS (a cliente) y RECIBIDAS (de proveedor), con IVA, forma de pago y vencimiento. Marcar una factura pagada mueve su cobro/pago en Tesorería e imputa coste real si es una recibida ligada a obra.' },
  { sel: '#gobf-guide-fac-tabs', title: 'Pestañas Emitidas / Recibidas', text: 'Cambia entre las facturas que emites a tus clientes y las que recibes de tus proveedores; cada una lleva su propio contador.' },
  { sel: '#gobf-guide-fac-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Pendiente de cobro/pago, facturas vencidas, cobrado/pagado y total facturado neto (excluye rectificadas). Haz clic para filtrar la tabla por ese estado.' },
  { sel: '#gobf-guide-fac-filtros', title: 'Buscador y filtros', text: 'Busca por número, concepto, cliente o proveedor, y filtra por estado o por obra.' },
  { sel: '#gobf-guide-fac-tabla', title: 'Listado de facturas', text: 'Las facturas ligadas a una certificación o a un pedido de compra lo indican bajo el número. El chip de vencimiento muestra la cuenta atrás; una vez pagada, se ve la fecha de cobro/pago.' },
  { sel: '#go-fac-region tbody tr:first-child [title="Marcar pagada"]', title: 'Marcar pagada', text: 'Registra el cobro (emitida) o el pago (recibida). Si es una factura recibida ligada a una obra, imputa su coste real de materiales, salvo que ya se hubiera imputado al recibir el pedido de compra.' },
  { sel: '#go-fac-region tbody tr:first-child [title^="Rectificar"]', title: 'Rectificar', text: 'Emite una rectificativa «R-» con los mismos importes en negativo, y la factura original queda marcada como rectificada (definitivo, no se puede deshacer).' },
  { sel: '#gobf-guide-fac-recordatorios', title: 'Recordatorios', text: 'Registra el envío de un recordatorio de cobro para todas las facturas emitidas vencidas y pendientes de cobro.' },
  { sel: '#gobf-guide-fac-contable', title: 'Export contable', text: 'Descarga un CSV con fecha, número, cliente/NIF, base, IVA y total, listo para importar en un programa de contabilidad externo.' },
  { sel: '#gobf-guide-fac-export', title: 'Exportar', text: 'Descarga el listado de facturas (con los filtros aplicados) en Excel o PDF.' },
  { sel: '#gobf-guide-fac-nueva', title: 'Nueva factura', text: 'Da de alta una factura manualmente. Si es emitida, el número FAC-… se genera automáticamente; si es recibida, necesitas el número de factura del proveedor.' },
  { sel: '#gobf-guide-fac-contratos', title: 'Contratos de mantenimiento', text: 'Para clientes con facturación recurrente (mensual, trimestral…): cada contrato define un importe, una periodicidad y la próxima fecha de emisión. No hay ejecución programada — siempre se genera bajo demanda, contrato a contrato o en lote con «Generar todas las pendientes» si tienen la generación automática activada.' },
  { sel: '#gobf-guide-fac-contratos-tabla tbody tr:first-child [title="Generar factura del ciclo"]', title: 'Generar factura del ciclo', text: 'Emite la factura del ciclo actual del contrato y avanza automáticamente su «próxima fecha» según la periodicidad configurada.' }
];
</script>
<?= gobf_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-facturas">
(function () {
  if (window.__goFacInit) return; window.__goFacInit = true;
  var URL = 'router.php?view=gobf_facturas';
  var CAN_EDIT_DOCS = <?= $canEdit ? 'true' : 'false' ?>;
  var DOC_EDIT_BUTTON_CLASSES = <?= json_encode(ui_button_classes('secondary', 'sm', true)) ?>;
  var DOC_DELETE_BUTTON_CLASSES = <?= json_encode(ui_button_classes('danger', 'sm', true)) ?>;
  window.goFac = {
    recordatorios: function (n) {
      gobConfirm('Se registrará el envío de recordatorio para las ' + n + ' factura(s) vencidas pendientes de cobro.', function () {
        gobPost(URL + '&action=gobf_fac_recordatorios', {}, function (j) {
          if (j && j.ok) gobToast(j.msg, 'success');
        });
      }, { danger: false, title: 'Enviar recordatorios de facturas vencidas', okLabel: 'Registrar recordatorios' });
    },
    pagar: function (id, num, dir) {
      var extra = dir === 'recibida'
        ? ' Si tiene obra, imputará el coste real de materiales (salvo que su pedido ya lo imputara al recibirse).'
        : ' Registrará el cobro realizado en tesorería.';
      gobConfirm('Se marcará <strong>' + num + '</strong> como pagada.' + extra, function () {
        gobPost(URL + '&action=gobf_fac_estado', { id: id, estado: 'pagada' }, function (j) { if (j && j.ok !== false) gobReload('#go-fac-region'); });
      }, { danger: false, title: 'Marcar factura pagada', okLabel: 'Marcar pagada' });
    },
    rectificar: function (id, num) {
      gobConfirm('Se emitirá la rectificativa <strong>R-' + num + '</strong> con los importes en negativo y <strong>' + num + '</strong> quedará como rectificada (definitivo).', function () {
        gobPost(URL + '&action=gobf_fac_rectificar', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#go-fac-region'); });
      }, { title: 'Rectificar factura', okLabel: 'Rectificar' });
    },
    del: function (id, num) {
      gobConfirm('Se eliminará la factura <strong>' + num + '</strong> y su rastro financiero (previsión de tesorería y coste imputado por ella).', function () {
        gobPost(URL + '&action=gobf_fac_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#go-fac-region'); });
      }, { title: '¿Eliminar factura?' });
    }
  };

  // ── Justificantes de factura recibida (documentos versionados) ─────────────
  function fdModal() { return document.getElementById('go-facdoc-modal'); }
  function fdForm()  { return document.getElementById('go-facdoc-form'); }
  window.goFacDoc = {
    open: function (id, num) {
      var title = document.getElementById('go-facdoc-title');
      title.lastChild.textContent = 'Justificantes · ' + num;
      var f = fdForm();
      if (f) {
        f.reset();
        f.elements['factura_id'].value = id;
        f.elements['version_de'].value = '';
        goFacDoc.hintOff();
      }
      if (window.CorePines) window.CorePines.openModal(fdModal(), { initialFocus: f ? '[name="nombre"]' : '[aria-label="Cerrar"]' });
      if (window.lucide) lucide.createIcons();
      goFacDoc.load(id);
    },
    close: function () { if (window.CorePines) window.CorePines.closeModal(fdModal()); },
    hintOff: function () {
      var h = document.getElementById('go-facdoc-version-hint');
      var f = fdForm();
      if (!h || !f) return;
      h.classList.add('hidden'); h.textContent = '';
      f.elements['nombre'].readOnly = false;
    },
    nuevaVersion: function (docId, nombre) {
      var f = fdForm();
      f.elements['version_de'].value = docId;
      f.elements['nombre'].value = nombre;
      f.elements['nombre'].readOnly = true;
      var h = document.getElementById('go-facdoc-version-hint');
      h.textContent = 'Nueva versión de «' + nombre + '» · adjunta fichero o añade notas.';
      h.classList.remove('hidden');
      f.elements['fichero'].focus();
    },
    load: function (id) {
      var box = document.getElementById('go-facdoc-list');
      box.innerHTML = '<span class="text-secondary text-[12px]">Cargando…</span>';
      var fd = new FormData(); fd.append('factura_id', id);
      fetch(URL + '&action=gobf_facdoc_list&ajax=1', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) { box.innerHTML = '<span class="text-red-600 text-[12px]">' + ((j && j.msg) || 'Error al cargar los justificantes.') + '</span>'; return; }
          if (!j.docs.length) { box.innerHTML = '<p class="text-[12px] text-secondary">Sin justificante adjunto todavía.</p>'; return; }
          box.innerHTML = j.docs.map(function (d, i) {
            var file = d.file_name
              ? '<a href="router.php?view=gobf_facturas&action=gobf_facdoc_file&id=' + d.id + '" hx-boost="false" target="_blank" title="Abrir fichero" class="text-indigo-600 hover:text-indigo-800"><i data-lucide="paperclip" class="w-3 h-3 inline"></i></a>'
              : '<span class="text-slate-300" title="Solo registro, sin fichero"><i data-lucide="file-x" class="w-3 h-3 inline"></i></span>';
            return '<div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border text-[12px] ' + (d.vigente ? 'border-slate-200' : 'border-slate-100 bg-slate-50 opacity-70') + '" data-key="facdoc-' + i + '">'
              + '<div class="min-w-0"><span class="font-medium">' + d.nombre + '</span> <span class="text-secondary">v' + d.version + ' · ' + d.tipo_label + (d.vigente ? '' : ' · histórico') + '</span>'
              + (d.notas ? '<span class="block text-[10.5px] text-secondary truncate">' + d.notas + '</span>' : '') + '</div>'
              + '<div class="flex items-center gap-1.5 shrink-0 text-secondary"><span class="text-[10.5px]">' + d.fecha_fmt + '</span>' + file
              + (CAN_EDIT_DOCS && d.vigente ? ' <button type="button" onclick="goFacDoc.nuevaVersion(' + d.id + ', ' + JSON.stringify(d.nombre) + ')" class="' + DOC_EDIT_BUTTON_CLASSES + '" title="Subir nueva versión"><i data-lucide="file-plus-2" class="w-3 h-3"></i></button>' : '')
              + (CAN_EDIT_DOCS ? ' <button type="button" onclick="goFacDoc.del(' + d.id + ',' + id + ')" class="' + DOC_DELETE_BUTTON_CLASSES + '" title="Eliminar esta versión"><i data-lucide="trash-2" class="w-3 h-3"></i></button>' : '') + '</div></div>';
          }).join('');
          if (window.lucide) lucide.createIcons();
        })
        .catch(function () { box.innerHTML = '<span class="text-red-600 text-[12px]">Error de red.</span>'; });
    },
    upload: function (e) {
      e.preventDefault();
      var f = fdForm();
      var facId = f.elements['factura_id'].value;
      f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
      gobPost(URL + '&action=gobf_facdoc_save', new FormData(f), function (j) {
        if (j && j.ok) {
          f.reset(); f.elements['factura_id'].value = facId; f.elements['version_de'].value = '';
          goFacDoc.hintOff(); goFacDoc.load(facId); gobReload('#go-fac-region');
        } else if (j && j.errors) {
          Object.keys(j.errors).forEach(function (k) {
            var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
          });
        }
      });
      return false;
    },
    del: function (docId, facId) {
      gobConfirm('Se eliminará esta versión del justificante (y su fichero si no lo usa otra versión).', function () {
        gobPost(URL + '&action=gobf_facdoc_delete', { id: docId }, function (j) { goFacDoc.load(facId); gobReload('#go-fac-region'); });
      }, { title: '¿Eliminar justificante?' });
    }
  };

  function reloadPage() { if (window.htmx) htmx.ajax('GET', URL + '&dir=<?= s($dir) ?>', { target: '#main-content', swap: 'innerHTML' }); }
  function contratoModal() { return document.getElementById('go-contrato-modal'); }
  function contratoForm()  { return document.getElementById('go-contrato-form'); }
  function contratoClearErrs() { contratoForm().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goContrato = {
    close: function () { if (window.CorePines) window.CorePines.closeModal(contratoModal()); },
    nuevo: function () {
      var f = contratoForm(); f.reset(); contratoClearErrs(); f.elements['id'].value = '';
      document.getElementById('go-contrato-modal-title').textContent = 'Nuevo contrato de mantenimiento';
      if (window.CorePines) window.CorePines.openModal(contratoModal(), { initialFocus: '[name="client_id"]' }); if (window.lucide) lucide.createIcons();
    },
    edit: function (d) {
      var f = contratoForm(); f.reset(); contratoClearErrs();
      ['id','client_id','obra_id','concepto','importe','iva_pct','periodicidad','proxima_fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      f.elements['activo'].checked = !!(+d.activo);
      f.elements['auto_generar'].checked = !!(+d.auto_generar);
      document.getElementById('go-contrato-modal-title').textContent = 'Editar contrato de mantenimiento';
      if (window.CorePines) window.CorePines.openModal(contratoModal(), { initialFocus: '[name="concepto"]' }); if (window.lucide) lucide.createIcons();
    },
    submit: function (e) {
      e.preventDefault(); contratoClearErrs();
      gobPost(URL + '&action=gobf_contrato_save', new FormData(contratoForm()), function (j) {
        if (j && j.ok) { goContrato.close(); reloadPage(); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = contratoForm().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    },
    generar: function (id, concepto, importe) {
      gobConfirm('Se emitirá la factura del ciclo de <strong>' + concepto + '</strong> por base ' + importe + ' (+IVA) y se avanzará la próxima fecha del contrato.', function () {
        gobPost(URL + '&action=gobf_contrato_generar', { id: id }, function (j) { reloadPage(); });
      }, { danger: false, title: 'Generar factura del ciclo', okLabel: 'Generar factura' });
    },
    toggleAuto: function (id, valor, concepto) {
      var txt = valor
        ? 'Se ACTIVARÁ la generación automática de <strong>' + concepto + '</strong>: entrará en «Generar todas las pendientes» cuando venza su ciclo. El botón manual seguirá disponible.'
        : 'Se DESACTIVARÁ la generación automática de <strong>' + concepto + '</strong>: solo se facturará con el botón manual «Generar factura del ciclo».';
      gobConfirm(txt, function () {
        gobPost(URL + '&action=gobf_contrato_save', { id: id, auto_generar_toggle: valor }, function (j) { if (j && j.ok !== false) reloadPage(); });
      }, { danger: false, title: valor ? 'Activar generación automática' : 'Desactivar generación automática', okLabel: valor ? 'Activar' : 'Desactivar' });
    },
    generarPendientes: function (n) {
      gobConfirm('Se emitirá la factura del ciclo vencido de los <strong>' + n + '</strong> contrato(s) con generación automática activada, y se avanzará su próxima fecha.', function () {
        gobPost(URL + '&action=gobf_contrato_generar_pendientes', {}, function (j) { reloadPage(); });
      }, { danger: false, title: 'Generar todas las pendientes', okLabel: 'Generar ' + n + ' factura(s)' });
    },
    del: function (id, concepto) {
      gobConfirm('Se eliminará el contrato de mantenimiento <strong>' + concepto + '</strong>.', function () {
        gobPost(URL + '&action=gobf_contrato_delete', { id: id }, function (j) { reloadPage(); });
      }, { title: '¿Eliminar contrato?' });
    }
  };
})();
</script>
