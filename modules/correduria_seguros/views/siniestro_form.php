<?php
/**
 * MOD-06 · SINIESTROS — formulario de apertura/edición de parte.
 * La póliza manda: al elegirla se autocompleta cliente/compañía/tipo/vigencia
 * (data-attrs + JS delegado) y se acotan las fechas válidas de ocurrencia.
 * Validación server-side en sin_save con errores inline + repoblado con old.
 * Enlaces entrantes: ?client_id=N (cliente_detalle) y ?policy_id=N preseleccionan.
 */
require_once __DIR__ . '/../includes/ui.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$sin = $id > 0 ? cs_fetch('cs_siniestros', $id) : null;
if ($id > 0 && !$sin) { echo '<div class="p-4 text-red-600 text-sm">Siniestro no encontrado.</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

// valor del campo: old (tras error) > registro > default
$v = function (string $k, $def = '') use ($old, $sin) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($sin !== null) return (string)($sin[$k] ?? $def);
    return (string)$def;
};

// ── Pólizas seleccionables (activas; el agente solo ve su cartera) ───────────
$clientId = (int)($_GET['client_id'] ?? 0);
$polizas  = $pdo->query("SELECT id, policy_number, insurance_type, client_id, client_name_cache, company_name_cache, start_date, end_date, deductible
                         FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'" . cs_scope_sql()
                       . ' ORDER BY ' . ($clientId > 0 ? "(client_id = {$clientId}) DESC, " : '') . 'policy_number')->fetchAll();
// al editar, incluir la póliza actual aunque ya no esté activa
if ($sin && $sin['policy_id'] && !in_array((int)$sin['policy_id'], array_map(fn($p) => (int)$p['id'], $polizas), true)) {
    $cur = cs_fetch('cs_polizas', (int)$sin['policy_id'], true);
    if ($cur) array_unshift($polizas, $cur);
}
$selPol = (int)$v('policy_id', 0);
if ($selPol === 0 && (int)($_GET['policy_id'] ?? 0) > 0) $selPol = (int)$_GET['policy_id'];
if ($selPol === 0 && $clientId > 0) {
    foreach ($polizas as $p) if ((int)$p['client_id'] === $clientId) { $selPol = (int)$p['id']; break; }
}
$polSel = null;
foreach ($polizas as $p) if ((int)$p['id'] === $selPol) { $polSel = $p; break; }

$importe = $v('estimated_amount');
if ($old === null && $sin && $sin['estimated_amount'] !== null) $importe = number_format((float)$sin['estimated_amount'], 2, ',', '.');

