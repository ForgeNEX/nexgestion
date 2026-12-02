<?php
/**
 * AJUSTES DEL CRM — tabs: Sistema (cs_settings editables) · Módulos (registro
 * de los 20 con toggle) · Papelera (soft-deletes restaurables) · Jobs (estado
 * del scheduler) · Rol demo (probar matriz de permisos).
 */
require_once __DIR__ . '/../includes/ui.php';

$flash = $module_action_result ?? null;
cs_require('ver');
$tab = (string)($_GET['tab'] ?? 'sistema');
if (!in_array($tab, ['sistema', 'modulos', 'papelera', 'jobs'], true)) $tab = 'sistema';
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros">
  <?php echo cs_page_header('settings-2', 'Ajustes del CRM', 'Configuración, módulos, papelera y scheduler', ''); ?>
  <?php echo cs_tabs([
      'sistema'  => ['label' => 'Sistema',  'icon' => 'sliders-horizontal', 'url' => cs_url('ajustes', ['tab' => 'sistema'])],
      'modulos'  => ['label' => 'Módulos',  'icon' => 'blocks',             'url' => cs_url('ajustes', ['tab' => 'modulos'])],
      'papelera' => ['label' => 'Papelera', 'icon' => 'trash-2',            'url' => cs_url('ajustes', ['tab' => 'papelera'])],
      'jobs'     => ['label' => 'Tareas programadas', 'icon' => 'clock',    'url' => cs_url('ajustes', ['tab' => 'jobs'])],
  ], $tab); ?>

<?php if ($tab === 'sistema'):
    $groups = [];
    foreach ($pdo->query("SELECT * FROM cs_settings WHERE setting_group != 'system' ORDER BY setting_group, setting_key") as $r) {
        $groups[$r['setting_group']][] = $r;
    }
    $demoAgents = cs_agents_list();
    $groupLabels = ['marca' => 'Identidad de la correduría', 'facturacion' => 'Facturación', 'tickets' => 'Atención al cliente', 'renovaciones' => 'Renovaciones', 'portal' => 'Portal del cliente', 'general' => 'General'];
?>
  <form onsubmit="return csSettingsSave(this)" class="max-w-3xl space-y-4">
    <?php foreach ($groups as $g => $items): ?>
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-3"><?php echo s($groupLabels[$g] ?? ucfirst($g)); ?></p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <?php foreach ($items as $it): ?>
        <div class="<?php echo in_array($it['setting_key'], ['brand_address'], true) ? 'md:col-span-2' : ''; ?>">
          <?php $settingControlId = 'cs-setting-' . (string)$it['setting_key']; ?>
          <label for="<?php echo s($settingControlId); ?>" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo s((string)($it['label'] ?: $it['setting_key'])); ?></label>
          <?php if ($it['type'] === 'boolean'): ?>
            <select data-core-select data-core-select-engine="native" id="<?php echo s($settingControlId); ?>" name="settings[<?php echo s($it['setting_key']); ?>]" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="1" <?php echo $it['setting_value'] ? 'selected' : ''; ?>>Sí</option>
              <option value="0" <?php echo !$it['setting_value'] ? 'selected' : ''; ?>>No</option>
            </select>
          <?php else: ?>
            <input id="<?php echo s($settingControlId); ?>" type="<?php echo $it['type'] === 'number' ? 'number' : 'text'; ?>" name="settings[<?php echo s($it['setting_key']); ?>]"
                   value="<?php echo s((string)$it['setting_value']); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-bold text-primary mb-1">Rol de demostración</p>
      <p class="text-[11.5px] text-secondary mb-3">Cambia el rol de tu sesión para probar la matriz de permisos (admin · agente con cartera propia · solo lectura).</p>
      <div class="flex flex-wrap gap-3">
        <select name="demo_role" aria-label="Rol de demostración" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
          <?php foreach (['admin' => 'Administrador', 'agente' => 'Agente (su cartera)', 'lectura' => 'Solo lectura'] as $k => $l): ?>
          <option value="<?php echo $k; ?>" <?php echo cs_role() === $k ? 'selected' : ''; ?>><?php echo $l; ?></option>
          <?php endforeach; ?>
        </select>
        <select name="demo_agent_id" aria-label="Agente de demostración" data-core-select data-core-select-options-count="<?php echo count($demoAgents); ?>" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
          <?php foreach ($demoAgents as $a): ?>
          <option value="<?php echo (int)$a['id']; ?>" <?php echo cs_agent_id() === (int)$a['id'] ? 'selected' : ''; ?>>Agente: <?php echo s(cs_agent_name($a)); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
      <i data-lucide="save" class="w-4 h-4"></i>Guardar ajustes</button>
  </form>

