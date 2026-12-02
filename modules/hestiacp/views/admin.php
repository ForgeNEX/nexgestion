<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/views/admin.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/HestiaAPI.php';

$actionOk = null;
$actionError = null;
$testSuccess = null;
$testMsg = null;

if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $testSuccess = $module_action_result['test_success'] ?? null;
    $testMsg = $module_action_result['test_msg'] ?? null;
}

$settings = [
    'host' => '',
    'port' => 8083,
    'api_user' => '',
    'api_password' => '',
    'auth_mode' => 'legacy',
    'ssl_verify' => 0,
    'cache_ttl_minutes' => 30,
    'is_enabled' => 0
];

try {
    $stmt = $pdo->query('SELECT * FROM hestia_settings ORDER BY id ASC LIMIT 1');
    $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    if ($row) {
        $settings = $row;
    }
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar la configuración de HestiaCP.';
}

$api = new HestiaAPI($pdo);
$isConfigured = $api->isConfigured();
$isReachable = $isConfigured ? $api->isReachable() : false;
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true && !$testMsg): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Configuración guardada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($testMsg): ?>
        <div class="<?php echo $testSuccess ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700' : 'bg-red-500/10 border-red-500/30 text-red-700'; ?> border rounded-md px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s($testMsg); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <p class="label-mono text-secondary mb-1">Configuración del módulo</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">HestiaCP · Ajustes</h2>
        </div>
        <button
            hx-get="router.php?view=hestiacp_panel"
            hx-target="#main-content"
            class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
        >Volver al panel</button>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-4">
            <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-4">Credenciales de API</h3>
                
                <form hx-post="router.php?view=hestiacp_admin&action=save_settings" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Host o IP</label>
                            <input type="text" name="host" required placeholder="ej: server.dominio.com" value="<?php echo s((string) $settings['host']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Puerto</label>
                            <input type="number" name="port" required value="<?php echo (int) $settings['port']; ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">ID API / Usuario</label>
                            <input type="text" name="api_user" required value="<?php echo s((string) $settings['api_user']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Secret API / Contraseña</label>
                            <input type="password" name="api_password" value="" placeholder="<?php echo $settings['api_password'] ? '•••••••• (vacío para mantener)' : ''; ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Modo autenticación</label>
                            <select name="auth_mode" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                                <option value="legacy" <?php echo ((string) ($settings['auth_mode'] ?? 'legacy')) === 'legacy' ? 'selected' : ''; ?>>Legacy (user/password)</option>
                                <option value="hash" <?php echo ((string) ($settings['auth_mode'] ?? 'legacy')) === 'hash' ? 'selected' : ''; ?>>Hash (access_key_id:secret)</option>
                            </select>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Cache panel cliente (min)</label>
                            <input type="number" min="5" max="240" name="cache_ttl_minutes" value="<?php echo (int) ($settings['cache_ttl_minutes'] ?? 30); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                    </div>
                    
                    <div class="pt-2 flex items-center justify-between border-t border-secondary/10">
                        <div class="flex items-center gap-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_enabled" value="1" <?php echo $settings['is_enabled'] ? 'checked' : ''; ?> class="rounded border-secondary/30">
                                <span class="label-mono text-[10px] text-primary">Módulo Habilitado</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="ssl_verify" value="1" <?php echo ((int) ($settings['ssl_verify'] ?? 0) === 1) ? 'checked' : ''; ?> class="rounded border-secondary/30">
                                <span class="label-mono text-[10px] text-primary">Verificar TLS SSL</span>
                            </label>
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar Configuración</button>
                    </div>
                </form>
            </section>

            <?php if ($settings['host'] !== ''): ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 flex items-center justify-between">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-1">Prueba de Conexión</h3>
                    <p class="text-xs text-secondary">Verifica que las credenciales funcionen y el servidor responda.</p>
                </div>
                <form hx-post="router.php?view=hestiacp_admin&action=test_connection" hx-target="#main-content" hx-swap="innerHTML">
                    <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 text-primary font-display font-bold text-sm uppercase tracking-tight hover:bg-neutral/50">Probar Ahora</button>
                </form>
            </section>
            <?php endif; ?>
        </div>

        <div class="lg:col-span-1 space-y-4">
            <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-4">Estado del Sistema</h3>
                
                <ul class="space-y-3">
                    <li class="flex items-center justify-between">
                        <span class="label-mono text-[10px] text-secondary">Módulo</span>
                        <?php if ($settings['is_enabled']): ?>
                            <span class="px-2 py-0.5 rounded-xs bg-emerald-500/10 text-emerald-700 border border-emerald-500/30 label-mono text-[9px]">Activo</span>
                        <?php else: ?>
                            <span class="px-2 py-0.5 rounded-xs bg-slate-500/10 text-slate-400 border border-slate-500/30 label-mono text-[9px]">Inactivo</span>
                        <?php endif; ?>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="label-mono text-[10px] text-secondary">Configuración</span>
                        <?php if ($isConfigured): ?>
                            <span class="text-emerald-500"><i data-core-icon="check" class="w-4 h-4"></i></span>
                        <?php else: ?>
                            <span class="text-amber-500"><i data-core-icon="triangle-alert" class="w-4 h-4"></i></span>
                        <?php endif; ?>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="label-mono text-[10px] text-secondary">Conectividad (Ping)</span>
                        <?php if ($isReachable): ?>
                            <span class="px-2 py-0.5 rounded-xs bg-emerald-500/10 text-emerald-700 border border-emerald-500/30 label-mono text-[9px]">Online</span>
                        <?php else: ?>
                            <span class="px-2 py-0.5 rounded-xs bg-red-500/10 text-red-700 border border-red-500/30 label-mono text-[9px]">Offline / Timeout</span>
                        <?php endif; ?>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</div>
