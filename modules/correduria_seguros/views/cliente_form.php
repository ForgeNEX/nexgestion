<?php
/**
 * MOD-02 · CLIENTES — formulario crear/editar.
 * 6 secciones · toggle particular/empresa (Alpine) · validación server-side
 * con errores inline + repoblado con old · validación on-blur en cliente.
 */
require_once __DIR__ . '/../includes/ui.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$cli = $id > 0 ? cs_fetch('cs_clients', $id) : null;
if ($id > 0 && !$cli) { echo '<div class="p-4 text-red-600 text-sm">Asegurado no encontrado.</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

// valor del campo: old (tras error) > registro > default
$v = function (string $k, $def = '') use ($old, $cli) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($cli !== null) return (string)($cli[$k] ?? $def);
    return (string)$def;
};
$agentes = cs_agents_list();
$backUrl = $id > 0 ? cs_url('cliente_detalle', ['id' => $id]) : cs_url('clientes');
$type    = $v('client_type', 'particular') ?: 'particular';
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-4xl">
  <?php echo cs_page_header('user-plus', $id > 0 ? 'Editar asegurado' : 'Nuevo asegurado',
      $id > 0 ? s(cs_client_name($cli)) . ' · #' . $id : 'Alta en la cartera de asegurados', '', $backUrl); ?>

  <form class="cs-form cs-cli-form space-y-4" x-data="{ tipo: '<?php echo s($type); ?>' }"
        hx-post="<?php echo s('router.php?view=correduria_cliente_form&action=cli_save' . ($id ? '&id=' . $id : '')); ?>"
        hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- 1 · Tipo de asegurado -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="toggle-left" class="w-4 h-4 text-indigo-500"></i>1 · Tipo de asegurado</p>
      <div class="flex gap-2">
        <?php foreach (cs_client_types() as $k => $m): ?>
        <label class="flex-1 cursor-pointer">
          <!-- No migrar: radio sr-only; el estado visible vive en el span peer-checked. Ver STACK_CORE_UI.md § Cuando NO migrar. -->
          <input type="radio" name="client_type" value="<?php echo s($k); ?>" x-model="tipo" class="peer sr-only" <?php echo $type === $k ? 'checked' : ''; ?>>
          <span class="flex items-center justify-center gap-2 px-3 py-2.5 rounded-lg border text-[13px] font-semibold transition-colors
                       peer-checked:border-indigo-400 peer-checked:bg-indigo-50 peer-checked:text-indigo-700 border-slate-200 text-slate-500 hover:bg-slate-50">
            <i data-lucide="<?php echo s($m['icon']); ?>" class="w-4 h-4"></i><?php echo s($m['label']); ?>
          </span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 2 · Datos personales / de empresa -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="id-card" class="w-4 h-4 text-indigo-500"></i>2 · <span x-text="tipo === 'empresa' ? 'Datos de la empresa' : 'Datos personales'"></span></p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <template x-if="tipo === 'particular'">
          <div class="contents">
            <div><?php echo cs_label('Nombre', true); ?><input type="text" name="first_name" value="<?php echo s($v('first_name')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['first_name']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'first_name'); ?></div>
            <div><?php echo cs_label('Apellidos', true); ?><input type="text" name="last_name" value="<?php echo s($v('last_name')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['last_name']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'last_name'); ?></div>
          </div>
        </template>
        <template x-if="tipo === 'empresa'">
          <div class="md:col-span-2"><?php echo cs_label('Razón social', true); ?><input type="text" name="company_name" value="<?php echo s($v('company_name')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['company_name']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'company_name'); ?></div>
        </template>
        <div><?php echo cs_label('NIF / NIE / CIF', true); ?>
          <input type="text" name="nif" value="<?php echo s($v('nif')); ?>" data-validate="nif" maxlength="12" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['nif']) ? ' cs-invalid' : '' ?> uppercase">
          <?php echo cs_field_error($errors, 'nif'); ?><p data-live-error class="hidden text-[11px] text-red-600 mt-1">Formato de NIF/NIE/CIF no válido.</p>
        </div>
        <template x-if="tipo === 'particular'">
          <div><?php echo cs_label('Fecha de nacimiento'); ?><input type="date" name="birth_date" value="<?php echo s($v('birth_date')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['birth_date']) ? ' cs-invalid' : '' ?>"></div>
        </template>
        <div><?php echo cs_label('Ocupación / actividad'); ?><input type="text" name="occupation" value="<?php echo s($v('occupation')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['occupation']) ? ' cs-invalid' : '' ?>"></div>
      </div>
    </div>

    <!-- 3 · Contacto -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="phone" class="w-4 h-4 text-indigo-500"></i>3 · Datos de contacto</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Email'); ?>
          <input type="email" name="email" value="<?php echo s($v('email')); ?>" data-validate="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['email']) ? ' cs-invalid' : '' ?>">
          <?php echo cs_field_error($errors, 'email'); ?><p data-live-error class="hidden text-[11px] text-red-600 mt-1">Formato de email no válido.</p>
        </div>
        <div><?php echo cs_label('Móvil'); ?>
          <input type="tel" name="phone_mobile" value="<?php echo s($v('phone_mobile')); ?>" data-validate="phone" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['phone_mobile']) ? ' cs-invalid' : '' ?>">
          <?php echo cs_field_error($errors, 'phone_mobile'); ?><p data-live-error class="hidden text-[11px] text-red-600 mt-1">Teléfono no válido (9-12 dígitos).</p>
        </div>
        <div><?php echo cs_label('Teléfono fijo'); ?><input type="tel" name="phone_landline" value="<?php echo s($v('phone_landline')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['phone_landline']) ? ' cs-invalid' : '' ?>"></div>
      </div>
    </div>

    <!-- 4 · Dirección -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="map-pin" class="w-4 h-4 text-indigo-500"></i>4 · Dirección</p>
      <div class="grid grid-cols-1 md:grid-cols-6 gap-3">
        <div class="md:col-span-3"><?php echo cs_label('Dirección'); ?><input type="text" name="address" value="<?php echo s($v('address')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['address']) ? ' cs-invalid' : '' ?>"></div>
        <div><?php echo cs_label('C.P.'); ?><input type="text" name="postal_code" value="<?php echo s($v('postal_code')); ?>" maxlength="10" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['postal_code']) ? ' cs-invalid' : '' ?>"></div>
        <div><?php echo cs_label('Ciudad'); ?><input type="text" name="city" value="<?php echo s($v('city')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['city']) ? ' cs-invalid' : '' ?>"></div>
        <div><?php echo cs_label('Provincia'); ?><input type="text" name="province" value="<?php echo s($v('province')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['province']) ? ' cs-invalid' : '' ?>"></div>
      </div>
    </div>

    <!-- 5 · Información adicional -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="info" class="w-4 h-4 text-indigo-500"></i>5 · Información adicional</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><?php echo cs_label('Agente responsable', true); ?>
          <select name="agent_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['agent_id']) ? ' cs-invalid' : '' ?>">
            <option value="">— Selecciona agente —</option>
            <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)$v('agent_id') === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
          </select><?php echo cs_field_error($errors, 'agent_id'); ?>
        </div>
        <div><?php echo cs_label('Estado'); ?>
          <select name="status" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['status']) ? ' cs-invalid' : '' ?>">
            <?php foreach (cs_client_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $v('status', 'activo') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Origen'); ?>
          <select name="origin" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['origin']) ? ' cs-invalid' : '' ?>">
            <?php foreach (cs_client_origins() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $v('origin', 'manual') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-3"><?php echo cs_label('Notas'); ?><textarea name="notes" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?><?= isset($errors['notes']) ? ' cs-invalid' : '' ?>"><?php echo s($v('notes')); ?></textarea></div>
      </div>
    </div>

    <!-- 6 · Accesos y consentimientos -->
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="shield-check" class="w-4 h-4 text-indigo-500"></i>6 · Accesos y consentimientos</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <label class="flex items-start gap-2.5 p-3 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer" x-data="{gdpr: <?php echo $v('gdpr_consent', '0') ? 'true' : 'false'; ?>}">
          <input type="hidden" name="gdpr_consent" value="0">
          <input type="checkbox" name="gdpr_consent" value="1" x-model="gdpr" class="mt-0.5 <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" <?php echo $v('gdpr_consent', '0') ? 'checked' : ''; ?>>
          <span class="flex-1">
            <span class="block text-[12.5px] font-semibold text-primary">Consentimiento RGPD firmado</span>
            <span class="block text-[11px] text-secondary">Tratamiento de datos para mediación de seguros (MOD-16).</span>
            <span x-show="gdpr" x-cloak class="block mt-1.5">
              <input type="date" name="gdpr_consent_date" value="<?php echo s($v('gdpr_consent_date') ?: date('Y-m-d')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
            </span>
          </span>
        </label>
        <label class="flex items-start gap-2.5 p-3 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer">
          <input type="hidden" name="portal_access" value="0">
          <input type="checkbox" name="portal_access" value="1" class="mt-0.5 <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" <?php echo $v('portal_access', '0') ? 'checked' : ''; ?>>
          <span>
            <span class="block text-[12.5px] font-semibold text-primary">Acceso al portal del asegurado</span>
            <span class="block text-[11px] text-secondary">Podrá consultar sus pólizas y abrir siniestros (MOD-19). La invitación se envía desde Portal Asegurado.</span>
          </span>
        </label>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i><?php echo $id > 0 ? 'Guardar cambios' : 'Crear asegurado'; ?>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cliente-form">
(function () {
  if (window.__csClienteFormInit) return;
  window.__csClienteFormInit = true;
  // Validación en tiempo real on-blur (regla UI §6) — delegación global
  var RX = {
    nif: /^(\d{8}[A-Za-z]|[XYZxyz]\d{7}[A-Za-z]|[A-HJ-NP-SUVWa-hj-np-suvw]\d{7}[0-9A-Ja-j])$/,
    email: /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/,
    phone: /^[+\d][\d\s\-()]{8,15}$/
  };
  document.addEventListener('blur', function (e) {
    var el = e.target;
    if (!el.matches || !el.matches('[data-validate]')) return;
    var rx = RX[el.getAttribute('data-validate')];
    var err = el.parentElement.querySelector('[data-live-error]');
    if (!rx || !err) return;
    var bad = el.value.trim() !== '' && !rx.test(el.value.trim());
    err.classList.toggle('hidden', !bad);
    el.classList.toggle('border-red-300', bad);
  }, true);
})();
</script>
