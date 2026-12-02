<?php
/**
 * Grupo Huerta · D6 Compras — FACTURAS DE PROVEEDOR (hue_facturas direccion='recibida').
 * Registro con nº del proveedor, obra, pedido opcional, base/IVA/total, condición
 * de pago (a entrega/por hito/30/60 días), estado y vencimiento (chip cuenta
 * atrás). Alta/edición en modal (facp_save). Marcar PAGADA (facp_estado) fija
 * pagada_at, crea el movimiento de tesorería (pago realizado) e imputa el coste
 * de materiales a la obra (hue_coste_add origen 'factura_prov') SOLO si su pedido
 * ligado no imputó ya el coste al recibirse — evita la doble imputación.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');
$puedeCrear = hue_puede_ver('hue_facturas_proveedor', 'crear');
$puedeEditar = hue_puede_ver('hue_facturas_proveedor', 'editar');
$puedeEliminar = hue_puede_ver('hue_facturas_proveedor', 'eliminar');
$puedeExportar = hue_puede_ver('hue_facturas_proveedor', 'exportar');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$provs   = $pdo->query("SELECT id, nombre FROM hue_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obras   = hue_obras_options(false);
$pedidos = $pdo->query("SELECT id, numero FROM hue_pedidos ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = "f.direccion = 'recibida'"; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (f.numero LIKE ? OR p.nombre LIKE ? OR f.concepto LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_factura()[$est]['label']];
}
$prov = (int)($_GET['prov'] ?? 0);
if ($prov > 0 && isset($provs[$prov])) {
    $where .= ' AND f.proveedor_id = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Proveedor: ' . $provs[$prov]];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('fecha', 'desc');
$sortMap = ['numero' => 'f.numero', 'proveedor' => 'p.nombre', 'total' => 'f.total',
            'fecha' => 'f.fecha', 'vencimiento' => 'f.vencimiento', 'estado' => 'f.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_facturas f LEFT JOIN hue_proveedores p ON p.id = f.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, p.nombre AS proveedor, pe.numero AS pedido_numero
                       FROM hue_facturas f
                       LEFT JOIN hue_proveedores p ON p.id = f.proveedor_id
                       LEFT JOIN hue_pedidos pe ON pe.id = f.pedido_id
                      WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kPend    = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM hue_facturas WHERE direccion='recibida' AND estado='emitida'")->fetchColumn();
$kPendN   = (int)$pdo->query("SELECT COUNT(*) FROM hue_facturas WHERE direccion='recibida' AND estado='emitida'")->fetchColumn();
$kPagMes  = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM hue_facturas WHERE direccion='recibida' AND estado='pagada' AND " . hue_sql_month_expr($pdo, 'pagada_at') . " = " . hue_sql_month_expr($pdo, hue_sql_now($pdo)) . "")->fetchColumn();
$kVencidas = (int)$pdo->query("SELECT COUNT(*) FROM hue_facturas WHERE direccion='recibida' AND estado != 'pagada' AND vencimiento IS NOT NULL AND date(vencimiento) < " . hue_sql_today($pdo) . "")->fetchColumn();
$kTotal   = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM hue_facturas WHERE direccion='recibida'")->fetchColumn();

ob_start(); ?>
<div id="hue-facp-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Pendientes de pago', 'value' => hue_money($kPend), 'sub' => $kPendN . ' facturas registradas', 'color' => 'orange', 'icon' => 'clock', 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Pagado este mes',    'value' => hue_money($kPagMes), 'color' => 'emerald', 'icon' => 'check-check', 'url' => $urlFn(['est' => 'pagada', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Vencidas sin pagar', 'value' => $kVencidas, 'color' => $kVencidas > 0 ? 'red' : 'emerald', 'icon' => 'triangle-alert'],
      ['label' => 'Total registrado',   'value' => hue_money($kTotal), 'color' => 'indigo', 'icon' => 'receipt'],
  ], '#hue-facp-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-facp-region', 'router.php?view=hue_facturas_proveedor') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th('numero', 'Nº factura', $sortCol, $sortDir, $urlFn, '#hue-facp-region') ?>
        <?= hue_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#hue-facp-region') ?>
        <?= hue_th_plain('Obra / Pedido') ?>
        <?= hue_th_plain('Base', 'right') ?>
        <?= hue_th_plain('IVA', 'right') ?>
        <?= hue_th('total', 'Total', $sortCol, $sortDir, $urlFn, '#hue-facp-region') ?>
        <?= hue_th_plain('Condición') ?>
        <?= hue_th('vencimiento', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#hue-facp-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-facp-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(10, 'No hay facturas de proveedor que coincidan.', 'receipt'); ?>
        <?php foreach ($rows as $r):
            $json = s(json_encode(['id' => $r['id'], 'numero' => $r['numero'], 'proveedor_id' => $r['proveedor_id'],
                                   'obra_id' => $r['obra_id'], 'pedido_id' => $r['pedido_id'], 'concepto' => $r['concepto'],
                                   'base' => $r['base'], 'iva_pct' => $r['iva_pct'], 'condicion_pago' => $r['condicion_pago'],
                                   'fecha' => $r['fecha'], 'vencimiento' => $r['vencimiento']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>
        <tr class="border-b border-secondary/10">
          <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$r['numero']) ?></span>
            <?php if (!empty($r['concepto'])): ?><span class="block text-[11px] text-secondary truncate max-w-[220px]"><?= s((string)$r['concepto']) ?></span><?php endif; ?></td>
          <td class="px-3 py-2 text-[12.5px]"><?= s((string)($r['proveedor'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary">
            <?= s(hue_obra_label((int)$r['obra_id']) ?: 'Sin obra') ?>
            <?php if (!empty($r['pedido_numero'])): ?><span class="block"><a href="router.php?view=hue_pedido_detalle&id=<?= (int)$r['pedido_id'] ?>" hx-get="router.php?view=hue_pedido_detalle&id=<?= (int)$r['pedido_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline"><?= s((string)$r['pedido_numero']) ?></a></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= hue_money((float)$r['base']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= hue_money((float)$r['iva']) ?> <span class="text-[10.5px]">(<?= hue_pct((float)$r['iva_pct'], 0) ?>)</span></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$r['total']) ?></td>
          <td class="px-3 py-2"><?= $r['condicion_pago'] ? hue_badge(hue_condiciones_pago(), $r['condicion_pago']) : '<span class="text-secondary text-[11px]">—</span>' ?></td>
          <td class="px-3 py-2"><?= $r['estado'] === 'pagada' ? '<span class="text-[11px] text-secondary">Pagada ' . s(hue_date_es(substr((string)$r['pagada_at'], 0, 10))) . '</span>' : hue_countdown_chip($r['vencimiento']) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_factura(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] !== 'pagada'): ?>
            <?php if ($puedeEditar): ?>
            <button type="button" onclick="hueFacpPagar(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>, <?= $r['pedido_id'] ? 1 : 0 ?>)" aria-label="Marcar pagada <?= s((string)$r['numero']) ?>" title="Marcar pagada" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="check-check" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick='hueFacpEdit(<?= $json ?>)' aria-label="Editar <?= s((string)$r['numero']) ?>" title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php if ($puedeEliminar): ?>
            <button type="button" onclick="hueFacpDelete(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar <?= s((string)$r['numero']) ?>" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <?php else: ?>
            <span role="img" aria-label="Factura pagada: tesorería y coste registrados" class="inline-flex items-center gap-1 text-[11px] text-secondary" title="Pagada: tesorería y coste registrados"><i data-lucide="lock" aria-hidden="true" class="w-3 h-3"></i></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-facp-region', 'facturas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('receipt', 'Facturas de proveedor', 'Registro de facturas recibidas: al pagar se genera el movimiento de tesorería y el coste real',
        ($puedeExportar ? hue_export_menu('router.php?view=hue_facturas_proveedor&action=facp_export', ['q' => $q, 'est' => $est, 'prov' => $prov]) : '')
        . ($puedeCrear ? '<button type="button" onclick="hueFacpNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Registrar factura</button>' : '')) ?>

  <form hx-get="router.php?view=hue_facturas_proveedor" hx-target="#hue-facp-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" aria-hidden="true" data-ds-accent="neutral" data-ds-accent-role="text" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, proveedor o concepto…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_factura() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <div class="flex items-start gap-2.5 bg-neutral/30 border border-secondary/10 rounded-xl px-4 py-3 mt-4">
    <i data-lucide="book-open-check" aria-hidden="true" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12px] text-secondary leading-snug"><strong>Al marcar pagada:</strong> se fija pagada_at, se registra un
      movimiento de <strong>tesorería</strong> (pago realizado) y se imputa el coste de materiales a la obra
      (hue_costes, origen «factura_prov») <strong>solo si el pedido ligado no imputó ya</strong> el coste al recibirse
      — así nunca se cuenta dos veces la misma compra.</p>
  </div>

  <!-- Modal alta/edición -->
  <?php if ($puedeCrear || $puedeEditar): ?>
  <div id="hue-facp-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-facp-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-facp-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-facp-form" class="core-pines-modal__form" onsubmit="return hueFacpSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-facp-modal-title" class="core-pines-modal__title">Registrar factura de proveedor</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar formulario de factura" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= hue_label('Nº factura del proveedor', true) ?><input name="numero" placeholder="A-2026/1234" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="numero" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Proveedor', true) ?><select name="proveedor_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Elegir —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Obra') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Sin obra —</option><?php foreach ($obras as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Pedido ligado (opcional)') ?><select name="pedido_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Sin pedido —</option><?php foreach ($pedidos as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= hue_label('Concepto') ?><input name="concepto" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Base imponible (€)', true) ?><input name="base" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="base" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('IVA') ?><select name="iva_pct" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="21">21%</option><option value="10">10%</option><option value="0">0% (exenta)</option></select></div>
          <div><?= hue_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Condición de pago') ?><select name="condicion_pago" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (hue_condiciones_pago() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === '30_dias' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= hue_label('Vencimiento') ?><input name="vencimiento" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p class="<?= s(ui_field_help_classes('sm')) ?>">Vacío = se calcula por la condición de pago (a entrega/hito → fecha; 30/60 días → fecha + plazo).</p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-facp">
(function () {
  if (window.__goFacpInit) return; window.__goFacpInit = true;
  var URL = 'router.php?view=hue_facturas_proveedor';
  function modal() { return document.getElementById('hue-facp-modal'); }
  function form()  { return document.getElementById('hue-facp-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.hueFacpClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.hueFacpNew = function () {
    var f = form(); f.reset(); clearErrs(); f.elements['id'].value = '';
    document.getElementById('hue-facp-modal-title').textContent = 'Registrar factura de proveedor';
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="numero"]' });
  };
  window.hueFacpEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','numero','proveedor_id','obra_id','pedido_id','concepto','iva_pct','condicion_pago','fecha','vencimiento'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    f.elements['base'].value = d.base != null ? String(d.base).replace('.', ',') : '';
    document.getElementById('hue-facp-modal-title').textContent = 'Editar factura';
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="numero"]' });
  };
  window.hueFacpSubmit = function (e) {
    e.preventDefault(); clearErrs();
    huePost(URL + '&action=facp_save', new FormData(form()), function (j) {
      if (j && j.ok) { hueFacpClose(); hueReload('#hue-facp-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.hueFacpPagar = function (id, numero, tienePedido) {
    var msg = 'Se marcará pagada la factura <strong>' + numero + '</strong>: se creará el pago en tesorería (realizado)' +
      (tienePedido ? ' y se imputará el coste a la obra solo si su pedido ligado no lo imputó ya al recibirse.' : ' y se imputará el coste de materiales a la obra si la tiene.');
    hueConfirm(msg, function () {
      huePost(URL + '&action=facp_estado', { id: id, estado: 'pagada' }, function (j) { if (j && j.ok !== false) hueReload('#hue-facp-region'); });
    }, { title: '¿Marcar pagada?', danger: false, okLabel: 'Sí, pagar' });
  };
  window.hueFacpDelete = function (id, numero) {
    hueConfirm('Se eliminará la factura <strong>' + numero + '</strong>. Las pagadas no se pueden eliminar (tesorería y coste ya registrados).', function () {
      huePost(URL + '&action=facp_delete', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-facp-region'); });
    }, { title: '¿Eliminar factura?' });
  };
})();
</script>
