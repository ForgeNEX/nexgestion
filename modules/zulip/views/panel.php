<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../lib.php';

$renderCoreAction = static function (array $definition): string {
    $coreAction = $definition;
    ob_start();
    include __DIR__ . '/../../../views/partials/core_action.php';
    return (string) ob_get_clean();
};
$renderCoreChoice = static function (array $definition): string {
    $coreFormChoice = $definition;
    ob_start();
    include __DIR__ . '/../../../views/partials/core_form_choice.php';
    return (string) ob_get_clean();
};

$module_action_result = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$settings = zulip_get_settings($pdo);
$authorizationConfigured = zulip_get_authorization($pdo) !== null;
$bridgeStatus = zulip_core_bridge_status($pdo);
$baseRoute = 'router.php?view=zulip_panel';
$groupId = (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0);
$canManage = isset($gestor_modulos) && $gestor_modulos->tienePermiso('zulip', 'zulip_panel.gestionar', $groupId);
$actionSucceeded = ($module_action_result['ok'] ?? false) === true;
$actionMessage = $actionSucceeded
    ? (string) ($module_action_result['message'] ?? 'Operación completada.')
    : (string) ($module_action_result['error'] ?? 'No se pudo completar la operación.');
?>
<?php
$moduleHeroKey = 'tickets';
$moduleHeroTitle = 'Zulip';
$moduleHeroDescription = 'Notificaciones asíncronas de tickets nuevos en un canal de Zulip.';
$moduleHeroActionsHtml = '';
include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<section data-module-root="zulip" class="space-y-4">
    <?php if ($module_action_result): ?>
        <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3" role="<?php echo $actionSucceeded ? 'status' : 'alert'; ?>">
            <?php echo ui_render_badge($actionSucceeded ? 'Correcto' : 'Error', $actionSucceeded ? 'success' : 'danger'); ?>
            <span class="ml-2 text-sm text-primary"><?php echo s($actionMessage); ?></span>
        </div>
    <?php endif; ?>

    <div class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
        <div>
            <h3 class="text-lg font-display font-bold text-primary uppercase">Configuración de Zulip</h3>
            <p class="text-sm text-secondary mt-1">La API key se cifra en el vault del CRM y nunca se vuelve a mostrar.</p>
        </div>

        <?php if ($canManage): ?>
        <form hx-post="<?php echo s($baseRoute . '&action=save_settings'); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="zulip-base-url" class="<?php echo s(ui_field_label_classes()); ?>">URL de Zulip</label>
                    <input id="zulip-base-url" type="url" name="zulip_base_url" required maxlength="255" value="<?php echo s((string) ($settings['base_url'] ?? '')); ?>" placeholder="https://zulip.ejemplo.com" class="mt-1 <?php echo s(ui_field_classes('text')); ?>">
                    <span class="text-xs text-secondary">Solo la URL de la instalación, sin <code>/api/v1</code>.</span>
                </div>
                <div>
                    <label for="zulip-bot-email" class="<?php echo s(ui_field_label_classes()); ?>">Email del bot</label>
                    <input id="zulip-bot-email" type="email" name="zulip_bot_email" required maxlength="190" value="<?php echo s((string) ($settings['bot_email'] ?? '')); ?>" placeholder="bot@zulip.ejemplo.com" class="mt-1 <?php echo s(ui_field_classes('text')); ?>">
                </div>
                <div>
                    <label for="zulip-api-key" class="<?php echo s(ui_field_label_classes()); ?>">API key del bot</label>
                    <input id="zulip-api-key" type="password" name="zulip_api_key" maxlength="255" autocomplete="new-password" placeholder="<?php echo $authorizationConfigured ? 'Dejar en blanco para conservarla' : 'API key'; ?>" class="mt-1 <?php echo s(ui_field_classes('text')); ?>">
                </div>
                <div>
                    <label for="zulip-channel" class="<?php echo s(ui_field_label_classes()); ?>">Canal de stream</label>
                    <input id="zulip-channel" type="text" name="zulip_channel" required maxlength="120" value="<?php echo s((string) ($settings['channel'] ?? '')); ?>" placeholder="soporte" class="mt-1 <?php echo s(ui_field_classes('text')); ?>">
                </div>
            </div>

            <?php echo $renderCoreChoice(['name' => 'zulip_enabled', 'value' => '1', 'label' => 'Activar notificaciones de tickets nuevos', 'checked' => (int) ($settings['enabled'] ?? 0) === 1]); ?>

            <div class="flex flex-wrap gap-2">
                <?php echo $renderCoreAction(['label' => 'Guardar configuración', 'icon' => 'save', 'variant' => 'primary', 'type' => 'submit']); ?>
            </div>
        </form>
        <form hx-post="<?php echo s($baseRoute . '&action=test_connection'); ?>" hx-target="#main-content" hx-swap="innerHTML">
            <?php echo $renderCoreAction(['label' => 'Probar conexión guardada', 'icon' => 'plug-zap', 'variant' => 'secondary', 'type' => 'submit']); ?>
        </form>
        <?php endif; ?>
    </div>

    <div class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-lg font-display font-bold text-primary uppercase">Estado del puente</h3>
            <?php echo ui_render_badge((int) ($settings['enabled'] ?? 0) === 1 ? 'Activo' : 'Inactivo', (int) ($settings['enabled'] ?? 0) === 1 ? 'success' : 'slate', 'soft', 'sm', true); ?>
        </div>
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
            <div><dt class="text-secondary">API key</dt><dd class="font-semibold text-primary"><?php echo $authorizationConfigured ? 'Configurada' : 'Pendiente'; ?></dd></div>
            <div><dt class="text-secondary">Contrato core</dt><dd class="font-semibold text-primary"><?php echo $bridgeStatus['ok'] ? 'Disponible' : 'Incompleto'; ?></dd></div>
            <div><dt class="text-secondary">Última puesta en cola</dt><dd class="font-semibold text-primary"><?php echo s((string) ($settings['last_queued_at'] ?? '—')); ?></dd></div>
        </dl>
        <?php if (!$bridgeStatus['ok']): ?>
            <p class="text-xs text-secondary"><?php echo ui_render_badge('Atención', 'warning'); ?> <?php echo s((string) $bridgeStatus['error']); ?></p>
        <?php endif; ?>
        <?php if (trim((string) ($settings['last_error'] ?? '')) !== ''): ?>
            <p class="text-xs text-secondary"><?php echo ui_render_badge('Error reciente', 'danger'); ?> <?php echo s((string) $settings['last_error']); ?></p>
        <?php endif; ?>
        <p class="text-xs text-secondary">El mensaje incluye número, asunto, cliente, prioridad, estado y enlace al ticket. No incluye email, teléfono ni el contenido del mensaje.</p>
    </div>
</section>
