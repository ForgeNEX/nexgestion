<?php
/** @var PDO $pdo */

$actionResult = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-secondary mb-1">WordPress Connector</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Admin</h2>
        </div>
        <button hx-get="router.php?view=wp_connector_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Volver al panel</button>
    </div>

    <?php if ($actionResult && ($actionResult['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionResult['message'] ?? 'Operación completada.')); ?></div>
    <?php elseif ($actionResult && ($actionResult['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string) ($actionResult['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase">Registrar/actualizar sitio</h3>
        <form hx-post="router.php?view=wp_connector_panel&action=save_site" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input type="text" name="site_key" required placeholder="site_key (ej: tienda_principal)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <input type="text" name="site_name" required placeholder="Nombre del sitio" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <input type="url" name="base_url" required placeholder="https://midominio.com" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <select name="mode" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="pull">pull (CRM consulta WP)</option>
                <option value="push">push (WP envía webhook)</option>
                <option value="hybrid">hybrid (push + pull)</option>
            </select>
            <input type="text" name="auth_user" placeholder="Usuario API WP" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <input type="text" name="auth_secret" placeholder="Secret/API key/application password" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <input type="text" name="webhook_secret" placeholder="Webhook secret (HMAC)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <select name="is_active" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="1">Activo</option>
                <option value="0">Inactivo</option>
            </select>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar sitio</button>
            </div>
        </form>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Herramientas rápidas</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
            <form hx-post="router.php?view=wp_connector_panel&action=test_connection" hx-target="#main-content" class="space-y-2">
                <input type="text" name="site_key" placeholder="site_key" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <button type="submit" class="w-full px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Test conexión</button>
            </form>
            <form hx-post="router.php?view=wp_connector_panel&action=pull_now" hx-target="#main-content" class="space-y-2">
                <input type="text" name="site_key" placeholder="site_key" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <button type="submit" class="w-full px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Pull ahora</button>
            </form>
            <form hx-post="router.php?view=wp_connector_panel&action=receive_webhook" hx-target="#main-content" class="space-y-2">
                <input type="text" name="site_key" placeholder="site_key" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <button type="submit" class="w-full px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Procesar webhooks pendientes</button>
            </form>
        </div>
    </section>
</div>

