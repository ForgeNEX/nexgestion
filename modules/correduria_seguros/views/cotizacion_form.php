<?php
/**
 * MOD-05 · MULTICOTIZACIÓN — formulario crear/editar.
 * Sección 1: destinatario (cliente buscable / prospecto / póliza a renovar).
 * Sección 2: opciones de compañías (repetidor Alpine, 1-10 filas, radio
 * "recomendada", prima mensual autocalculada).
 * Sección 3: vinculación. Errores inline + repoblado con old.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id    = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$quote = $id > 0 ? cs_fetch('cs_cotizaciones', $id) : null;
if ($id > 0 && !$quote) { echo '<div class="p-4 text-red-600 text-sm">Cotización no encontrada.</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

$v = function (string $k, $def = '') use ($old, $quote) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($quote !== null) return (string)($quote[$k] ?? $def);
    return (string)$def;
};

// ── Prefills desde GET (cliente / prospecto / póliza a renovar) ─────────────
$prefClient  = null; $prefProspect = null; $prefPolicy = null;
$clientId    = (int)($old['client_id'] ?? $quote['client_id'] ?? ($_GET['client_id'] ?? 0));
$prospectId  = (int)($old['prospect_id'] ?? $quote['prospect_id'] ?? ($_GET['prospect_id'] ?? 0));
$renewalId   = (int)($old['renewal_policy_id'] ?? $quote['renewal_policy_id'] ?? ($_GET['renewal_policy_id'] ?? 0));
if ($clientId)   $prefClient   = cs_fetch('cs_clients', $clientId, true);
if ($prospectId) $prefProspect = cs_fetch('cs_prospectos', $prospectId, true);
if ($renewalId)  $prefPolicy   = cs_fetch('cs_polizas', $renewalId, true);
if (!$clientId && $prefPolicy && $prefPolicy['client_id']) {
    $clientId = (int)$prefPolicy['client_id'];
    $prefClient = cs_fetch('cs_clients', $clientId, true);
}
$prospectName = $prefProspect ? (trim(($prefProspect['first_name'] ?? '') . ' ' . ($prefProspect['last_name'] ?? '')) ?: (string)$prefProspect['company_name']) : '';
$clientLabel = $prefClient
    ? cs_client_name($prefClient) . (!empty($prefClient['nif']) ? ' · ' . (string)$prefClient['nif'] : '')
    : ($clientId > 0 ? 'Cliente #' . $clientId : '');

// Tipo/objeto/capital heredados de la póliza a renovar si es cotización nueva
$defType    = $v('insurance_type', $prefPolicy['insurance_type'] ?? ($prefProspect['insurance_type'] ?? 'otros'));
$defObject  = $v('insured_object', $prefPolicy['insured_object'] ?? '');
$defCapital = $old['insured_capital'] ?? ($quote['insured_capital'] ?? ($prefPolicy['insured_capital'] ?? null));

// ── Estado inicial del repetidor de opciones ─────────────────────────────────
$optionsInit = [];
$recommendedIdx = 0;
if ($old !== null && !empty($old['opt']) && is_array($old['opt'])) {
    foreach (array_values($old['opt']) as $i => $o) {
        $optionsInit[] = [
            'company_id' => (string)($o['company_id'] ?? ''), 'product_name' => (string)($o['product_name'] ?? ''),
            'premium_annual' => (string)($o['premium_annual'] ?? ''), 'coverages' => (string)($o['coverages'] ?? ''),
            'exclusions' => (string)($o['exclusions'] ?? ''), 'deductible' => (string)($o['deductible'] ?? ''),
            'notes' => (string)($o['notes'] ?? ''),
        ];
    }
    $recommendedIdx = (int)($old['opt_recommended'] ?? 0);
} elseif ($quote !== null) {
    foreach (cs_cot_options($pdo, $id) as $i => $o) {
        $optionsInit[] = [
            'company_id' => (string)$o['company_id'], 'product_name' => (string)$o['product_name'],
            'premium_annual' => $o['premium_annual'] !== null ? number_format((float)$o['premium_annual'], 2, ',', '.') : '',
            'coverages' => implode(', ', json_decode((string)$o['coverages'], true) ?: []),
            'exclusions' => implode(', ', json_decode((string)$o['exclusions'], true) ?: []),
            'deductible' => $o['deductible'] !== null ? number_format((float)$o['deductible'], 2, ',', '.') : '',
            'notes' => (string)$o['notes'],
        ];
        if ($o['is_recommended']) $recommendedIdx = $i;
    }
}
if (!$optionsInit) {
    $optionsInit[] = ['company_id' => '', 'product_name' => '', 'premium_annual' => '', 'coverages' => '', 'exclusions' => '', 'deductible' => '', 'notes' => ''];
}

$agentes   = cs_agents_list();
$companias = cs_companies_list();
$backUrl   = $id > 0 ? cs_url('cotizacion_detalle', ['id' => $id]) : cs_url('cotizaciones');
$initJson  = json_encode([
    'options' => $optionsInit, 'recommended' => $recommendedIdx,
    'clientId' => $clientId ?: '', 'clientName' => $clientLabel,
], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-5xl">
  <?php echo cs_page_header('clipboard-list', $id > 0 ? 'Editar cotización' : 'Nueva cotización',
      $id > 0 ? s($quote['quote_number']) : 'Comparativa multicompañía', '', $backUrl); ?>

  <form class="cs-form space-y-4" x-data='csCotForm(<?php echo $initJson; ?>)'
        hx-post="<?php echo s('router.php?view=correduria_cotizacion_form&action=cot_save' . ($id ? '&id=' . $id : '')); ?>"
        hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">
    <input type="hidden" name="prospect_id" value="<?php echo $prospectId ?: ''; ?>">
    <input type="hidden" name="renewal_policy_id" value="<?php echo $renewalId ?: ''; ?>">

    <!-- 1 · Destinatario y riesgo -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="user-search" class="w-4 h-4 text-indigo-500"></i>1 · Cliente y riesgo a cotizar</p>

      <?php if ($prefProspect): ?>
      <div class="mb-3 flex items-center gap-2.5 bg-purple-50 border border-purple-200 rounded-lg px-3 py-2.5">
        <i data-lucide="trending-up" class="w-4 h-4 text-purple-600 shrink-0"></i>
        <p class="text-[12px] text-purple-800 flex-1">Cotización para el prospecto <strong><?php echo s($prospectName); ?></strong> (<?php echo s($prefProspect['lead_number']); ?>). Si no seleccionas cliente, la propuesta queda vinculada al prospecto.</p>
      </div>
      <?php endif; ?>
      <?php if ($prefPolicy): ?>
      <div class="mb-3 flex items-center gap-2.5 bg-sky-50 border border-sky-200 rounded-lg px-3 py-2.5">
        <i data-lucide="refresh-ccw" class="w-4 h-4 text-sky-600 shrink-0"></i>
        <p class="text-[12px] text-sky-800 flex-1">Propuesta de renovación de la póliza <strong><?php echo s($prefPolicy['policy_number']); ?></strong> · prima actual <?php echo cs_money($prefPolicy['premium_annual']); ?>.</p>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="relative">
          <?php echo cs_label('Cliente' . ($prefProspect ? '' : ' *')); ?>
          <div class="flex gap-1.5">
            <div class="relative flex-1 min-w-0">
              <select id="cs-cot-client" name="client_id" x-model="clientId" @change="syncClientSelection($event.target)"
                      data-core-select data-core-select-engine="pines" data-core-select-search="true"
                      data-core-select-placeholder="Cliente: buscar por nombre o NIF"
                      class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($errors['client_id']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
                <option value="">Buscar cliente por nombre o NIF…</option>
                <?php if ($clientId > 0): ?><option value="<?php echo $clientId; ?>" selected><?php echo s($clientLabel); ?></option><?php endif; ?>
              </select>
            </div>
            <button type="button" x-show="clientId" x-cloak @click="clearClient()"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Quitar cliente">✕</button>
            <a href="<?php echo s(cs_url('cliente_form')); ?>" hx-get="<?php echo s(cs_url('cliente_form')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Nuevo cliente"><i data-lucide="user-plus" class="w-4 h-4"></i></a>
          </div>
          <?php echo cs_field_error($errors, 'client_id'); ?>
        </div>
        <div><?php echo cs_label('Tipo de seguro', true); ?>
          <select name="insurance_type" class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($errors['insurance_type']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
            <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $defType === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'insurance_type'); ?>
        </div>
        <div class="md:col-span-2"><?php echo cs_label('Descripción del riesgo', true); ?>
          <textarea name="risk_description" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm') . (isset($errors['risk_description']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>" placeholder="¿Qué se asegura y en qué condiciones?"><?php echo s($v('risk_description')); ?></textarea>
          <?php echo cs_field_error($errors, 'risk_description'); ?>
        </div>
        <div><?php echo cs_label('Objeto asegurado'); ?><input type="text" name="insured_object" value="<?php echo s($defObject); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['insured_object']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"></div>
        <div class="grid grid-cols-2 gap-3">
          <div><?php echo cs_label('Capital asegurado (€)'); ?><input type="text" name="insured_capital" inputmode="decimal" value="<?php echo s($defCapital !== null && $defCapital !== '' ? (is_numeric($defCapital) ? number_format((float)$defCapital, 2, ',', '.') : (string)$defCapital) : ''); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['insured_capital']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"></div>
          <div><?php echo cs_label('Válida hasta', true); ?><input type="date" name="valid_until" value="<?php echo s($v('valid_until', date('Y-m-d', strtotime('+30 days')))); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['valid_until']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"><?php echo cs_field_error($errors, 'valid_until'); ?></div>
        </div>
        <div><?php echo cs_label('Agente', true); ?>
          <select name="agent_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($errors['agent_id']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php $selAg = (int)$v('agent_id', $prefPolicy['agent_id'] ?? ($prefProspect['agent_id'] ?? 0));
            foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo $selAg === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'agent_id'); ?>
        </div>
        <div><?php echo cs_label('Notas internas'); ?><input type="text" name="notes" value="<?php echo s($v('notes')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['notes']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"></div>
      </div>
    </div>

    <!-- 2 · Opciones de compañías -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <div class="flex items-center justify-between mb-2.5">
        <p class="text-[12px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="layers" class="w-4 h-4 text-indigo-500"></i>2 · Opciones de compañías <span class="text-[11px] font-normal text-secondary">(mín. 1 · máx. 10)</span></p>
        <button type="button" @click="addOption()" x-show="options.length < 10"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir opción</button>
      </div>
      <?php echo cs_field_error($errors, 'options'); ?>
      <div class="space-y-3" data-auto-animate="1">
        <template x-for="(o, i) in options" :key="i">
          <div class="rounded-xl border p-3.5 relative" :class="parseInt(recommended) === i ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/40'">
            <div class="flex items-center justify-between mb-2.5">
              <p class="text-[11.5px] font-bold text-slate-500 uppercase tracking-wide">Opción <span x-text="i + 1"></span></p>
              <div class="flex items-center gap-2">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5" :class="parseInt(recommended) === i ? 'text-amber-600' : 'text-slate-400 hover:text-amber-500'">
                  <!-- No migrar: radio sr-only; Alpine refleja la opción recomendada en la etiqueta visible. -->
                  <input type="radio" name="opt_recommended" :value="i" x-model="recommended" class="sr-only">
                  <i data-lucide="star" class="w-3.5 h-3.5"></i> Recomendada
                </label>
                <button type="button" @click="removeOption(i)" x-show="options.length > 1"
                        class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Quitar opción">✕</button>
              </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5">
              <div><?php echo cs_label('Compañía', true); ?>
                <select :name="'opt[' + i + '][company_id]'" x-model="o.company_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                  <option value="">— Compañía —</option>
                  <?php foreach ($companias as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo s($c['name']); ?></option><?php endforeach; ?>
                </select>
              </div>
              <div><?php echo cs_label('Producto / tarifa'); ?><input type="text" :name="'opt[' + i + '][product_name]'" x-model="o.product_name" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div class="grid grid-cols-2 gap-2.5">
                <div><?php echo cs_label('Prima anual €', true); ?><input type="text" inputmode="decimal" :name="'opt[' + i + '][premium_annual]'" x-model="o.premium_annual" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
                <div><?php echo cs_label('≈ mensual'); ?><input type="text" :value="monthly(o)" readonly class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium"></div>
              </div>
              <div class="md:col-span-2"><?php echo cs_label('Coberturas (separadas por coma)'); ?><input type="text" :name="'opt[' + i + '][coverages]'" x-model="o.coverages" placeholder="RC Obligatoria, Robo, Lunas…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div><?php echo cs_label('Franquicia €'); ?><input type="text" inputmode="decimal" :name="'opt[' + i + '][deductible]'" x-model="o.deductible" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div class="md:col-span-2"><?php echo cs_label('Exclusiones (separadas por coma)'); ?><input type="text" :name="'opt[' + i + '][exclusions]'" x-model="o.exclusions" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div><?php echo cs_label('Notas'); ?><input type="text" :name="'opt[' + i + '][notes]'" x-model="o.notes" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
            </div>
          </div>
        </template>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i><?php echo $id > 0 ? 'Guardar cambios' : 'Crear cotización'; ?>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cotizacion-form">
(function () {
  var factory = function (init) {
    init = init || { options: [], recommended: 0, clientId: '', clientName: '' };
    return {
      options: init.options && init.options.length ? init.options : [{ company_id: '', product_name: '', premium_annual: '', coverages: '', exclusions: '', deductible: '', notes: '' }],
      recommended: init.recommended || 0,
      clientId: init.clientId || '', clientName: init.clientName || '',
      initialClientId: String(init.clientId || ''), initialClientName: String(init.clientName || ''),
      clientSearchSequence: 0, clientSearchTimer: null,
      init() {
        var self = this;
        var form = this.$el && this.$el.matches('form') ? this.$el : (this.$el && this.$el.querySelector('form'));
        if (!form) return;
        var select = form.querySelector('#cs-cot-client');
        form.addEventListener('input', function (event) {
          if (!event.target.matches('[data-core-select-pines-search]')) return;
          self.scheduleClientSearch(event.target.value);
        });
        form.addEventListener('reset', function () {
          self.clientSearchSequence++;
          if (self.clientSearchTimer !== null) window.clearTimeout(self.clientSearchTimer);
          self.clientSearchTimer = null;
          window.setTimeout(function () {
            self.syncClientSelection(select);
            self.clientName = self.clientId === self.initialClientId ? self.initialClientName : self.clientName;
            self.syncClientTrigger(select);
          }, 0);
        });
        var mount = function () {
          if (window.CoreSelect && select) window.CoreSelect.mount(form);
          self.syncClientTrigger(select);
        };
        if (typeof this.$nextTick === 'function') this.$nextTick(mount);
        else mount();
      },
      clientSelectOptions(results) {
        var options = [{ value: '', label: 'Buscar cliente por nombre o NIF…' }];
        var known = { '': true };
        function add(value, label) {
          value = String(value == null ? '' : value);
          if (!value || known[value]) return;
          known[value] = true;
          options.push({ value: value, label: String(label || ('Cliente #' + value)) });
        }
        add(this.initialClientId, this.initialClientName);
        add(this.clientId, this.clientName);
        (Array.isArray(results) ? results : []).forEach(function (client) {
          if (!client || client.id == null) return;
          var label = String(client.name || ('Cliente #' + client.id));
          if (client.nif) label += ' · ' + client.nif;
          add(client.id, label);
        });
        return options;
      },
      setClientSelectOptions(results) {
        var select = this.$el && this.$el.querySelector('#cs-cot-client');
        if (!select || !window.CoreSelect) return;
        window.CoreSelect.setOptions(select, this.clientSelectOptions(results), this.clientId);
        this.syncClientTrigger(select);
      },
      syncClientTrigger(select) {
        if (!select) return;
        var trigger = select.__coreSelectPinesWrapper && select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]');
        if (!trigger) return;
        if (select.classList.contains('cs-invalid') || select.classList.contains('has-error')) trigger.setAttribute('aria-invalid', 'true');
        else trigger.removeAttribute('aria-invalid');
      },
      syncClientSelection(select) {
        if (!select) return;
        this.clientId = window.CoreSelect ? String(window.CoreSelect.getValue(select) || '') : String(select.value || '');
        var selected = Array.from(select.options || []).find(function (option) { return option.value === this.clientId; }, this);
        this.clientName = selected && this.clientId ? selected.textContent : (this.clientId === this.initialClientId ? this.initialClientName : '');
        if (this.clientId) select.classList.remove('cs-invalid');
        this.syncClientTrigger(select);
      },
      addOption() {
        if (this.options.length >= 10) return;
        this.options.push({ company_id: '', product_name: '', premium_annual: '', coverages: '', exclusions: '', deductible: '', notes: '' });
      },
      removeOption(i) {
        if (this.options.length <= 1) return;
        this.options.splice(i, 1);
        if (parseInt(this.recommended) >= this.options.length) this.recommended = 0;
      },
      monthly(o) {
        var raw = String(o.premium_annual || '').replace(/\./g, '').replace(',', '.');
        var n = parseFloat(raw);
        if (isNaN(n) || n <= 0) return '—';
        return (n / 12).toFixed(2).replace('.', ',') + ' €';
      },
      scheduleClientSearch(query) {
        var self = this;
        var term = String(query || '').trim();
        var sequence = ++this.clientSearchSequence;
        if (this.clientSearchTimer !== null) window.clearTimeout(this.clientSearchTimer);
        this.clientSearchTimer = null;
        if (term.length < 2) { this.setClientSelectOptions([]); return; }
        this.clientSearchTimer = window.setTimeout(function () {
          self.clientSearchTimer = null;
          self.searchClient(term, sequence);
        }, 300);
      },
      searchClient(query, sequence) {
        var self = this;
        var term = String(query || '').trim();
        if (typeof sequence === 'undefined') sequence = ++this.clientSearchSequence;
        if (term.length < 2) { this.setClientSelectOptions([]); return; }
        fetch('router.php?view=correduria_clientes&action=cli_search&q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } })
          .then(function (response) { if (!response.ok) throw new Error('Error buscando clientes'); return response.json(); })
          .then(function (payload) {
            if (sequence !== self.clientSearchSequence) return;
            self.setClientSelectOptions(payload && payload.results || []);
          })
          .catch(function () {
            if (sequence === self.clientSearchSequence) self.setClientSelectOptions([]);
          });
      },
      clearClient() {
        this.clientSearchSequence++;
        if (this.clientSearchTimer !== null) window.clearTimeout(this.clientSearchTimer);
        this.clientSearchTimer = null;
        this.clientId = '';
        this.clientName = '';
        var select = this.$el && this.$el.querySelector('#cs-cot-client');
        if (!select || !window.CoreSelect) return;
        var search = select.__coreSelectPinesWrapper && select.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-search]');
        if (search) search.value = '';
        this.setClientSelectOptions([]);
        window.CoreSelect.setValue(select, '');
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
    };
  };
  window.csCotForm = factory;
  var register = function () {
    if (!window.Alpine) return;
    window.Alpine.data('csCotForm', factory);
  };
  if (window.Alpine) register();
  else document.addEventListener('alpine:init', register, { once: true });
})();
</script>
