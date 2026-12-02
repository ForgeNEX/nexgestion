<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el módulo Energía desde Módulos.</p></div>';
    return;
}
$action = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : [];
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canManage = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_comercializadoras.gestionar', $groupId);
$focusId = (int) ($_GET['focus_id'] ?? 0);
$rows = $pdo->query('SELECT * FROM mod_energia_comercializadoras ORDER BY activa DESC, nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$advancedAvailable = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'modo_retro_comision');
$notificationFlagAvailable = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'notificacion_email_activa');
$services = energia_service_keys();
$serviceLabels = energia_service_labels();
$retroModes = ['sin_periodo' => 'Sin periodo', 'dias' => 'Por días', 'fecha_vencimiento' => 'Por vencimiento'];
$documentLabels = static function (array $carrier): string {
    $docs = json_decode((string) ($carrier['docs_obligatorios'] ?? ''), true);
    return is_array($docs) ? implode(', ', array_filter(array_map('strval', $docs))) : '';
};
$carrierForm = static function (array $carrier, bool $isNew = false) use ($services, $serviceLabels, $retroModes, $advancedAvailable, $notificationFlagAvailable, $documentLabels): void {
    $id = (int) ($carrier['id'] ?? 0);
    $service = (string) ($carrier['servicio'] ?? 'electricidad');
    $tabsId = 'energia-carrier-tabs-' . ($isNew ? 'new' : $id);
    ?>
    <form hx-post="router.php?view=energia_comercializadoras&action=save_comercializadora" hx-target="#main-content" class="core-pines-modal__form" data-core-select-engine="native">
      <div class="core-pines-modal__body">
      <input type="hidden" name="id" value="<?php echo $id; ?>">
      <div class="core-pines-tabs" data-core-pines-tabs="1" data-core-pines-tabs-variant="line">
      <div class="core-pines-tabs__list overflow-x-auto" role="tablist" aria-label="Secciones de la comercializadora">
        <?php foreach (['general' => 'General', 'economia' => 'Comisiones y cuentas', 'operativa' => 'Operativa'] as $tabKey => $tabLabel): ?><button id="<?php echo $tabsId . '-tab-' . $tabKey; ?>" type="button" data-core-pines-tab-trigger="1" role="tab" aria-controls="<?php echo $tabsId . '-panel-' . $tabKey; ?>" aria-selected="<?php echo $tabKey === 'general' ? 'true' : 'false'; ?>" tabindex="<?php echo $tabKey === 'general' ? '0' : '-1'; ?>" class="core-pines-tabs__trigger shrink-0 label-mono text-[10px] <?php echo $tabKey === 'general' ? 'is-active' : ''; ?>"><?php echo $tabLabel; ?></button><?php endforeach; ?>
      </div>
      <section id="<?php echo $tabsId; ?>-panel-general" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-general" class="core-pines-tabs__panel grid grid-cols-1 md:grid-cols-2 gap-4 pt-4">
        <label><span class="label-mono text-[9px] text-secondary">Nombre comercial *</span><input name="nombre" required value="<?php echo s((string) ($carrier['nombre'] ?? '')); ?>" placeholder="Nombre de la compañía" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <label><span class="label-mono text-[9px] text-secondary">Servicio principal</span><select name="servicio" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"><?php foreach ($services as $serviceOption): ?><option value="<?php echo s($serviceOption); ?>" <?php echo $service === $serviceOption ? 'selected' : ''; ?>><?php echo s($serviceLabels[$serviceOption] ?? ucfirst($serviceOption)); ?></option><?php endforeach; ?></select></label>
        <label class="md:col-span-2"><span class="label-mono text-[9px] text-secondary">Logo (URL opcional)</span><input name="logo" value="<?php echo s((string) ($carrier['logo'] ?? '')); ?>" placeholder="https://…" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="activa" <?php echo !array_key_exists('activa', $carrier) || (int) $carrier['activa'] === 1 ? 'checked' : ''; ?>> Disponible para nuevos contratos</label>
      </section>
      <section id="<?php echo $tabsId; ?>-panel-economia" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-economia" hidden class="core-pines-tabs__panel grid grid-cols-1 md:grid-cols-2 gap-4 pt-4">
        <label><span class="label-mono text-[9px] text-secondary">Comisión base (€)</span><input name="comision_base" type="number" min="0" step="0.01" value="<?php echo s((string) ($carrier['comision_base'] ?? '0')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <?php if ($advancedAvailable): ?><label><span class="label-mono text-[9px] text-secondary">Mantenimiento (€)</span><input name="valor_mantenimiento" type="number" min="0" step="0.01" value="<?php echo s((string) ($carrier['valor_mantenimiento'] ?? '0')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label><?php endif; ?>
        <label><span class="label-mono text-[9px] text-secondary">Cuenta de ingreso</span><input name="cuenta_ingreso" value="<?php echo s((string) ($carrier['cuenta_ingreso'] ?? '')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <label><span class="label-mono text-[9px] text-secondary">Cuenta empresa</span><input name="cuenta_empresa" value="<?php echo s((string) ($carrier['cuenta_empresa'] ?? '')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <label><span class="label-mono text-[9px] text-secondary">Cuenta gerencia</span><input name="cuenta_gerencia" value="<?php echo s((string) ($carrier['cuenta_gerencia'] ?? '')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
        <label><span class="label-mono text-[9px] text-secondary">Cuenta comercial</span><input name="cuenta_comercial" value="<?php echo s((string) ($carrier['cuenta_comercial'] ?? '')); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
      </section>
      <section id="<?php echo $tabsId; ?>-panel-operativa" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-operativa" hidden class="core-pines-tabs__panel space-y-4 pt-4">
        <?php if ($advancedAvailable): ?>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4"><label><span class="label-mono text-[9px] text-secondary">Retrocomisión</span><select name="modo_retro_comision" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"><?php foreach ($retroModes as $mode => $label): ?><option value="<?php echo $mode; ?>" <?php echo (string) ($carrier['modo_retro_comision'] ?? 'sin_periodo') === $mode ? 'selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label><label><span class="label-mono text-[9px] text-secondary">Ventana (días)</span><input name="retro_comision_dias" type="number" min="0" value="<?php echo (int) ($carrier['retro_comision_dias'] ?? 0); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label><label><span class="label-mono text-[9px] text-secondary">Destino de notificación</span><input name="notificacion_email" type="email" value="<?php echo s((string) ($carrier['notificacion_email'] ?? '')); ?>" placeholder="operaciones@compañía.es" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label></div>
          <label><span class="label-mono text-[9px] text-secondary">Documentación requerida</span><input name="docs_obligatorios" value="<?php echo s($documentLabels($carrier)); ?>" placeholder="DNI, factura, autorización" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20"><span class="mt-1 block text-xs text-secondary">Separar documentos por coma.</span></label>
          <div class="flex flex-wrap gap-5"><label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="modo_proporcional" <?php echo (int) ($carrier['modo_proporcional'] ?? 0) === 1 ? 'checked' : ''; ?>> Comisión proporcional</label><label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="email_requerido_contratos" <?php echo (int) ($carrier['email_requerido_contratos'] ?? 0) === 1 ? 'checked' : ''; ?>> Exigir email en contratos</label><?php if ($notificationFlagAvailable): ?><label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="notificacion_email_activa" <?php echo (int) ($carrier['notificacion_email_activa'] ?? 0) === 1 ? 'checked' : ''; ?>> Notificación por email activa</label><?php endif; ?></div>
        <?php else: ?><div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-700">Actualiza el módulo para habilitar requisitos operativos de la comercializadora.</div><?php endif; ?>
      </section>
      </div>
      </div>
      <footer class="core-pines-modal__footer flex-wrap">
        <?php if (!$isNew): ?><button hx-post="router.php?view=energia_comercializadoras&action=delete_comercializadora" hx-vals='{"id":"<?php echo $id; ?>"}' hx-target="#main-content" hx-confirm="¿Eliminar esta comercializadora? La operación puede estar impedida si mantiene contratos o tarifas." type="button" class="mr-auto px-3 py-2 rounded-md border border-rose-500/30 text-rose-700 label-mono text-[10px]">Eliminar comercializadora</button><?php endif; ?>
        <button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</button>
        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm"><?php echo $isNew ? 'Crear comercializadora' : 'Guardar cambios'; ?></button>
      </footer>
    </form>
    <?php
};
?>
<div id="energia-comercializadoras-root" class="space-y-5">
  <?php if (!empty($action['ok'])): ?><div aria-live="polite" data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="indicator" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($action['message'] ?? 'Operación completada.')); ?></p></div><?php elseif (!empty($action['error'])): ?><div aria-live="polite" data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="indicator" class="bg-rose-500/10 border border-rose-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-rose-700"><?php echo s((string) $action['error']); ?></p></div><?php endif; ?>
  <?php ob_start(); ?><div class="flex gap-2"><?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-carrier-create-modal" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm">Nueva comercializadora</button><?php endif; ?><button hx-get="router.php?view=energia_tarifas" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Tarifas y condiciones</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Comercializadoras'; $moduleHeroDescription = 'Canales, economía y requisitos de contratación en una única ficha operativa.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
  <style>#energia-carriers-grid .h-10.w-10.overflow-hidden { position: relative; } #energia-carriers-grid .h-10.w-10.overflow-hidden img { position: relative; z-index: 1; }</style>
  <section id="energia-carriers-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($rows as $carrier): $isFocused = (int) ($carrier['id'] ?? 0) === $focusId; $initial = strtoupper(substr(trim((string) ($carrier['nombre'] ?? '?')), 0, 1)); $carrierLogo = trim((string) ($carrier['logo'] ?? '')); $hasCarrierLogo = filter_var($carrierLogo, FILTER_VALIDATE_URL) !== false; ?>
      <article class="rounded-xl border <?php echo $isFocused ? 'border-amber-500/40 bg-amber-500/5' : 'border-secondary/10 bg-surface'; ?> p-5">
        <div class="flex justify-between gap-3">
          <div class="flex min-w-0 gap-3"><div class="h-10 w-10 shrink-0 overflow-hidden rounded-lg bg-tertiary/10 text-tertiary flex items-center justify-center font-display font-bold" data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon"><?php if ($hasCarrierLogo): ?><img src="<?php echo s($carrierLogo); ?>" alt="" width="40" height="40" class="h-full w-full object-contain bg-white p-1" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()"><span class="absolute"><?php echo s($initial); ?></span><?php else: ?><?php echo s($initial); ?><?php endif; ?></div><div class="min-w-0"><h3 class="font-display font-bold text-primary truncate"><?php echo s((string) ($carrier['nombre'] ?? '')); ?></h3><p class="label-mono text-[9px] uppercase text-secondary mt-1"><?php echo s((string) ($carrier['servicio'] ?? '')); ?></p></div></div>
          <span data-ds-component="badge" data-ds-accent="<?php echo (int) ($carrier['activa'] ?? 1) ? 'success' : 'neutral'; ?>" data-ds-accent-role="badge" class="shrink-0 px-2 py-1 rounded-md label-mono text-[9px] <?php echo (int) ($carrier['activa'] ?? 1) ? 'bg-emerald-500/10 text-emerald-700' : 'bg-neutral text-secondary'; ?>"><?php echo (int) ($carrier['activa'] ?? 1) ? 'Activa' : 'Inactiva'; ?></span>
        </div>
        <?php if ($isFocused): ?><p data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator" class="mt-3 label-mono text-[9px] text-amber-700">Enfocada desde integridad de liquidación.</p><?php endif; ?>
        <dl class="mt-5 grid grid-cols-2 gap-3"><div><dt class="label-mono text-[9px] text-secondary">Comisión base</dt><dd class="mt-1 font-semibold text-primary"><?php echo number_format((float) ($carrier['comision_base'] ?? 0), 2); ?> €</dd></div><div><dt class="label-mono text-[9px] text-secondary">Retrocomisión</dt><dd class="mt-1 text-sm text-primary"><?php echo s($retroModes[(string) ($carrier['modo_retro_comision'] ?? 'sin_periodo')] ?? 'Sin periodo'); ?><?php if ((int) ($carrier['retro_comision_dias'] ?? 0) > 0): ?> · <?php echo (int) $carrier['retro_comision_dias']; ?>d<?php endif; ?></dd></div><div class="col-span-2"><dt class="label-mono text-[9px] text-secondary">Documentación</dt><dd class="mt-1 text-xs text-secondary"><?php echo s($documentLabels($carrier) ?: 'Sin requisitos declarados'); ?></dd></div></dl>
        <div class="mt-5 flex gap-2"><?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-carrier-modal-<?php echo (int) $carrier['id']; ?>" class="flex-1 px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Configurar</button><?php endif; ?><button hx-get="router.php?view=energia_tarifas&carrier_id=<?php echo (int) $carrier['id']; ?>" hx-target="#main-content" class="<?php echo $canManage ? '' : 'flex-1 '; ?>px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Tarifas</button></div>
        <?php if ($canManage): ?>
          <div id="energia-carrier-modal-<?php echo (int) $carrier['id']; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-carrier-modal-title-<?php echo (int) $carrier['id']; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
              <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Ficha de comercializadora</p><h3 id="energia-carrier-modal-title-<?php echo (int) $carrier['id']; ?>" class="text-xl font-display font-bold text-primary"><?php echo s((string) $carrier['nombre']); ?></h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
              <?php $carrierForm($carrier); ?>
            </section></div>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="md:col-span-2 xl:col-span-3 rounded-xl border border-dashed border-secondary/20 p-10 text-center"><p class="font-display font-bold text-primary">Aún no hay comercializadoras.</p><p class="mt-1 text-sm text-secondary">Crea la primera para empezar a definir sus tarifas y contratos.</p></div><?php endif; ?>
  </section>
  <?php if ($canManage): ?>
    <div id="energia-carrier-create-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
      <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
      <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-carrier-create-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Nueva ficha</p><h3 id="energia-carrier-create-title" class="text-xl font-display font-bold text-primary">Crear comercializadora</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
        <?php $carrierForm([], true); ?>
      </section></div>
    </div>
  <?php endif; ?>
  <script data-fragment-script="energia-comercializadoras-modal-init">
  (() => {
    const root = document.getElementById('energia-comercializadoras-root');
    if (!root || root.dataset.modalBound === '1') return;
    root.dataset.modalBound = '1';
    root.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-energia-modal-open]');
      if (!trigger || !root.contains(trigger)) return;
      const modal = document.getElementById(trigger.dataset.energiaModalOpen || '');
      if (!modal || !window.CorePines) return;
      if (window.CoreSelect) window.CoreSelect.mount(modal);
      window.CorePines.mountTabs(modal);
      window.CorePines.openModal(modal, { initialFocus: '[name="nombre"]' });
    });
  })();
  </script>
</div>
