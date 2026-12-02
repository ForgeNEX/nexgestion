<?php
/**
 * MOD-03 · PÓLIZAS — formulario crear/editar (patrón cliente_form).
 * Cliente/compañía/agente · nº de póliza con verificación asíncrona
 * (pol_check_number) · prima anual + periodicidad con cuota calculada en vivo ·
 * coberturas sugeridas por tipo (cs_coverage_suggestions) + campo libre ·
 * validación server-side con errores inline + repoblado con old.
 * Entradas: ?id=N (editar) · ?client_id=N (nueva póliza con cliente precargado).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$pol = $id > 0 ? cs_fetch('cs_polizas', $id) : null;
if ($id > 0 && !$pol) { echo '<div class="p-4 text-red-600 text-sm">Póliza no encontrada (quizá está en la papelera).</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

// valor del campo: old (tras error) > registro > default
$v = function (string $k, $def = '') use ($old, $pol) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($pol !== null) return (string)($pol[$k] ?? $def);
    return (string)$def;
};
// decimales para inputs: old tal cual · registro formateado es-ES
$num = function (string $k) use ($old, $pol) {
    if ($old !== null) return (string)($old[$k] ?? '');
    $val = $pol[$k] ?? null;
    return ($val === null || $val === '') ? '' : number_format((float)$val, 2, ',', '.');
};

$clientId = (int)($old['client_id'] ?? ($pol['client_id'] ?? ($_GET['client_id'] ?? 0)));
$prefClient = (!$pol && $clientId) ? cs_fetch('cs_clients', $clientId, true) : null;

$type   = $v('insurance_type', '');
$status = $v('status', 'activa') ?: 'activa';
$freq   = $v('payment_frequency', 'anual');
if (!isset(cs_frequencies()[$freq])) $freq = 'anual';

// Coberturas: seleccionadas (checkboxes del tipo actual) + resto en campo libre
if ($old !== null) {
    $covSel   = array_values(array_filter(array_map('trim', (array)($old['coverages'] ?? []))));
    $covExtra = trim((string)($old['coverages_extra'] ?? ''));
} else {
    $stored   = $pol ? (json_decode((string)$pol['coverages'], true) ?: []) : [];
    $sugCur   = cs_coverage_suggestions()[$type] ?? [];
    $covSel   = array_values(array_intersect($stored, $sugCur));
    $covExtra = implode(', ', array_values(array_diff($stored, $sugCur)));
}

// Catálogos (añadiendo el valor actual si ya no está activo en el maestro)
$clientes = cs_clients_list();
if ($clientId && !in_array($clientId, array_map(fn($c) => (int)$c['id'], $clientes), true)) {
    $cur = cs_fetch('cs_clients', $clientId, true);
    if ($cur) $clientes[] = $cur;
}
$companias = cs_companies_list();
$curCia = (int)$v('company_id', 0);
if ($curCia && !in_array($curCia, array_map(fn($c) => (int)$c['id'], $companias), true)) {
    $cur = cs_fetch('cs_companies', $curCia, true);
    if ($cur) $companias[] = $cur;
}
$agentes = cs_agents_list();
$curAg = (int)$v('agent_id', 0);
if ($curAg && !in_array($curAg, array_map(fn($a) => (int)$a['id'], $agentes), true)) {
    $cur = cs_fetch('cs_agents', $curAg, true);
    if ($cur) $agentes[] = $cur;
}

$objLabels = [];
foreach (array_keys(cs_insurance_types()) as $k) $objLabels[$k] = cs_pol_object_label($k);

$backUrl = $id > 0
    ? cs_url('poliza_detalle', ['id' => $id])
    : ($clientId ? cs_url('cliente_detalle', ['id' => $clientId]) : cs_url('polizas'));
$postUrl = 'router.php?view=correduria_poliza_form&action=pol_save'
    . ($id ? '&id=' . $id : '') . (!$id && $clientId ? '&client_id=' . $clientId : '');

$initJson = json_encode([
    'tipo'      => $type,
    'status'    => $status,
    'covSel'    => $covSel,
    'prima'     => $num('premium_annual'),
    'frecuencia'=> $freq,
    'number'    => $v('policy_number'),
    'policyId'  => $id,
    'numMsg'    => '', 'numOk' => true,
    'sug'       => cs_coverage_suggestions(),
    'freqDiv'   => array_map(fn($m) => (int)$m['div'], cs_frequencies()),
    'freqLabel' => array_map(fn($m) => $m['label'], cs_frequencies()),
    'objLabels' => $objLabels,
], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-4xl">
  <?php echo cs_page_header('shield-plus', $id > 0 ? 'Editar póliza' : 'Nueva póliza',
      $id > 0 ? s($pol['policy_number']) . ' · ' . s((string)$pol['client_name_cache']) : 'Alta de contrato en la cartera', '', $backUrl); ?>

  <?php if ($prefClient): ?>
  <div class="mb-4 flex items-center gap-2.5 bg-indigo-50 border border-indigo-200 rounded-lg px-3 py-2.5">
    <i data-lucide="user-check" class="w-4 h-4 text-indigo-600 shrink-0"></i>
    <p class="text-[12px] text-indigo-800">Nueva póliza para el asegurado <strong><?php echo s(cs_client_name($prefClient)); ?></strong> (precargado desde su ficha).</p>
  </div>
  <?php endif; ?>

  <form class="cs-form cs-pol-form space-y-4" x-data='csPolForm(<?php echo $initJson; ?>)'
        hx-post="<?php echo s($postUrl); ?>" hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- 1 · Tomador y asignación -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="user" class="w-4 h-4 text-indigo-500"></i>1 · Tomador y asignación</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Asegurado tomador', true); ?>
          <select name="client_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['client_id']) ? ' cs-invalid' : '' ?>">
            <option value="">— Selecciona asegurado —</option>
            <?php foreach ($clientes as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $clientId === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s(cs_client_name($c) . ' · ' . (string)$c['nif']); ?></option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'client_id'); ?>
        </div>
        <div><?php echo cs_label('Compañía aseguradora', true); ?>
          <select name="company_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['company_id']) ? ' cs-invalid' : '' ?>">
            <option value="">— Selecciona compañía —</option>
            <?php foreach ($companias as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $curCia === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s($c['name']); ?></option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'company_id'); ?>
        </div>
        <div><?php echo cs_label('Agente responsable'); ?>
          <select name="agent_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['agent_id']) ? ' cs-invalid' : '' ?>">
            <option value="">— Sin asignar —</option>
            <?php foreach ($agentes as $a): ?>
            <option value="<?php echo (int)$a['id']; ?>" <?php echo $curAg === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'agent_id'); ?>
        </div>
      </div>
    </div>

    <!-- 2 · Contrato -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>2 · Datos del contrato</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Tipo de seguro', true); ?>
          <select name="insurance_type" x-model="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['insurance_type']) ? ' cs-invalid' : '' ?>">
            <option value="">— Selecciona tipo —</option>
            <?php foreach (cs_insurance_types() as $k => $m): ?>
            <option value="<?php echo s($k); ?>" <?php echo $type === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'insurance_type'); ?>
        </div>
        <div><?php echo cs_label('Ramo / producto'); ?>
          <input type="text" name="insurance_ramo" value="<?php echo s($v('insurance_ramo')); ?>" placeholder="p.ej. Todo riesgo con franquicia" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['insurance_ramo']) ? ' cs-invalid' : '' ?>">
        </div>
        <div><?php echo cs_label('Nº de póliza', true); ?>
          <input type="text" name="policy_number" x-model="number" @blur="checkNumber()" placeholder="p.ej. AUT-2026-01234" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'block', 'mono'), ENT_QUOTES) ?><?= isset($errors['policy_number']) ? ' cs-invalid' : '' ?>">
          <?php echo cs_field_error($errors, 'policy_number'); ?>
          <p x-show="numMsg" x-cloak class="text-[11px] mt-1" :class="numOk ? 'text-emerald-600' : 'text-red-600'" x-text="numMsg"></p>
        </div>
        <div><?php echo cs_label('Fecha de inicio', true); ?>
          <input type="date" name="start_date" value="<?php echo s($v('start_date')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['start_date']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'start_date'); ?>
        </div>
        <div><?php echo cs_label('Fecha de vencimiento', true); ?>
          <input type="date" name="end_date" value="<?php echo s($v('end_date')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['end_date']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'end_date'); ?>
        </div>
        <div><?php echo cs_label('Estado'); ?>
          <select name="status" x-model="status" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['status']) ? ' cs-invalid' : '' ?>">
            <?php foreach (cs_policy_statuses() as $k => $m): ?>
            <option value="<?php echo s($k); ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div x-show="status === 'cancelada'" x-cloak class="md:col-span-3">
          <div class="flex flex-wrap items-end gap-3 bg-red-50 border border-red-200 rounded-lg p-3">
            <div class="min-w-[220px]">
              <?php echo cs_label('Motivo de cancelación', true); ?>
              <select name="cancel_reason" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['cancel_reason']) ? ' cs-invalid' : '' ?>">
                <?php $curReason = $v('cancel_reason', 'otro') ?: 'otro';
                foreach (cs_cancel_reasons() as $k => $lbl): ?>
                <option value="<?php echo s($k); ?>" <?php echo $curReason === $k ? 'selected' : ''; ?>><?php echo s($lbl); ?></option>
                <?php endforeach; ?>
              </select><?php echo cs_field_error($errors, 'cancel_reason'); ?>
            </div>
            <p class="text-[11.5px] text-red-700 flex-1 pb-1.5">Al guardar como cancelada se registrará el motivo en el historial y se cerrarán las gestiones de renovación vivas.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- 3 · Prima y comisión -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="euro" class="w-4 h-4 text-indigo-500"></i>3 · Prima y comisión</p>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div><?php echo cs_label('Prima anual (€)', true); ?>
          <input type="text" name="premium_annual" inputmode="decimal" x-model="prima" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['premium_annual']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'premium_annual'); ?>
        </div>
        <div><?php echo cs_label('Periodicidad de pago'); ?>
          <select name="payment_frequency" x-model="frecuencia" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['payment_frequency']) ? ' cs-invalid' : '' ?>">
            <?php foreach (cs_frequencies() as $k => $m): ?>
            <option value="<?php echo s($k); ?>" <?php echo $freq === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cuota por recibo (<span x-text="freqLabel[frecuencia] || ''"></span>)</label>
          <input type="text" readonly :value="cuota()" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> text-secondary font-medium">
        </div>
        <div><?php echo cs_label('Forma de pago'); ?>
          <select name="payment_method" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['payment_method']) ? ' cs-invalid' : '' ?>">
            <option value="">—</option>
            <?php foreach (cs_payment_methods() as $k => $lbl): ?>
            <option value="<?php echo s($k); ?>" <?php echo $v('payment_method') === $k ? 'selected' : ''; ?>><?php echo s($lbl); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Comisión (%)'); ?>
          <input type="text" name="commission_rate" inputmode="decimal" value="<?php echo s($num('commission_rate')); ?>" placeholder="Vacío = estructura de compañía" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['commission_rate']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'commission_rate'); ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Si se deja vacío se aplica la estructura de la compañía (MOD-07).</p>
        </div>
        <div><?php echo cs_label('Alerta de renovación (días antes)'); ?>
          <input type="number" name="renewal_alert_days" min="1" max="365" value="<?php echo (int)($v('renewal_alert_days', 30) ?: 30); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['renewal_alert_days']) ? ' cs-invalid' : '' ?>">
        </div>
        <div><?php echo cs_label('Capital asegurado (€)'); ?>
          <input type="text" name="insured_capital" inputmode="decimal" value="<?php echo s($num('insured_capital')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['insured_capital']) ? ' cs-invalid' : '' ?>">
        </div>
        <div><?php echo cs_label('Franquicia (€)'); ?>
          <input type="text" name="deductible" inputmode="decimal" value="<?php echo s($num('deductible')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['deductible']) ? ' cs-invalid' : '' ?>">
        </div>
      </div>
    </div>

    <!-- 4 · Coberturas y riesgo -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="shield-check" class="w-4 h-4 text-indigo-500"></i>4 · Coberturas y riesgo asegurado</p>
      <p class="text-[11px] font-semibold text-slate-400 uppercase mb-1.5">Coberturas sugeridas para el tipo seleccionado</p>
      <div class="flex flex-wrap gap-1.5 mb-1" data-auto-animate="1">
        <template x-for="c in (sug[tipo] || [])" :key="c">
          <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"
                 :class="covSel.includes(c) ? 'border-emerald-300 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100'">
            <input type="checkbox" name="coverages[]" :value="c" x-model="covSel" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
            <span x-text="c"></span>
          </label>
        </template>
      </div>
      <p x-show="!(sug[tipo] || []).length" x-cloak class="text-[11.5px] text-secondary mb-1">Este tipo no tiene coberturas sugeridas: usa el campo libre.</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-2">
        <div class="md:col-span-2"><?php echo cs_label('Otras coberturas (separadas por coma)'); ?>
          <input type="text" name="coverages_extra" value="<?php echo s($covExtra); ?>" placeholder="p.ej. Vehículo de sustitución, Accesorios…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['coverages_extra']) ? ' cs-invalid' : '' ?>">
        </div>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span x-text="objLabels[tipo] || 'Objeto asegurado'"></span></label>
          <input type="text" name="insured_object" value="<?php echo s($v('insured_object')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['insured_object']) ? ' cs-invalid' : '' ?>">
        </div>
        <div><?php echo cs_label('Beneficiario / asegurado adicional'); ?>
          <input type="text" name="beneficiary" value="<?php echo s($v('beneficiary')); ?>" placeholder="p.ej. Herederos legales" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['beneficiary']) ? ' cs-invalid' : '' ?>">
        </div>
      </div>
    </div>

    <!-- 5 · Notas -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="sticky-note" class="w-4 h-4 text-indigo-500"></i>5 · Notas internas</p>
      <textarea name="notes" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?><?= isset($errors['notes']) ? ' cs-invalid' : '' ?>" placeholder="Condiciones particulares, incidencias, acuerdos…"><?php echo s($v('notes')); ?></textarea>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i><?php echo $id > 0 ? 'Guardar cambios' : 'Crear póliza'; ?>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-poliza-form">
(function () {
  var factory = function (init) {
    init = init || {};
    return {
      tipo: init.tipo || '', status: init.status || 'activa',
      covSel: init.covSel || [],
      prima: init.prima || '', frecuencia: init.frecuencia || 'anual',
      number: init.number || '', policyId: init.policyId || 0,
      numMsg: '', numOk: true,
      sug: init.sug || {}, freqDiv: init.freqDiv || {}, freqLabel: init.freqLabel || {}, objLabels: init.objLabels || {},
      cuota: function () {
        var s = String(this.prima || '').replace(/[\s€]/g, '');
        if (s.indexOf(',') !== -1) s = s.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(s);
        var div = this.freqDiv[this.frecuencia] || 1;
        if (isNaN(n) || n <= 0) return '—';
        return (n / div).toFixed(2).replace('.', ',') + ' €';
      },
      checkNumber: function () {
        var self = this;
        var n = String(this.number || '').trim();
        if (!n) { this.numMsg = ''; this.numOk = true; return; }
        fetch('router.php?view=correduria_polizas&action=pol_check_number&number=' + encodeURIComponent(n) + '&id=' + (this.policyId || 0),
              { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { if (!j) return; self.numOk = !!j.available; self.numMsg = j.msg || ''; })
          .catch(function () { /* silencio: la validación definitiva es server-side */ });
      }
    };
  };
  window.csPolForm = factory;
  var register = function () {
    if (!window.Alpine) return;
    window.Alpine.data('csPolForm', factory);
  };
  if (window.Alpine) register();
  else document.addEventListener('alpine:init', register, { once: true });
})();
</script>