$backUrl = $id > 0 ? cs_url('siniestro_detalle', ['id' => $id]) : cs_url('siniestros');
$hoy = date('Y-m-d');
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-4xl">
  <?php echo cs_page_header('triangle-alert', $id > 0 ? 'Editar siniestro' : 'Nuevo siniestro',
      $id > 0 ? s($sin['claim_number']) . ' · ' . s((string)$sin['client_name_cache']) : 'Apertura de parte de siniestro',
      '', $backUrl, $id > 0 ? 'Volver al expediente' : 'Volver a siniestros'); ?>

  <form class="cs-form cs-sin-form space-y-4"
        hx-post="<?php echo s('router.php?view=correduria_siniestro_form&action=sin_save' . ($id ? '&id=' . $id : '')); ?>"
        hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- 1 · Póliza afectada -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="shield" class="w-4 h-4 text-indigo-500"></i>1 · Póliza afectada</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2"><?php echo cs_label('Póliza', true); ?>
          <select name="policy_id" id="cs-sin-policy" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar póliza"
                  class="<?php echo s(ui_field_classes('select', 'sm') . (isset($errors['policy_id']) ? ' cs-invalid' : '')); ?>">
            <option value="">— Selecciona la póliza —</option>
            <?php foreach ($polizas as $p): ?>
            <option value="<?php echo (int)$p['id']; ?>"
                    data-client="<?php echo s((string)($p['client_name_cache'] ?: '—')); ?>"
                    data-company="<?php echo s((string)($p['company_name_cache'] ?: '—')); ?>"
                    data-type="<?php echo s(cs_type_label($p['insurance_type'])); ?>"
                    data-start="<?php echo s((string)$p['start_date']); ?>"
                    data-end="<?php echo s((string)$p['end_date']); ?>"
                    <?php echo $selPol === (int)$p['id'] ? 'selected' : ''; ?>>
              <?php echo s($p['policy_number'] . ' · ' . ($p['client_name_cache'] ?: '—') . ' · ' . cs_type_label($p['insurance_type']) . ' (' . ($p['company_name_cache'] ?: '—') . ')'); ?>
            </option>
            <?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'policy_id'); ?>
        </div>
        <div id="cs-sin-pol-info" class="md:col-span-2 rounded-lg border border-indigo-100 bg-indigo-50/50 px-3 py-2.5 text-[12px] text-slate-600 <?php echo $polSel ? '' : 'hidden'; ?>">
          <span class="inline-flex items-center gap-1.5 mr-4"><i data-lucide="user" class="w-3.5 h-3.5 text-indigo-500"></i>Tomador: <strong data-sin-info="client"><?php echo s((string)($polSel['client_name_cache'] ?? '—') ?: '—'); ?></strong></span>
          <span class="inline-flex items-center gap-1.5 mr-4"><i data-lucide="building-2" class="w-3.5 h-3.5 text-indigo-500"></i>Compañía: <strong data-sin-info="company"><?php echo s((string)($polSel['company_name_cache'] ?? '—') ?: '—'); ?></strong></span>
          <span class="inline-flex items-center gap-1.5 mr-4"><i data-lucide="tag" class="w-3.5 h-3.5 text-indigo-500"></i>Ramo: <strong data-sin-info="type"><?php echo s($polSel ? cs_type_label($polSel['insurance_type']) : '—'); ?></strong></span>
          <span class="inline-flex items-center gap-1.5"><i data-lucide="calendar-range" class="w-3.5 h-3.5 text-indigo-500"></i>Vigencia: <strong data-sin-info="vigencia"><?php echo $polSel ? cs_date_es($polSel['start_date']) . ' → ' . cs_date_es($polSel['end_date']) : '—'; ?></strong></span>
        </div>
        <div><?php echo cs_label('Nº siniestro de la compañía'); ?>
          <input type="text" name="company_claim_number" value="<?php echo s($v('company_claim_number')); ?>" placeholder="Ref. asignada por la aseguradora"
                 class="<?php echo s(ui_field_classes('text', 'sm') . (isset($errors['company_claim_number']) ? ' cs-invalid' : '')); ?>"><?php echo cs_field_error($errors, 'company_claim_number'); ?>
        </div>
      </div>
    </div>

    <!-- 2 · El siniestro -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="flame" class="w-4 h-4 text-indigo-500"></i>2 · Datos del siniestro</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Fecha de ocurrencia', true); ?>
          <input type="date" name="incident_date" id="cs-sin-incident" value="<?php echo s($v('incident_date')); ?>" max="<?php echo $hoy; ?>"
                 class="<?php echo s(ui_field_classes('text', 'sm') . (isset($errors['incident_date']) ? ' cs-invalid' : '')); ?>"><?php echo cs_field_error($errors, 'incident_date'); ?>
          <p class="text-[10.5px] text-slate-400 mt-1">No puede ser futura y debe caer dentro de la vigencia de la póliza.</p>
        </div>
        <div class="md:col-span-2"><?php echo cs_label('Lugar del siniestro'); ?>
          <input type="text" name="location" value="<?php echo s($v('location')); ?>" placeholder="Dirección, vía, aeropuerto…"
                 class="<?php echo s(ui_field_classes('text', 'sm') . (isset($errors['location']) ? ' cs-invalid' : '')); ?>"><?php echo cs_field_error($errors, 'location'); ?>
        </div>
        <div class="md:col-span-3"><?php echo cs_label('Descripción de lo ocurrido', true); ?>
          <textarea name="description" rows="4" placeholder="Relato de los hechos, daños observados, terceros implicados…"
                    class="<?php echo s(ui_field_classes('textarea', 'sm') . (isset($errors['description']) ? ' cs-invalid' : '')); ?>"><?php echo s($v('description')); ?></textarea>
          <?php echo cs_field_error($errors, 'description'); ?>
        </div>
      </div>
    </div>

    <!-- 3 · Valoración y prioridad -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="euro" class="w-4 h-4 text-indigo-500"></i>3 · Valoración y prioridad</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div><?php echo cs_label('Importe reclamado estimado'); ?>
          <input type="text" name="estimated_amount" value="<?php echo s($importe); ?>" inputmode="decimal" placeholder="1.234,56"
                 class="<?php echo s(ui_field_classes('text', 'sm') . (isset($errors['estimated_amount']) ? ' cs-invalid' : '')); ?>"><?php echo cs_field_error($errors, 'estimated_amount'); ?>
        </div>
        <div><?php echo cs_label('Prioridad'); ?>
          <select name="priority" data-core-select data-core-select-engine="native"
                  class="<?php echo s(ui_field_classes('select', 'sm') . (isset($errors['priority']) ? ' cs-invalid' : '')); ?>">
            <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $v('priority', 'media') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i><?php echo $id > 0 ? 'Guardar cambios' : 'Abrir siniestro'; ?>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-siniestro-form">
(function () {
  if (window.__csSiniestroFormInit) return;
  window.__csSiniestroFormInit = true;

  // Autocompletado del panel de póliza + acotado de fechas (delegación global:
  // el formulario se re-renderiza tras errores y el listener sobrevive)
  function csSinSyncPolicy(sel) {
    var info = document.getElementById('cs-sin-pol-info');
    var date = document.getElementById('cs-sin-incident');
    if (!info) return;
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { info.classList.add('hidden'); if (date) { date.min = ''; } return; }
    var set = function (k, v) {
      var el = info.querySelector('[data-sin-info="' + k + '"]');
      if (el) el.textContent = v || '—';
    };
    var es = function (iso) {
      if (!iso) return '—';
      var p = iso.split('-');
      return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
    };
    set('client', opt.getAttribute('data-client'));
    set('company', opt.getAttribute('data-company'));
    set('type', opt.getAttribute('data-type'));
    set('vigencia', es(opt.getAttribute('data-start')) + ' → ' + es(opt.getAttribute('data-end')));
    info.classList.remove('hidden');
    if (date) {
      var start = opt.getAttribute('data-start') || '';
      var end = opt.getAttribute('data-end') || '';
      var today = new Date().toISOString().slice(0, 10);
      date.min = start;
      date.max = (end && end < today) ? end : today;
    }
  }
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-sin-policy') csSinSyncPolicy(e.target);
  });
})();
</script>
