<?php
/**
 * CORECONS · D4 Facturación (obras_facturas).
 * Tabs EMITIDAS (a cliente) / RECIBIDAS (de proveedor) con contadores.
 * Columnas: nº, cliente/proveedor, obra, base, IVA, total, forma de pago,
 * estado (emitida/pagada/vencida/rectificada) y vencimiento con chip de
 * cuenta atrás (go_countdown_chip). Acciones: PDF (fac_pdf), editar
 * (factura_form), marcar pagada / revertir (fac_estado — imputa coste real y
 * mueve tesorería), rectificar (fac_rectificar → R- negativa ligada) y
 * eliminar. KPIs por dirección, filtros con chips, búsqueda en vivo
 * (?partial=table → #go-fac-region) y export fac_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');
$puedeEditar = go_puede_ver('obras_facturas', 'editar');
$puedeEliminar = go_puede_ver('obras_facturas', 'eliminar');
$puedeExportar = go_puede_ver('obras_facturas', 'exportar');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$dir = (string)($_GET['dir'] ?? 'emitida');
if (!isset(go_direcciones_factura()[$dir])) $dir = 'emitida';
$esEmitidas = $dir === 'emitida';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table', 'dir' => $dir], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = 'f.direccion = ?'; $params = [$dir]; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (f.numero LIKE ? OR f.concepto LIKE ? OR c.name LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_factura()[$est]['label']];
}
$obraF = (int)($_GET['obra'] ?? 0);
if ($obraF > 0) {
    $where .= ' AND f.obra_id = ?'; $params[] = $obraF;
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . go_obra_label($obraF)];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = ['numero' => 'f.numero', 'tercero' => $esEmitidas ? 'c.name' : 'p.nombre', 'base' => 'f.base',
            'total' => 'f.total', 'estado' => 'f.estado', 'fecha' => 'f.fecha', 'vence' => 'f.vencimiento'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = go_per_page();
$joins = 'LEFT JOIN clients c ON c.id = f.client_id LEFT JOIN go_proveedores p ON p.id = f.proveedor_id';
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_facturas f $joins WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, c.name AS cliente, p.nombre AS proveedor, pe.numero AS pedido_numero
                     FROM go_facturas f $joins
                     LEFT JOIN go_pedidos pe ON pe.id = f.pedido_id
                     WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Counts de tabs + KPIs de la dirección activa ─────────────────────────────
$counts = $pdo->query('SELECT direccion, COUNT(*) AS n FROM go_facturas GROUP BY direccion')->fetchAll(PDO::FETCH_KEY_PAIR);
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM go_facturas WHERE direccion=? AND estado IN ('emitida','vencida')");
$stk->execute([$dir]); $kPend = (float)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COUNT(*) FROM go_facturas WHERE direccion=? AND estado='vencida'");
$stk->execute([$dir]); $kVenc = (int)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM go_facturas WHERE direccion=? AND estado='pagada'");
$stk->execute([$dir]); $kPag = (float)$stk->fetchColumn();
$stk = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM go_facturas WHERE direccion=? AND estado != 'rectificada'");
$stk->execute([$dir]); $kTot = (float)$stk->fetchColumn();

ob_start(); ?>
<div id="go-fac-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => $esEmitidas ? 'Pendiente de cobro' : 'Pendiente de pago', 'value' => go_money($kPend), 'color' => 'amber', 'icon' => 'hourglass', 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q'])],
      ['label' => 'Vencidas', 'value' => $kVenc, 'color' => 'red', 'icon' => 'calendar-x', 'url' => $urlFn(['est' => 'vencida', 'p' => 1], ['q'])],
      ['label' => $esEmitidas ? 'Cobrado' : 'Pagado', 'value' => go_money($kPag), 'color' => 'emerald', 'icon' => 'circle-check', 'url' => $urlFn(['est' => 'pagada', 'p' => 1], ['q'])],
      ['label' => 'Total facturado (neto)', 'value' => go_money($kTot), 'color' => 'indigo', 'icon' => 'euro'],
  ], '#go-fac-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-fac-region', 'router.php?view=obras_facturas&dir=' . $dir) ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th('tercero', $esEmitidas ? 'Cliente' : 'Proveedor', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th_plain('Obra') ?>
        <?= go_th('base', 'Base', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th_plain('IVA', 'right') ?>
        <?= go_th('total', 'Total', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th_plain('Forma') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th('vence', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#go-fac-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(10, 'No hay facturas ' . ($esEmitidas ? 'emitidas' : 'recibidas') . ' que coincidan.', 'receipt'); ?>
        <?php foreach ($rows as $r):
            $fid     = (int)$r['id'];
            $editUrl = 'router.php?view=obras_factura_form&id=' . $fid;
            $esRect  = !empty($r['rectifica_id']);
            $cerrada = in_array($r['estado'], ['pagada', 'rectificada'], true); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20 <?= $r['estado'] === 'rectificada' ? 'opacity-60' : '' ?>">
          <td data-ds-accent="<?= $esRect ? 'special' : 'primary' ?>" data-ds-accent-role="text" class="px-3 py-2 font-semibold whitespace-nowrap">
            <?= s($r['numero']) ?>
            <?php if (!empty($r['certificacion_id'])): ?><span class="block text-[10.5px] font-normal text-secondary">Certificación</span><?php endif; ?>
            <?php if ($r['pedido_numero']): ?><span class="block text-[10.5px] font-normal text-secondary">Pedido <?= s($r['pedido_numero']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s((string)($esEmitidas ? ($r['cliente'] ?? '—') : ($r['proveedor'] ?? '—'))) ?>
            <?php if (!empty($r['concepto'])): ?><span class="block text-[11px] text-secondary truncate max-w-[240px]" title="<?= s($r['concepto']) ?>"><?= s($r['concepto']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-[12px]"><?= $r['obra_id'] ? s(go_obra_label((int)$r['obra_id'])) : '<span class="text-secondary">—</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap"><?= go_money($r['base']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap text-secondary"><?= go_money($r['iva']) ?> <span class="text-[10.5px]">(<?= go_pct($r['iva_pct'], 0) ?>)</span></td>
          <td data-ds-accent="<?= (float)$r['total'] < 0 ? 'danger' : 'neutral' ?>" data-ds-accent-role="text" class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"><?= go_money($r['total']) ?></td>
          <td class="px-3 py-2 text-[12px]"><?= s(go_formas_pago()[$r['forma_pago']]['label'] ?? $r['forma_pago']) ?>
            <?php if (!empty($r['condicion_pago'])): ?><span class="block text-[10.5px] text-secondary"><?= s(go_condiciones_pago()[$r['condicion_pago']]['label'] ?? $r['condicion_pago']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= go_badge(go_estados_factura(), $r['estado']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ($r['estado'] === 'pagada'): ?><span data-ds-accent="success" data-ds-accent-role="text" class="text-[11.5px] font-medium"><?= s(go_date_es($r['pagada_at'] ?: $r['fecha'])) ?></span>
            <?php elseif ($r['vencimiento'] && $r['estado'] !== 'rectificada'): ?><?= go_countdown_chip($r['vencimiento']) ?>
            <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($puedeExportar): ?>
            <a href="router.php?view=obras_facturas&action=fac_pdf&id=<?= $fid ?>" hx-boost="false" target="_blank" rel="noopener" aria-label="Abrir PDF de factura <?= s((string)$r['numero']) ?>" title="Factura PDF"
               class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="file-text" aria-hidden="true" class="w-3.5 h-3.5"></i></a>
            <?php endif; ?>
            <?php if ($puedeEditar && !$cerrada): ?>
            <button type="button" onclick="goFac.pagar(<?= $fid ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>, <?= $esEmitidas ? "'emitida'" : "'recibida'" ?>)" aria-label="Marcar pagada <?= s((string)$r['numero']) ?>" title="Marcar pagada"
                    class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="circle-check" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <a href="<?= s($editUrl) ?>" hx-get="<?= s($editUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Editar factura <?= s((string)$r['numero']) ?>" title="Editar"
               class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></a>
            <?php endif; ?>
            <?php if ($puedeEditar && $r['estado'] !== 'rectificada' && !$esRect): ?>
            <button type="button" onclick="goFac.rectificar(<?= $fid ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Rectificar factura <?= s((string)$r['numero']) ?>" title="Rectificar (R- negativa)"
                    class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="undo-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php if ($puedeEliminar && $r['estado'] !== 'pagada'): ?>
            <button type="button" onclick="goFac.del(<?= $fid ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar factura <?= s((string)$r['numero']) ?>" title="Eliminar"
                    class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-fac-region', 'facturas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = go_obras_options(false);
$pageActions = $puedeExportar
    ? go_export_menu('router.php?view=obras_facturas&action=fac_export', ['dir' => $dir, 'q' => $q, 'est' => $est])
    : '';
if ($puedeEditar) $pageActions .= go_btn('router.php?view=obras_factura_form&dir=' . $dir, 'plus', 'Nueva factura');
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('receipt', 'Facturación', 'Facturas emitidas a cliente y recibidas de proveedor', $pageActions) ?>

  <?= go_tabs([
      'emitida'  => ['label' => 'Emitidas',  'icon' => 'arrow-up-right',   'count' => (int)($counts['emitida'] ?? 0),  'url' => 'router.php?view=obras_facturas&dir=emitida'],
      'recibida' => ['label' => 'Recibidas', 'icon' => 'arrow-down-left',  'count' => (int)($counts['recibida'] ?? 0), 'url' => 'router.php?view=obras_facturas&dir=recibida'],
  ], $dir) ?>

  <form hx-get="router.php?view=obras_facturas" hx-target="#go-fac-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="dir" value="<?= s($dir) ?>">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" aria-hidden="true" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, concepto o <?= $esEmitidas ? 'cliente' : 'proveedor' ?>…" class="<?= s(ui_field_classes('text', 'sm')) ?> pl-10 pr-3">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_factura() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-facturas">
(function () {
  if (window.__goFacInit) return; window.__goFacInit = true;
  var URL = 'router.php?view=obras_facturas';
  window.goFac = {
    escapeHtml: function (value) {
      return String(value).replace(/[&<>\"']/g, function (char) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;', "'": '&#039;' }[char];
      });
    },
    pagar: function (id, num, dir) {
      num = window.goFac.escapeHtml(num);
      var extra = dir === 'recibida'
        ? ' Si tiene obra, imputará el coste real de materiales (salvo que su pedido ya lo imputara al recibirse).'
        : ' Registrará el cobro realizado en tesorería.';
      goConfirm('Se marcará <strong>' + num + '</strong> como pagada.' + extra, function () {
        goPost(URL + '&action=fac_estado', { id: id, estado: 'pagada' }, function (j) { if (j && j.ok !== false) goReload('#go-fac-region'); });
      }, { danger: false, title: 'Marcar factura pagada', okLabel: 'Marcar pagada' });
    },
    rectificar: function (id, num) {
      num = window.goFac.escapeHtml(num);
      goConfirm('Se emitirá la rectificativa <strong>R-' + num + '</strong> con los importes en negativo y <strong>' + num + '</strong> quedará como rectificada (definitivo).', function () {
        goPost(URL + '&action=fac_rectificar', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-fac-region'); });
      }, { title: 'Rectificar factura', okLabel: 'Rectificar' });
    },
    del: function (id, num) {
      num = window.goFac.escapeHtml(num);
      goConfirm('Se eliminará la factura <strong>' + num + '</strong> y su rastro financiero (previsión de tesorería y coste imputado por ella).', function () {
        goPost(URL + '&action=fac_delete', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-fac-region'); });
      }, { title: '¿Eliminar factura?' });
    }
  };
})();
</script>
