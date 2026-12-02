<?php
/**
 * MOD-12 · FACTURACIÓN — formulario crear/editar (patrón cliente_form).
 * Tipo de factura · cliente (al elegirlo se filtran sus pólizas activas para
 * el policy_id opcional, con data-attrs + JS delegado) · concepto · base +
 * tipo de IVA (0/4/10/21) con cálculo en vivo de cuota y total · fechas ·
 * método de pago. Validación server-side con errores inline + repoblado old.
 * Entradas: ?id=N (editar) · ?client_id=N (nueva con cliente precargado).
 * Solo se editan facturas pendientes o vencidas (fac_save lo re-valida).
 */
require_once __DIR__ . '/../includes/ui.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$fac = $id > 0 ? cs_fetch('cs_facturas', $id) : null;
if ($id > 0 && !$fac) { echo '<div class="p-4 text-red-600 text-sm">Factura no encontrada (quizá está en la papelera).</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

if ($fac && !in_array($fac['status'], ['pendiente', 'vencida'], true)) {
    $lbl = cs_invoice_statuses()[$fac['status']]['label'] ?? $fac['status'];
    $du = cs_url('factura_detalle', ['id' => $id]);
    echo '<div class="max-w-xl bg-orange-50 border border-orange-200 rounded-xl p-4 flex items-start gap-2.5">
            <i data-lucide="lock" class="w-4 h-4 text-orange-600 mt-0.5 shrink-0"></i>
            <div><p class="text-[13px] font-semibold text-orange-800">La factura ' . s((string)$fac['invoice_number']) . ' está «' . s($lbl) . '» y no se puede editar.</p>
            <p class="text-[12px] text-orange-700 mt-0.5">Las facturas pagadas o anuladas son intocables; las fraccionadas se gestionan desde sus plazos.</p>
            <a href="' . s($du) . '" hx-get="' . s($du) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center gap-1 text-[12px] font-semibold text-indigo-600 hover:underline mt-2">Ir a la ficha de la factura →</a></div></div>';
    return;
}

// valor del campo: old (tras error) > registro > default
$v = function (string $k, $def = '') use ($old, $fac) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($fac !== null) return (string)($fac[$k] ?? $def);
    return (string)$def;
};
// decimales para inputs: old tal cual · registro formateado es-ES
$num = function (string $k) use ($old, $fac) {
    if ($old !== null) return (string)($old[$k] ?? '');
    $val = $fac[$k] ?? null;
    return ($val === null || $val === '') ? '' : number_format((float)$val, 2, ',', '.');
};

$type = $v('invoice_type', 'recibo_prima');
if (!isset(cs_invoice_types()[$type])) $type = 'recibo_prima';
$typeIcons = ['recibo_prima' => 'receipt', 'factura_honorarios' => 'file-text', 'nota_cargo' => 'file-plus'];

$clientId = (int)($old['client_id'] ?? ($fac['client_id'] ?? ($_GET['client_id'] ?? 0)));
$policyId = (int)($old['policy_id'] ?? ($fac['policy_id'] ?? 0));
$prefClient = (!$fac && $clientId) ? cs_fetch('cs_clients', $clientId, true) : null;

