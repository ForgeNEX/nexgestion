<?php
/**
 * MOD-12 · FACTURACIÓN — listado de recibos y facturas.
 * KPIs clicables (facturado/cobrado del mes, pendiente, vencidas, fraccionadas)
 * · búsqueda y filtros con chips · tabla ordenable · marcar pagada (modal
 * método+fecha) · anular con motivo (permiso `anular`) · PDF · export.
 * ?partial=table re-renderiza solo #cs-fac-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_facturacion.php';

cs_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_fac_filters($_GET);
$sortCol = (string)($_GET['s'] ?? 'fecha');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'num' => 'f.invoice_number', 'fecha' => 'f.issue_date', 'cliente' => 'f.client_name_cache',
    'tipo' => 'f.invoice_type', 'base' => 'f.subtotal', 'total' => 'f.total',
    'venc' => 'f.due_date', 'estado' => 'f.status',
], $sortCol, $sortDir, 'f.issue_date');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_facturas f WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT f.*,
        (SELECT COUNT(*) FROM cs_factura_pagos p WHERE p.factura_id = f.id) AS nplazos,
        (SELECT COUNT(*) FROM cs_factura_pagos p WHERE p.factura_id = f.id AND p.status = 'pagado') AS nplazos_pag
        FROM cs_facturas f WHERE {$where} ORDER BY {$orderBy}, f.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (respetan el ámbito del rol agente) ─────────────────────────────────
$own = cs_role() === 'agente' ? ' AND f.agent_id = ' . cs_agent_id() : '';
$mes = date('Y-m');
$kFactMes = (float)$pdo->query("SELECT COALESCE(SUM(f.total),0) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status != 'anulada' AND substr(f.issue_date, 1, 7) = '{$mes}'{$own}")->fetchColumn();
$kPend    = (float)$pdo->query("SELECT COALESCE(SUM(f.total),0) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status = 'pendiente'{$own}")->fetchColumn()
          + (float)$pdo->query("SELECT COALESCE(SUM(p.amount),0) FROM cs_factura_pagos p JOIN cs_facturas f ON f.id = p.factura_id
                                WHERE p.status != 'pagado' AND f.status = 'fraccionada' AND f.deleted_at IS NULL{$own}")->fetchColumn();
$kVencImp = (float)$pdo->query("SELECT COALESCE(SUM(f.total),0) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status = 'vencida'{$own}")->fetchColumn();
$kVencN   = (int)$pdo->query("SELECT COUNT(*) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status = 'vencida'{$own}")->fetchColumn();
// cobrado del mes: facturas pagadas sin plazos (por paid_at) + plazos cobrados este mes
$kCobrado = (float)$pdo->query("SELECT COALESCE(SUM(f.total),0) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status = 'pagada'
                                AND substr(f.paid_at, 1, 7) = '{$mes}'
                                AND NOT EXISTS (SELECT 1 FROM cs_factura_pagos p WHERE p.factura_id = f.id){$own}")->fetchColumn()
          + (float)$pdo->query("SELECT COALESCE(SUM(p.amount),0) FROM cs_factura_pagos p JOIN cs_facturas f ON f.id = p.factura_id
                                WHERE p.status = 'pagado' AND substr(p.paid_at, 1, 7) = '{$mes}' AND f.deleted_at IS NULL AND f.status != 'anulada'{$own}")->fetchColumn();
$kFracc   = (int)$pdo->query("SELECT COUNT(*) FROM cs_facturas f WHERE f.deleted_at IS NULL AND f.status = 'fraccionada'{$own}")->fetchColumn();

$urlFn = fn(array $over = [], array $remove = []) => cs_qs('facturacion', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('facturacion', $over, array_values(array_unique([...$remove, 'partial'])));
$fKeys = ['q', 'tp', 'met', 'pm', 'cli', 'pol', 'ag'];

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-fac-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'facturacion_mes', 'label' => 'Facturado este mes', 'value' => cs_money($kFactMes), 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'todas', 'pm' => $mes, 'p' => 1], $fKeys),
          'hx' => ['get' => $urlFn(['st' => 'todas', 'pm' => $mes, 'p' => 1], $fKeys), 'target' => '#cs-fac-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'facturacion_pendiente_cobro', 'label' => 'Pendiente de cobro', 'value' => cs_money($kPend), 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'pendientes', 'p' => 1], $fKeys),
          'hx' => ['get' => $urlFn(['st' => 'pendientes', 'p' => 1], $fKeys), 'target' => '#cs-fac-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'facturacion_vencidas', 'label' => 'Vencidas', 'value' => cs_money($kVencImp), 'tone' => 'danger',
          'hint' => $kVencN . ' factura(s) impagadas',
          'href' => $fallbackUrlFn(['st' => 'vencidas', 'p' => 1], $fKeys),
          'hx' => ['get' => $urlFn(['st' => 'vencidas', 'p' => 1], $fKeys), 'target' => '#cs-fac-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'facturacion_cobrado_mes', 'label' => 'Cobrado este mes', 'value' => cs_money($kCobrado), 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'pagadas', 'pm' => $mes, 'p' => 1], $fKeys),
          'hx' => ['get' => $urlFn(['st' => 'pagadas', 'pm' => $mes, 'p' => 1], $fKeys), 'target' => '#cs-fac-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'facturacion_fraccionadas', 'label' => 'Fraccionadas activas', 'value' => (string)$kFracc, 'tone' => 'neutral',
          'hint' => 'incluidas en pendientes',
          'href' => $fallbackUrlFn(['st' => 'pendientes', 'p' => 1], $fKeys),
          'hx' => ['get' => $urlFn(['st' => 'pendientes', 'p' => 1], $fKeys), 'target' => '#cs-fac-region', 'swap' => 'outerHTML'],
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-fac-region', cs_url('facturacion')); ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php
            echo cs_th('num', 'Nº Factura', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th('cliente', 'Asegurado', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th_plain('Concepto');
            echo cs_th('base', 'Base', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th_plain('IVA');
            echo cs_th('total', 'Total', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th('venc', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-fac-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(11, 'No hay facturas que coincidan con los filtros.', 'receipt'); ?>
          <?php foreach ($rows as $f):
              $dUrl = cs_url('factura_detalle', ['id' => (int)$f['id']]);
              $pdfUrl = 'router.php?view=correduria_facturacion&action=fac_pdf&id=' . (int)$f['id'];
              $numJs = s(addslashes((string)$f['invoice_number'])); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-primary hover:text-indigo-600 font-mono text-[12px]"><?php echo s((string)$f['invoice_number']); ?></a>
              <?php if ((int)$f['nplazos'] > 0): ?>
                <p class="text-[10.5px] text-secondary"><?php echo (int)$f['nplazos_pag']; ?>/<?php echo (int)$f['nplazos']; ?> plazos</p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo cs_date_es($f['issue_date']); ?></td>
            <td class="px-3 py-2">
              <?php if (!empty($f['client_id'])): $cUrl = cs_url('cliente_detalle', ['id' => (int)$f['client_id']]); ?>
              <a href="<?php echo s($cUrl); ?>" hx-get="<?php echo s($cUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-medium text-primary hover:text-indigo-600"><?php echo s((string)($f['client_name_cache'] ?: '—')); ?></a>
              <?php else: ?><span class="text-secondary"><?php echo s((string)($f['client_name_cache'] ?: '—')); ?></span><?php endif; ?>
              <?php if (!empty($f['policy_number_cache'])): ?><p class="text-[10.5px] text-secondary font-mono"><?php echo s((string)$f['policy_number_cache']); ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_invoice_types(), $f['invoice_type']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] max-w-[220px]"><p class="truncate" title="<?php echo s((string)$f['concept']); ?>"><?php echo s((string)$f['concept']); ?></p></td>
            <td class="px-3 py-2 text-[12px] whitespace-nowrap"><?php echo cs_money($f['subtotal']); ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap"><?php echo cs_money($f['tax_amount']); ?><?php echo (float)$f['tax_rate'] > 0 ? ' <span class="text-[10px]">(' . rtrim(rtrim(number_format((float)$f['tax_rate'], 2, ',', '.'), '0'), ',') . '%)</span>' : ''; ?></td>
            <td class="px-3 py-2 font-semibold whitespace-nowrap"><?php echo cs_money($f['total']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (in_array($f['status'], ['pendiente', 'fraccionada', 'vencida'], true)): ?>
                <?php echo cs_countdown_chip($f['due_date']); ?>
              <?php else: ?>
                <span class="text-secondary text-[12px]"><?php echo cs_date_es($f['due_date']); ?></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_invoice_statuses(), $f['status']); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver detalle"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <a href="<?php echo s($pdfUrl); ?>" target="_blank"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="PDF de la factura"><i data-lucide="file-text" class="w-4 h-4"></i></a>
                <?php if (cs_can('editar') && in_array($f['status'], ['pendiente', 'vencida'], true)): ?>
                <button type="button" onclick="csFacPay(<?php echo (int)$f['id']; ?>, '<?php echo $numJs; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Marcar pagada"><i data-lucide="circle-check-big" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('anular') && in_array($f['status'], ['pendiente', 'vencida', 'fraccionada'], true)): ?>
                <button type="button" onclick="csFacAnular(<?php echo (int)$f['id']; ?>, '<?php echo $numJs; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Anular factura"><i data-lucide="ban" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-fac-region', 'facturas'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_facturacion&action=fac_export', array_intersect_key($_GET, array_flip(['q', 'st', 'tp', 'met', 'pm', 'cli', 'pol', 'ag'])));
  if (cs_can('crear'))    $actions .= cs_btn(cs_url('factura_form'), 'plus', 'Nueva factura');
  echo cs_page_header('receipt', 'Facturación', 'Recibos, honorarios y notas de cargo · MOD-12', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-fac-filters" hx-get="<?php echo s(cs_url('facturacion', ['partial' => 'table'])); ?>"
        hx-target="#cs-fac-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_facturacion">
    <input type="hidden" name="partial" value="table">
    <?php foreach (['cli', 'pol', 'ag'] as $hk): if (!empty($_GET[$hk])): ?>
    <input type="hidden" name="<?php echo s($hk); ?>" value="<?php echo (int)$_GET[$hk]; ?>">
    <?php endif; endforeach; ?>
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nº de factura, asegurado o concepto…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="st" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <?php $curSt = (string)($_GET['st'] ?? 'pendientes');
      foreach (['pendientes' => 'Pendientes de cobro', 'pagadas' => 'Pagadas', 'vencidas' => 'Vencidas', 'anuladas' => 'Anuladas', 'todas' => 'Estado: todas'] as $k => $l): ?>
      <option value="<?php echo s($k); ?>" <?php echo $curSt === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
      <?php endforeach; ?>
    </select>
    <select name="tp" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_invoice_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="met" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Método: todos</option>
      <?php foreach (cs_payment_methods() as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['met'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">Emisión
      <input type="month" name="pm" value="<?php echo s((string)($_GET['pm'] ?? '')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    </label>
  </form>

  <?php echo $regionHtml; ?>

  <!-- Modal: marcar pagada (método + fecha) -->
  <div id="cs-fac-pay-modal" class="hidden fixed inset-0 z-[400] bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <p class="text-[13.5px] font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="circle-check-big" class="w-4 h-4 text-emerald-600"></i>Marcar factura como pagada</p>
      <p class="text-[12px] text-secondary mt-1">Factura <strong data-fac-num class="font-mono"></strong> · se registrará el cobro completo.</p>
      <input type="hidden" name="id" value="">
      <div class="grid grid-cols-2 gap-3 mt-3.5">
        <div><?php echo cs_label('Método de pago', true); ?>
          <select name="payment_method" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach (cs_payment_methods() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Fecha de cobro', true); ?>
          <input type="date" name="paid_at" value="<?php echo date('Y-m-d'); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
      </div>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" onclick="csFacModalClose('cs-fac-pay-modal')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" onclick="csFacPaySubmit()" class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white bg-emerald-600 hover:bg-emerald-500">Confirmar cobro</button>
      </div>
    </div>
  </div>

  <!-- Modal: anular con motivo -->
  <div id="cs-fac-anular-modal" class="hidden fixed inset-0 z-[400] bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <p class="text-[13.5px] font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="ban" class="w-4 h-4 text-red-600"></i>Anular factura</p>
      <p class="text-[12px] text-secondary mt-1">La factura <strong data-fac-num class="font-mono"></strong> quedará anulada y no computará en la facturación. Esta acción no se puede deshacer.</p>
      <input type="hidden" name="id" value="">
      <div class="mt-3.5"><?php echo cs_label('Motivo de la anulación', true); ?>
        <textarea name="motivo" rows="2" placeholder="P. ej.: recibo duplicado, póliza cancelada…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
      </div>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" onclick="csFacModalClose('cs-fac-anular-modal')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" onclick="csFacAnularSubmit()" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Anular factura</button>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-facturacion">
(function () {
  if (window.__csFacListInit) return;
  window.__csFacListInit = true;

  // Los modales viven fuera de la región: sobreviven a los re-render partial.
  // Las funciones buscan el DOM al invocarse (HTMX puede reemplazar #main-content).
  function open(id, num, modalId) {
    var m = document.getElementById(modalId);
    if (!m) return;
    m.querySelector('[name=id]').value = id;
    var n = m.querySelector('[data-fac-num]'); if (n) n.textContent = num;
    m.classList.remove('hidden'); m.classList.add('flex');
  }
  window.csFacModalClose = function (modalId) {
    var m = document.getElementById(modalId);
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
  };
  window.csFacPay = function (id, num) { open(id, num, 'cs-fac-pay-modal'); };
  window.csFacAnular = function (id, num) { open(id, num, 'cs-fac-anular-modal'); };

  window.csFacRefresh = function () {
    if (document.getElementById('cs-fac-region')) { csReload('#cs-fac-region'); return; }
    if (window.csReload) csReload('#main-content');
  };

  window.csFacPaySubmit = function () {
    var m = document.getElementById('cs-fac-pay-modal');
    if (!m) return;
    var method = m.querySelector('[name=payment_method]').value;
    var paidAt = m.querySelector('[name=paid_at]').value;
    if (!method) return csToast('Selecciona el método de pago.', 'error');
    if (!paidAt) return csToast('Indica la fecha de cobro.', 'error');
    csPost('router.php?view=correduria_facturacion&action=fac_status',
      { id: m.querySelector('[name=id]').value, status: 'pagada', payment_method: method, paid_at: paidAt },
      function (j) { if (j && j.ok) { csFacModalClose('cs-fac-pay-modal'); csFacRefresh(); } });
  };

  window.csFacAnularSubmit = function () {
    var m = document.getElementById('cs-fac-anular-modal');
    if (!m) return;
    var motivo = m.querySelector('[name=motivo]').value.trim();
    if (!motivo) return csToast('Indica el motivo de la anulación.', 'error');
    csPost('router.php?view=correduria_facturacion&action=fac_status',
      { id: m.querySelector('[name=id]').value, status: 'anulada', motivo: motivo },
      function (j) { if (j && j.ok) { csFacModalClose('cs-fac-anular-modal'); m.querySelector('[name=motivo]').value = ''; csFacRefresh(); } });
  };

  // Cerrar modal al pulsar el fondo (delegado: el DOM se re-crea con HTMX)
  document.addEventListener('click', function (e) {
    if (e.target.id === 'cs-fac-pay-modal' || e.target.id === 'cs-fac-anular-modal') csFacModalClose(e.target.id);
  });
})();
</script>
