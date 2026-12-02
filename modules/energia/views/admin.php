<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para configurar catalogos.</p></div>';
    return;
}
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canManage = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_admin.gestionar', $groupId);
if (!$canManage) {
    echo '<div class="rounded-lg border border-secondary/10 bg-surface px-4 py-3 text-sm text-secondary">La configuración sectorial requiere permiso de administración de Energía.</div>';
    return;
}
$countryCodes = energia_address_country_codes($pdo);
$serviceFieldsConfig = energia_service_fields_config($pdo);
$serviceFieldsJsonPretty = json_encode($serviceFieldsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$calculatorConfig = energia_calculator_config($pdo);
$calculatorJsonPretty = json_encode($calculatorConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$renewalAlertSettings = energia_renewal_alert_settings($pdo);
$contractAutomationSettings = energia_contract_automation_settings($pdo);
$statusCatalog = energia_estados($pdo);
$selectedCountryCodes = array_values(array_filter(array_map('trim', explode(',', strtolower($countryCodes)))));
$countryOptions = [
    'es' => 'España',
    'pt' => 'Portugal',
    'fr' => 'Francia',
    'it' => 'Italia',
    'de' => 'Alemania',
    'gb' => 'Reino Unido',
    'ie' => 'Irlanda',
    'be' => 'Bélgica',
    'nl' => 'Países Bajos',
    'ch' => 'Suiza',
    'at' => 'Austria',
    'lu' => 'Luxemburgo',
];
$comer = $pdo->query('SELECT * FROM mod_energia_comercializadoras ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
$ger = $pdo->query('SELECT * FROM mod_energia_gerencias ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="space-y-6" data-core-select-engine="native">
  <?php $moduleHeroActionsHtml = ''; $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Catálogos base'; $moduleHeroDescription = 'Configuración técnica del módulo: direcciones, servicios, automatizaciones y catálogos.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
  <section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
    <h3 class="font-display font-bold text-primary">Autocompletado de direcciones</h3>
    <p class="label-mono text-[10px] text-secondary">Selecciona países permitidos para sugerencias postales. Si no seleccionas ninguno se usa España.</p>
    <form id="energia-country-settings-form" hx-post="router.php?view=energia_admin&action=save_settings" hx-target="#main-content" class="space-y-3">
      <div class="flex flex-wrap gap-2">
        <button type="button" id="energia-country-only-es" class="px-3 py-1.5 rounded-md border border-secondary/20 bg-neutral text-primary label-mono text-[10px] uppercase">Solo España</button>
        <button type="button" id="energia-country-eu-main" class="px-3 py-1.5 rounded-md border border-secondary/20 bg-neutral text-primary label-mono text-[10px] uppercase">UE principal</button>
      </div>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
        <?php foreach ($countryOptions as $code => $label): ?>
          <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20 bg-neutral text-sm text-primary">
            <input
              type="checkbox"
              class="energia-country-checkbox"
              value="<?php echo s($code); ?>"
              <?php echo in_array($code, $selectedCountryCodes, true) ? 'checked' : ''; ?>
            >
            <span><?php echo s($label); ?></span>
            <span class="label-mono text-[9px] text-secondary"><?php echo s(strtoupper($code)); ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <input id="energia-address-country-codes" type="hidden" name="address_country_codes" value="<?php echo s($countryCodes); ?>">
      <div class="space-y-2 pt-3 border-t border-secondary/10">
        <p class="label-mono text-[10px] text-secondary">Campos técnicos por tipo de contrato (JSON editable)</p>
        <textarea name="service_fields_json" rows="18" class="w-full bg-neutral px-3 py-2 rounded-md text-xs border border-secondary/20 font-mono"><?php echo s((string) $serviceFieldsJsonPretty); ?></textarea>
        <p class="label-mono text-[9px] text-secondary">Formato: por servicio (electricidad/gas/movil/fibra/mixto) con items {key,label,type,required,metric,options[]}</p>
      </div>
      <div class="space-y-2 pt-3 border-t border-secondary/10">
        <p class="label-mono text-[10px] text-secondary">Calculadora de ahorro (JSON editable)</p>
        <textarea name="calculator_json" rows="18" class="w-full bg-neutral px-3 py-2 rounded-md text-xs border border-secondary/20 font-mono"><?php echo s((string) $calculatorJsonPretty); ?></textarea>
        <p class="label-mono text-[9px] text-secondary">Formato: por servicio con parámetros libres como `saving_percent`, `monthly_target`, `power_price_year`, `energy_price_kwh` o `fixed_price_year`.</p>
      </div>
      <div class="space-y-3 pt-3 border-t border-secondary/10">
        <div>
          <p class="label-mono text-[10px] text-secondary">Alertas automáticas de renovación</p>
          <p class="label-mono text-[9px] text-secondary">Activa el provider modular `module.lifecycle.collect` para generar avisos y tareas sobre contratos pendientes de renovar.</p>
        </div>
        <label class="inline-flex items-center gap-2 text-sm text-primary">
          <input type="checkbox" name="renewal_alerts_enabled" value="1" <?php echo !empty($renewalAlertSettings['enabled']) ? 'checked' : ''; ?>>
          <span>Activar alertas automáticas de renovación</span>
        </label>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <label class="block">
            <span class="label-mono text-[10px] text-secondary">Ventana de aviso (días)</span>
            <input name="renewal_alert_days" type="number" min="0" max="365" value="<?php echo (int) ($renewalAlertSettings['lead_days'] ?? 30); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
          </label>
          <label class="inline-flex items-center gap-2 pt-6 text-sm text-primary">
            <input type="checkbox" name="renewal_alert_create_task" value="1" <?php echo !empty($renewalAlertSettings['create_task']) ? 'checked' : ''; ?>>
            <span>Crear tarea además de notificación</span>
          </label>
        </div>
        <label class="block max-w-md">
          <span class="label-mono text-[10px] text-secondary">Escalado de avisos (días antes)</span>
          <input name="renewal_alert_escalation_days" value="<?php echo s(implode(',', (array) ($renewalAlertSettings['escalation_days'] ?? [30, 7, 1]))); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
          <span class="mt-1 block label-mono text-[9px] text-secondary">Por ejemplo: 30,7,1. El aviso de 1 día incluye correo; cada escalón se entrega una sola vez.</span>
        </label>
      </div>
      <div class="space-y-3 pt-3 border-t border-secondary/10">
        <div>
          <p class="label-mono text-[10px] text-secondary">Automatización inmediata por eventos de contrato</p>
          <p class="label-mono text-[9px] text-secondary">Dispara acciones core al crear contrato y al entrar en activación o baja/cancelación, sin depender del cron.</p>
        </div>
        <label class="inline-flex items-center gap-2 text-sm text-primary">
          <input type="checkbox" name="contract_events_enabled" value="1" <?php echo !empty($contractAutomationSettings['enabled']) ? 'checked' : ''; ?>>
          <span>Activar automatización inmediata de contratos</span>
        </label>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_events_create_task" value="1" <?php echo !empty($contractAutomationSettings['create_task']) ? 'checked' : ''; ?>>
            <span>Crear tarea en activación y baja/cancelación</span>
          </label>
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_events_create_note" value="1" <?php echo !empty($contractAutomationSettings['create_note']) ? 'checked' : ''; ?>>
            <span>Crear nota en ficha de cliente asociada</span>
          </label>
        </div>
        <label class="inline-flex items-center gap-2 text-sm text-primary">
          <input type="checkbox" name="contract_events_fire_webhook" value="1" <?php echo !empty($contractAutomationSettings['fire_webhook']) ? 'checked' : ''; ?>>
          <span>Emitir webhook saliente (`energia.contract.*`) con payload contractual resuelto</span>
        </label>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2">
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_notifications_hierarchy_enabled" value="1" <?php echo !empty($contractAutomationSettings['notify_hierarchy']) ? 'checked' : ''; ?>>
            <span>Avisar a director y gerente de la gerencia</span>
          </label>
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_notifications_admins_enabled" value="1" <?php echo !empty($contractAutomationSettings['notify_admins']) ? 'checked' : ''; ?>>
            <span>Avisar también a administradores</span>
          </label>
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_notifications_email_critical" value="1" <?php echo !empty($contractAutomationSettings['email_critical']) ? 'checked' : ''; ?>>
            <span>Enviar correo en bajas, incidencias críticas y vencimientos</span>
          </label>
          <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="contract_auto_expire_enabled" value="1" <?php echo !empty($contractAutomationSettings['auto_expire']) ? 'checked' : ''; ?>>
            <span>Marcar automáticamente vencimientos sin renovación</span>
          </label>
        </div>
        <label class="block max-w-sm">
          <span class="label-mono text-[10px] text-secondary">Estado al vencer</span>
          <select name="contract_auto_expire_status" data-core-select class="mt-1 w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <?php foreach ($statusCatalog as $statusDefinition): if ((int) ($statusDefinition['activo'] ?? 0) !== 1) continue; ?>
              <option value="<?php echo s((string) ($statusDefinition['clave'] ?? '')); ?>" <?php echo (string) ($contractAutomationSettings['auto_expire_status'] ?? 'vencido') === (string) ($statusDefinition['clave'] ?? '') ? 'selected' : ''; ?>><?php echo s((string) ($statusDefinition['nombre'] ?? '')); ?></option>
            <?php endforeach; ?>
          </select>
          <span class="mt-1 block label-mono text-[9px] text-secondary">Sólo se aplica a Activo, Contratado o Contratado CAE sin renovación hija activa.</span>
        </label>
      </div>
      <button class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar</button>
    </form>
    <script>
    (() => {
      const form = document.getElementById('energia-country-settings-form');
      if (!form) return;
      const hidden = document.getElementById('energia-address-country-codes');
      const checks = Array.from(form.querySelectorAll('.energia-country-checkbox'));
      const onlyEsBtn = document.getElementById('energia-country-only-es');
      const euMainBtn = document.getElementById('energia-country-eu-main');
      const setChecked = (codes) => {
        const set = new Set(codes.map((c) => String(c).toLowerCase()));
        checks.forEach((c) => {
          c.checked = set.has(String(c.value || '').toLowerCase());
        });
        sync();
      };
      const sync = () => {
        const selected = checks.filter((c) => c.checked).map((c) => String(c.value || '').trim().toLowerCase()).filter(Boolean);
        hidden.value = selected.length ? selected.join(',') : 'es';
      };
      checks.forEach((c) => c.addEventListener('change', sync));
      onlyEsBtn?.addEventListener('click', () => setChecked(['es']));
      euMainBtn?.addEventListener('click', () => setChecked(['es', 'pt', 'fr', 'it', 'de', 'be', 'nl', 'ie', 'lu', 'at']));
      form.addEventListener('submit', sync);
      sync();
    })();
    </script>
  </section>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
      <h3 class="font-display font-bold text-primary">Comercializadoras</h3>
      <form hx-post="router.php?view=energia_admin&action=upsert_catalog" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-4 gap-2">
        <input type="hidden" name="catalog" value="comercializadora">
        <input name="nombre" required placeholder="Nombre" class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <select name="servicio" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option>electricidad</option><option>gas</option><option>movil</option><option>fibra</option><option>mixto</option></select>
        <input name="comision_base" type="number" step="0.01" placeholder="Comision" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <input name="cuenta_ingreso" placeholder="Cuenta ingreso (700...)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <input name="cuenta_empresa" placeholder="Cuenta empresa (705...)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <input name="cuenta_gerencia" placeholder="Cuenta gerencia (410...)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <input name="cuenta_comercial" placeholder="Cuenta comercial (465...)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <button class="md:col-span-4 px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Agregar</button>
      </form>
      <ul class="space-y-2"><?php foreach($comer as $r): ?><li class="text-sm text-secondary"><?php echo s((string)$r['nombre']); ?> · <?php echo s((string)$r['servicio']); ?> · <?php echo number_format((float)$r['comision_base'],2); ?> € · <?php echo s((string)($r['cuenta_ingreso'] ?? '-')); ?>/<?php echo s((string)($r['cuenta_empresa'] ?? '-')); ?>/<?php echo s((string)($r['cuenta_gerencia'] ?? '-')); ?>/<?php echo s((string)($r['cuenta_comercial'] ?? '-')); ?></li><?php endforeach; ?></ul>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
      <h3 class="font-display font-bold text-primary">Gerencias</h3>
      <form hx-post="router.php?view=energia_admin&action=upsert_catalog" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-2 gap-2">
        <input type="hidden" name="catalog" value="gerencia">
        <input name="nombre" required placeholder="Nombre gerencia" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <input name="descripcion" placeholder="Descripcion" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <button class="md:col-span-2 px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Agregar</button>
      </form>
      <ul class="space-y-2"><?php foreach($ger as $r): ?><li class="text-sm text-secondary"><?php echo s((string)$r['nombre']); ?><?php if(!empty($r['descripcion'])): ?> · <?php echo s((string)$r['descripcion']); ?><?php endif; ?></li><?php endforeach; ?></ul>
    </section>
  </div>
</div>