// Catálogos (añadiendo el valor actual si ya no está en el maestro)
$clientes = cs_clients_list();
if ($clientId && !in_array($clientId, array_map(fn($c) => (int)$c['id'], $clientes), true)) {
    $cur = cs_fetch('cs_clients', $clientId, true);
    if ($cur) $clientes[] = $cur;
}
// Pólizas activas de toda la cartera: el JS delegado filtra por data-client
$polizas = $pdo->query("SELECT id, client_id, policy_number, insurance_type, premium_annual
                        FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'
                        ORDER BY policy_number")->fetchAll();
if ($policyId && !in_array($policyId, array_map(fn($p) => (int)$p['id'], $polizas), true)) {
    $cur = cs_fetch('cs_polizas', $policyId, true);
    if ($cur) $polizas[] = $cur;
}

$curRate = $v('tax_rate', '0');
$curRate = in_array($curRate, ['4', '10', '21'], true) || (float)$curRate > 0 ? (string)(int)(float)$curRate : '0';
if (!in_array($curRate, ['0', '4', '10', '21'], true)) $curRate = '0';

// Cuota y total iniciales (el JS los recalcula en vivo)
$initBase  = $old !== null ? cs_dec($old['subtotal'] ?? '') : ($fac ? (float)$fac['subtotal'] : null);
$initIva   = $initBase !== null ? round($initBase * (float)$curRate / 100, 2) : null;
$initTotal = $initBase !== null ? round($initBase + $initIva, 2) : null;
$fmt = fn($n) => $n === null ? '—' : number_format($n, 2, ',', '.') . ' €';

$backUrl = $id > 0
    ? cs_url('factura_detalle', ['id' => $id])
    : ($clientId ? cs_url('cliente_detalle', ['id' => $clientId]) : cs_url('facturacion'));
$postUrl = 'router.php?view=correduria_factura_form&action=fac_save' . ($id ? '&id=' . $id : '');
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-4xl">
  <?php echo cs_page_header('receipt', $id > 0 ? 'Editar factura' : 'Nueva factura',
      $id > 0 ? s((string)$fac['invoice_number']) . ' · ' . s((string)$fac['client_name_cache']) : 'Emisión de recibo, honorarios o nota de cargo', '', $backUrl); ?>

  <?php if ($prefClient): ?>
  <div class="mb-4 flex items-center gap-2.5 bg-indigo-50 border border-indigo-200 rounded-lg px-3 py-2.5">
    <i data-lucide="user-check" class="w-4 h-4 text-indigo-600 shrink-0"></i>
    <p class="text-[12px] text-indigo-800">Nueva factura para el cliente <strong><?php echo s(cs_client_name($prefClient)); ?></strong> (precargado desde su ficha).</p>
  </div>
  <?php endif; ?>

  <form class="cs-form cs-fac-form space-y-4"
        hx-post="<?php echo s($postUrl); ?>" hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- 1 · Tipo de factura -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="tags" class="w-4 h-4 text-indigo-500"></i>1 · Tipo de factura</p>
      <div class="flex flex-wrap gap-2">
        <?php foreach (cs_invoice_types() as $k => $m): ?>
        <label class="flex-1 min-w-[160px] cursor-pointer">
          <!-- No migrar: radio sr-only; la tarjeta span es la superficie peer-checked visible. -->
          <input type="radio" name="invoice_type" value="<?php echo s($k); ?>" class="peer sr-only" <?php echo $type === $k ? 'checked' : ''; ?>>
          <span class="flex items-center justify-center gap-2 px-3 py-2.5 rounded-lg border text-[13px] font-semibold transition-colors
                       peer-checked:border-indigo-400 peer-checked:bg-indigo-50 peer-checked:text-indigo-700 border-slate-200 text-slate-500 hover:bg-slate-50">
            <i data-lucide="<?php echo s($typeIcons[$k] ?? 'receipt'); ?>" class="w-4 h-4"></i><?php echo s($m['label']); ?>
          </span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 2 · Cliente y póliza -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="user" class="w-4 h-4 text-indigo-500"></i>2 · Cliente y póliza asociada</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div><?php echo cs_label('Cliente', true); ?>
          <select name="client_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['client_id']) ? ' cs-invalid' : '' ?>">
            <option value="">— Selecciona cliente —</option>
            <?php foreach ($clientes as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $clientId === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s(cs_client_name($c) . ' · ' . (string)$c['nif']); ?></option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'client_id'); ?>
        </div>
        <div><?php echo cs_label('Póliza (opcional)'); ?>
          <select name="policy_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['policy_id']) ? ' cs-invalid' : '' ?>" <?php echo $clientId ? '' : 'disabled'; ?>>
            <option value="">— Sin póliza asociada —</option>
            <?php foreach ($polizas as $p):
                $match = $clientId && (int)$p['client_id'] === $clientId; ?>
            <option value="<?php echo (int)$p['id']; ?>" data-client="<?php echo (int)$p['client_id']; ?>"
                    <?php echo $match ? '' : 'hidden disabled'; ?> <?php echo $policyId === (int)$p['id'] ? 'selected' : ''; ?>>
              <?php echo s($p['policy_number'] . ' · ' . cs_type_label($p['insurance_type']) . ' · ' . cs_money($p['premium_annual']) . '/año'); ?>
            </option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'policy_id'); ?>
          <p data-fac-pol-hint class="hidden text-[11px] text-orange-600 mt-1 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Este cliente no tiene pólizas activas.</p>
          <p class="text-[10.5px] text-slate-400 mt-1">Solo se listan las pólizas activas del cliente elegido.</p>
        </div>
      </div>
    </div>

    <!-- 3 · Concepto e importes -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="euro" class="w-4 h-4 text-indigo-500"></i>3 · Concepto e importes</p>
      <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div class="md:col-span-4"><?php echo cs_label('Concepto', true); ?>
          <input type="text" name="concept" value="<?php echo s($v('concept')); ?>" placeholder="p.ej. Recibo anual prima hogar · Póliza HOG-2026-00123" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['concept']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'concept'); ?>
        </div>
        <div><?php echo cs_label('Base imponible (€)', true); ?>
          <input type="text" name="subtotal" inputmode="decimal" value="<?php echo s($num('subtotal')); ?>" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['subtotal']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'subtotal'); ?>
        </div>
        <div><?php echo cs_label('Tipo de IVA'); ?>
          <select name="tax_rate" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['tax_rate']) ? ' cs-invalid' : '' ?>">
            <?php foreach (['0' => 'Exento (0 %) — primas de seguro', '4' => '4 %', '10' => '10 %', '21' => '21 %'] as $k => $l): ?>
            <option value="<?php echo s($k); ?>" <?php echo $curRate === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cuota IVA</label>
          <input type="text" readonly data-fac-iva value="<?php echo s($fmt($initIva)); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium">
        </div>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Total factura</label>
          <input type="text" readonly data-fac-total value="<?php echo s($fmt($initTotal)); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium">
        </div>
      </div>
    </div>

    <!-- 4 · Fechas y cobro -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-500"></i>4 · Fechas y forma de cobro</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Fecha de emisión', true); ?>
          <input type="date" name="issue_date" value="<?php echo s($v('issue_date', date('Y-m-d'))); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['issue_date']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'issue_date'); ?>
        </div>
        <div><?php echo cs_label('Fecha de vencimiento', true); ?>
          <input type="date" name="due_date" value="<?php echo s($v('due_date', date('Y-m-d', strtotime('+30 days')))); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['due_date']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'due_date'); ?>
        </div>
        <div><?php echo cs_label('Método de pago previsto'); ?>
          <select name="payment_method" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['payment_method']) ? ' cs-invalid' : '' ?>">
            <option value="">—</option>
            <?php foreach (cs_payment_methods() as $k => $l): ?>
            <option value="<?php echo s($k); ?>" <?php echo $v('payment_method') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-3"><?php echo cs_label('Notas internas'); ?>
          <textarea name="notes" rows="2" placeholder="Observaciones, referencia del recibo de la compañía…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?><?= isset($errors['notes']) ? ' cs-invalid' : '' ?>"><?php echo s($v('notes')); ?></textarea>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i><?php echo $id > 0 ? 'Guardar cambios' : 'Emitir factura'; ?>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-factura-form">
