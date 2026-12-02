<?php
require_once __DIR__ . '/../actions/_common.php';

$userId = voip_resolve_user_id();
$account = [
    'sip_username' => '',
    'sip_domain' => '',
    'ws_url' => '',
    'display_name' => '',
    'outbound_prefix' => '',
    'enabled' => 0,
];
$events = [];

if ($userId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_voip_user_accounts WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($row) {
            $account = array_merge($account, $row);
        }
    } catch (Throwable $e) {
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_voip_call_events WHERE user_id = :user_id ORDER BY id DESC LIMIT 20');
        $stmt->execute([':user_id' => $userId]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $events = [];
    }
}

$actionResult = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'VoIP';
    $moduleHeroDescription = 'Gestión operativa de VoIP.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
  <?php if ($actionResult): ?>
    <div class="<?php echo !empty($actionResult['ok']) ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700' : 'bg-red-500/10 border-red-500/30 text-red-700'; ?> border rounded-md px-4 py-3">
      <p class="label-mono text-[10px]"><?php echo s((string) ($actionResult['message'] ?? $actionResult['error'] ?? 'Accion procesada.')); ?></p>
    </div>
  <?php endif; ?>

  <div class="flex items-end justify-between gap-4">
    <div id="voip-runtime-status" class="px-3 py-2 rounded-md border border-secondary/20 bg-neutral text-secondary label-mono text-[10px] uppercase">
      Estado: Desconocido
    </div>
  </div>

  <form hx-post="router.php?view=voip_panel&action=save_account" hx-target="#main-content" hx-swap="innerHTML" class="bg-surface border border-secondary/10 rounded-lg p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">Usuario SIP</label>
      <input type="text" name="sip_username" required value="<?php echo s((string) $account['sip_username']); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">Nombre visible</label>
      <input type="text" name="display_name" value="<?php echo s((string) $account['display_name']); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">Dominio SIP</label>
      <input type="text" name="sip_domain" required placeholder="pbx.midominio.com" value="<?php echo s((string) $account['sip_domain']); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">URL WSS</label>
      <input type="text" name="ws_url" required placeholder="wss://pbx.midominio.com:8089/ws" value="<?php echo s((string) $account['ws_url']); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">Clave SIP</label>
      <input type="password" name="sip_password" placeholder="Dejar en blanco para conservar" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div>
      <label class="label-mono text-[10px] text-secondary block mb-2">Prefijo saliente (opcional)</label>
      <input type="text" name="outbound_prefix" value="<?php echo s((string) $account['outbound_prefix']); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
    </div>
    <div class="md:col-span-2 flex items-center justify-between">
      <label class="inline-flex items-center gap-2 text-sm text-primary">
        <input type="checkbox" name="enabled" value="1" <?php echo !empty($account['enabled']) ? 'checked' : ''; ?> class="rounded border-secondary/30 text-tertiary">
        Habilitar cuenta VoIP
      </label>
      <div class="flex gap-2">
        <button type="button" id="voip-test-btn" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary text-xs">Validar formato</button>
        <button type="submit" class="px-5 py-2.5 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar</button>
      </div>
    </div>
  </form>

  <div class="bg-surface border border-secondary/10 rounded-lg p-6">
    <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-4">Ultimos eventos de llamada</h3>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[820px] text-sm">
        <thead>
          <tr class="border-b border-secondary/10 text-secondary label-mono text-[10px] uppercase">
            <th class="text-left py-2">Fecha</th><th class="text-left py-2">Direccion</th><th class="text-left py-2">Desde</th><th class="text-left py-2">Hasta</th><th class="text-left py-2">Estado</th><th class="text-left py-2">Duracion</th><th class="text-left py-2">Vinculo</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($events)): ?>
            <tr><td colspan="7" class="py-6 text-secondary">Sin eventos todavia.</td></tr>
          <?php else: foreach ($events as $evt): ?>
            <tr class="border-b border-secondary/5">
              <td class="py-2"><?php echo s((string) ($evt['created_at'] ?? '')); ?></td>
              <td class="py-2"><?php echo s(strtoupper((string) ($evt['direction'] ?? ''))); ?></td>
              <td class="py-2"><?php echo s((string) ($evt['from_number'] ?? '')); ?></td>
              <td class="py-2"><?php echo s((string) ($evt['to_number'] ?? '')); ?></td>
              <td class="py-2"><?php echo s((string) ($evt['status'] ?? '')); ?></td>
              <td class="py-2"><?php echo (int) ($evt['duration_sec'] ?? 0); ?>s</td>
              <td class="py-2"><?php echo s((string) (($evt['linked_entity_type'] ?? '') . '#' . ($evt['linked_entity_id'] ?? ''))); ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script data-fragment-script="voip-panel">
(() => {
  const btn = document.getElementById('voip-test-btn');
  const runtimeStatus = document.getElementById('voip-runtime-status');
  const paintStatus = (text, variant) => {
    if (!runtimeStatus) return;
    runtimeStatus.textContent = 'Estado: ' + String(text || 'Desconocido');
    runtimeStatus.classList.remove('text-secondary', 'text-emerald-700', 'text-amber-700', 'text-red-700', 'border-secondary/20', 'border-emerald-500/30', 'border-amber-500/30', 'border-red-500/30');
    if (variant === 'connected') runtimeStatus.classList.add('text-emerald-700', 'border-emerald-500/30');
    else if (variant === 'busy') runtimeStatus.classList.add('text-amber-700', 'border-amber-500/30');
    else if (variant === 'error') runtimeStatus.classList.add('text-red-700', 'border-red-500/30');
    else runtimeStatus.classList.add('text-secondary', 'border-secondary/20');
  };
  const handler = (ev) => {
    const d = ev?.detail || {};
    paintStatus(d.text || 'Desconocido', d.variant || '');
  };
  window.addEventListener('voip:status', handler);
  paintStatus('Desconectado', 'idle');
  if (!btn) return;
  btn.addEventListener('click', async () => {
    const form = btn.closest('form');
    if (!form) return;
    const fd = new FormData(form);
    const res = await fetch('router.php?view=voip_panel&action=test_account&ajax=1', { method: 'POST', body: fd });
    const data = await res.json();
    alert(data?.ok ? 'Configuracion valida para browser.' : (data?.error || 'Error de validacion'));
  });
})();
</script>