<?php elseif ($tab === 'modulos'): ?>
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 max-w-5xl">
    <?php
    $reg = [];
    foreach ($pdo->query('SELECT * FROM cs_modules') as $r) $reg[strtoupper($r['slug'])] = $r;
    foreach (cs_crm_modules() as $slug => $m):
        $row = $reg[$slug] ?? null;
        $active = $row ? (bool)$row['is_active'] : false; ?>
    <div class="bg-surface rounded-xl border <?php echo $active ? 'border-slate-200' : 'border-dashed border-slate-300 opacity-70'; ?> p-4 flex items-center gap-3">
      <span class="w-9 h-9 rounded-lg <?php echo $active ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-400'; ?> flex items-center justify-center shrink-0">
        <i data-lucide="<?php echo s($m['icon']); ?>" class="w-4 h-4"></i></span>
      <div class="flex-1 min-w-0">
        <p class="text-[13px] font-semibold text-primary truncate"><?php echo s($m['name']); ?></p>
        <p class="text-[10.5px] text-secondary">v<?php echo s((string)($row['version'] ?? '1.0.0')); ?> · <?php echo s($slug); ?></p>
      </div>
      <?php if ($slug !== 'DASHBOARD'): ?>
      <button type="button" onclick="csModToggle('<?php echo $slug; ?>', <?php echo $active ? 0 : 1; ?>)"
              <?php echo ui_selected_attribute((bool)$active, 'pressed'); ?> class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>" title="<?php echo $active ? 'Desactivar' : 'Activar'; ?>" aria-label="<?php echo $active ? 'Desactivar ' . s($m['name']) : 'Activar ' . s($m['name']); ?>">
        <i data-lucide="power" class="w-4 h-4"></i>
      </button>
      <?php else: ?><span class="text-[10px] text-slate-400">fijo</span><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-[11.5px] text-secondary mt-3 max-w-3xl">Los módulos desactivados desaparecen de los paneles de integración (las fichas muestran un aviso elegante en su lugar) y sus vistas avisan al entrar. Ningún dato se borra al desactivar.</p>

<?php elseif ($tab === 'papelera'):
    $trash = [];
    $trashTables = [
        'cs_clients' => ['Cliente', 'users', fn($r) => cs_client_name($r)],
        'cs_polizas' => ['Póliza', 'shield', fn($r) => $r['policy_number'] . ' · ' . $r['client_name_cache']],
        'cs_cotizaciones' => ['Cotización', 'clipboard-list', fn($r) => $r['quote_number']],
        'cs_siniestros' => ['Siniestro', 'triangle-alert', fn($r) => $r['claim_number']],
        'cs_prospectos' => ['Prospecto', 'trending-up', fn($r) => $r['lead_number'] . ' · ' . trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))],
        'cs_documents' => ['Documento', 'folder-open', fn($r) => 'Documento #' . $r['id']],
        'cs_facturas' => ['Factura', 'receipt', fn($r) => $r['invoice_number']],
        'cs_companies' => ['Compañía', 'building-2', fn($r) => $r['name']],
        'cs_agents' => ['Agente', 'user-check', fn($r) => cs_agent_name($r)],
    ];
    foreach ($trashTables as $t => [$label, $icon, $nameFn]) {
        try {
            foreach ($pdo->query("SELECT * FROM {$t} WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC LIMIT 50") as $r) {
                $trash[] = ['table' => $t, 'label' => $label, 'icon' => $icon, 'id' => (int)$r['id'], 'name' => $nameFn($r), 'deleted_at' => $r['deleted_at']];
            }
        } catch (Throwable $e) {}
    }
    usort($trash, fn($a, $b) => strcmp((string)$b['deleted_at'], (string)$a['deleted_at']));
?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden max-w-4xl">
    <table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php echo cs_th_plain('Tipo') . cs_th_plain('Registro') . cs_th_plain('Eliminado') . cs_th_plain('Acciones', 'right'); ?>
      </tr></thead><tbody data-auto-animate="1">
      <?php if (!$trash) echo cs_empty(4, 'La papelera está vacía.', 'trash-2'); ?>
      <?php foreach ($trash as $t): ?>
      <tr class="border-b border-slate-100">
        <td class="px-3 py-2"><span class="inline-flex items-center gap-1.5 text-[12px] text-secondary"><i data-lucide="<?php echo s($t['icon']); ?>" class="w-3.5 h-3.5 text-slate-400"></i><?php echo s($t['label']); ?></span></td>
        <td class="px-3 py-2 font-medium"><?php echo s((string)$t['name']); ?></td>
        <td class="px-3 py-2 text-secondary text-[12px]"><?php echo cs_datetime_es($t['deleted_at']); ?></td>
        <td class="px-3 py-2"><div class="flex justify-end gap-1">
          <button type="button" onclick="csTrash('restore','<?php echo $t['table']; ?>',<?php echo $t['id']; ?>,'<?php echo s(addslashes((string)$t['name'])); ?>')"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="undo-2" class="w-3 h-3"></i>Restaurar</button>
          <button type="button" onclick="csTrash('purge','<?php echo $t['table']; ?>',<?php echo $t['id']; ?>,'<?php echo s(addslashes((string)$t['name'])); ?>')"
                  class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="x" class="w-3 h-3"></i>Definitivo</button>
        </div></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
  </div>