(function () {
  if (window.__csFacturaFormInit) return;
  window.__csFacturaFormInit = true;

  function parseDec(s) {
    s = String(s || '').replace(/[\s€%]/g, '');
    if (s.indexOf(',') !== -1) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? null : n;
  }
  function fmt(n) {
    var parts = n.toFixed(2).split('.');
    return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1] + ' €';
  }

  // Cálculo en vivo de cuota de IVA y total
  window.csFacFormCalc = function (form) {
    if (!form) return;
    var base = parseDec((form.querySelector('[name=subtotal]') || {}).value);
    var rate = parseFloat((form.querySelector('[name=tax_rate]') || {}).value || '0');
    var ivaEl = form.querySelector('[data-fac-iva]');
    var totEl = form.querySelector('[data-fac-total]');
    if (!ivaEl || !totEl) return;
    if (base === null || base <= 0) { ivaEl.value = '—'; totEl.value = '—'; return; }
    var iva = Math.round(base * rate) / 100;
    ivaEl.value = fmt(iva);
    totEl.value = fmt(base + iva);
  };

  // Filtra las pólizas activas del cliente elegido (options con data-client)
  window.csFacFormPolicies = function (form, resetValue) {
    if (!form) return;
    var cliSel = form.querySelector('[name=client_id]');
    var polSel = form.querySelector('[name=policy_id]');
    if (!cliSel || !polSel) return;
    var cli = cliSel.value;
    var any = false;
    Array.prototype.forEach.call(polSel.options, function (o) {
      if (!o.value) return; // placeholder siempre visible
      var match = !!cli && o.getAttribute('data-client') === cli;
      o.hidden = !match;
      o.disabled = !match;
      if (match) any = true;
    });
    if (resetValue) polSel.value = '';
    else if (polSel.selectedOptions[0] && polSel.selectedOptions[0].disabled) polSel.value = '';
    polSel.disabled = !cli;
    var hint = form.querySelector('[data-fac-pol-hint]');
    if (hint) hint.classList.toggle('hidden', !cli || any);
  };

  // Delegación en document: sobrevive a los swaps de HTMX
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('.cs-fac-form [name=subtotal]')) csFacFormCalc(e.target.form);
  });
  document.addEventListener('change', function (e) {
    if (!e.target.matches) return;
    if (e.target.matches('.cs-fac-form [name=tax_rate]')) csFacFormCalc(e.target.form);
    if (e.target.matches('.cs-fac-form [name=client_id]')) csFacFormPolicies(e.target.form, true);
  });
})();
</script>
