<?php
/** @var PDO $pdo */
$module_action_result = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$settings = [
    'whatsapp_enabled' => '0',
];
try {
    $stmt = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ('whatsapp_enabled')");
    if ($stmt) {
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $k = (string) ($row['key'] ?? '');
            if (array_key_exists($k, $settings)) {
                $settings[$k] = (string) ($row['value'] ?? '0');
            }
        }
    }
} catch (Throwable $e) {
}

?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'WhatsApp';
    $moduleHeroDescription = 'Gestión operativa de WhatsApp.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="bg-surface border border-secondary/10 rounded-lg p-6 space-y-4">
    <h3 class="text-xl font-display font-bold text-primary uppercase">WhatsApp Bridge</h3>

    <?php if ($module_action_result): ?>
        <?php if (($module_action_result['ok'] ?? false) === true): ?>
            <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
                <p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($module_action_result['message'] ?? 'Operación completada.')); ?></p>
            </div>
        <?php else: ?>
            <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
                <p class="label-mono text-[10px] text-red-700"><?php echo s((string) ($module_action_result['error'] ?? 'No se pudo completar la operación.')); ?></p>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <form
        hx-post="router.php?view=whatsapp_bridge&action=save_settings"
        hx-target="#main-content"
        hx-swap="innerHTML"
        class="space-y-3"
    >
        <label class="inline-flex items-center gap-2 label-mono text-[10px] text-secondary">
            <input type="checkbox" name="whatsapp_enabled" value="1" <?php echo ((string) ($settings['whatsapp_enabled'] ?? '0')) === '1' ? 'checked' : ''; ?>>
            Activar WhatsApp en CRM
        </label>
        <div>
            <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar</button>
        </div>
    </form>

    <div
        id="wa-bridge-status"
        hx-get="router.php?view=whatsapp_bridge&action=status_partial"
        hx-trigger="load"
        hx-target="#wa-bridge-status"
        hx-swap="innerHTML"
    >
        <p class="label-mono text-[10px] text-secondary">Cargando estado...</p>
    </div>
</div>