<?php else: // jobs
    $lastRun = cs_setting_get('jobs_last_run', '—');
    $log = json_decode((string)cs_setting_get('jobs_last_log', '{}'), true) ?: [];
    $jobNames = [
        'renovaciones' => ['RenovacionAlerts · diario 08:00', 'refresh-ccw'],
        'facturas' => ['FacturaVencida · diario 09:00', 'receipt'],
        'cumplimiento' => ['ComplianceAlerts · diario 08:30', 'scale'],
        'documentos' => ['DocumentoExpiry · diario 09:00', 'folder-open'],
        'lead_score' => ['LeadScoreUpdate · cada hora', 'trending-up'],
        'campanas' => ['CampaignSender · cada 5 min', 'megaphone'],
        'cotizaciones' => ['CotizacionExpiry · diario', 'clipboard-list'],
        'portal' => ['PortalActivationCleanup · diario', 'globe'],
        'polizas' => ['PolizaVencida · diario', 'shield'],
    ];
?>
  <div class="max-w-3xl">
    <div class="bg-surface rounded-xl border border-slate-200 p-4 mb-4 flex items-center justify-between">
      <div>
        <p class="text-[13px] font-semibold text-primary">Última ejecución del scheduler: <span class="text-indigo-600"><?php echo s((string)$lastRun); ?></span></p>
        <p class="text-[11.5px] text-secondary mt-0.5">En producción los jobs corren vía cron del core; en preview se ejecutan al primer acceso de cada día.</p>
      </div>
      <button type="button" onclick="csRunJobs()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
        <i data-lucide="play" class="w-3.5 h-3.5"></i>Ejecutar ahora</button>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 divide-y divide-slate-100">
      <?php foreach ($jobNames as $k => [$label, $icon]): ?>
      <div class="flex items-center gap-3 px-4 py-2.5">
        <i data-lucide="<?php echo $icon; ?>" class="w-4 h-4 text-indigo-500 shrink-0"></i>
        <p class="flex-1 text-[12.5px] font-medium text-primary"><?php echo s($label); ?></p>
        <span class="text-[11.5px] <?php echo str_starts_with((string)($log[$k] ?? ''), 'ERR') ? 'text-red-600' : 'text-emerald-600'; ?> font-mono"><?php echo s((string)($log[$k] ?? 'sin datos')); ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-ajustes">
(function () {
  if (window.__csAjustesInit) return;
  window.__csAjustesInit = true;
  window.csSettingsSave = function (form) {
    csPost('router.php?view=correduria_ajustes&action=settings_save', new FormData(form), function (j) {
      if (j && j.ok) setTimeout(function () { htmx.ajax('GET', 'router.php?view=correduria_ajustes&tab=sistema', { target: '#main-content', swap: 'innerHTML' }); }, 400);
    });
    return false;
  };
  window.csModToggle = function (slug, active) {
    csPost('router.php?view=correduria_ajustes&action=module_toggle', { slug: slug, is_active: active }, function (j) {
      if (j && j.ok) htmx.ajax('GET', 'router.php?view=correduria_ajustes&tab=modulos', { target: '#main-content', swap: 'innerHTML' });
    });
  };
  window.csTrash = function (op, table, id, name) {
    var msg = op === 'purge'
      ? 'Se eliminará <strong>definitivamente</strong> «' + name + '». Esta acción no se puede deshacer.'
      : 'Se restaurará «' + name + '» y volverá a aparecer en los listados.';
    csConfirm(msg, function () {
      csPost('router.php?view=correduria_ajustes&action=trash_restore', { op: op, table: table, id: id }, function (j) {
        if (j && j.ok) htmx.ajax('GET', 'router.php?view=correduria_ajustes&tab=papelera', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: op === 'purge' ? '¿Eliminar definitivamente?' : '¿Restaurar registro?', danger: op === 'purge' });
  };
  window.csRunJobs = function () {
    csPost('router.php?view=correduria_ajustes&action=settings_save', { 'settings[jobs_last_run]': '' }, function () {
      csToast('Scheduler re-armado: los jobs se ejecutarán en la próxima carga.', 'success');
      setTimeout(function () {
        window.crmOpenView('router.php?view=correduria_ajustes&tab=jobs', {
          target: '#main-content', swap: 'innerHTML'
        });
      }, 600);
    });
  };
})();
</script>
