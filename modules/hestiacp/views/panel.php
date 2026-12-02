<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/views/panel.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/HestiaAPI.php';

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}

$api = new HestiaAPI($pdo);
$isConfigured = $api->isConfigured();
$isReachable = $isConfigured ? $api->isReachable() : false;

$clients = [];
$hestiaUsers = [];
$linkedAccounts = [];

try {
    // Obtener todos los clientes del CRM
    $clientStmt = $pdo->query('SELECT id, name, email FROM clients ORDER BY name ASC LIMIT 500');
    $clients = $clientStmt ? $clientStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    // Obtener vinculaciones existentes
    $linksStmt = $pdo->query('SELECT client_id, hestia_username FROM hestia_accounts');
    $links = $linksStmt ? $linksStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($links as $link) {
        $linkedAccounts[$link['client_id']][] = $link['hestia_username'];
    }

    if ($isReachable) {
        $res = $api->listUsers();
        if ($res['success']) {
            $hestiaUsers = $res['users'];
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar los datos del panel.';
}

$kpiClients = count($clients);
$kpiLinked = count($links ?? []);
$kpiHestiaTotal = count($hestiaUsers);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'HestiaCP';
    $moduleHeroDescription = 'Gestión operativa de HestiaCP.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operación ejecutada correctamente.'); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <button
            hx-get="router.php?view=hestiacp_admin"
            hx-target="#main-content"
            class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
        >Ajustes módulo</button>
    </div>

    <?php if (!$isConfigured || !$isReachable): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-lg p-6 text-center">
            <p class="text-amber-500 mb-2"><i data-core-icon="triangle-alert" class="w-6 h-6"></i></p>
            <h3 class="font-display font-bold text-amber-700 uppercase tracking-tight mb-2">Conexión no disponible</h3>
            <p class="label-mono text-[10px] text-amber-600/80 mb-4">El servidor HestiaCP no está configurado o no es accesible.</p>
            <button hx-get="router.php?view=hestiacp_admin" hx-target="#main-content" class="px-4 py-2 rounded-md bg-amber-500/20 text-amber-700 font-display font-bold text-sm uppercase tracking-tight">Revisar configuración</button>
        </div>
    <?php else: ?>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Clientes CRM</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpiClients; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Vinculaciones Activas</p>
            <p class="text-3xl font-display font-bold text-emerald-600"><?php echo (int) $kpiLinked; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Usuarios en HestiaCP</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpiHestiaTotal; ?></p>
        </article>
    </div>

    <div x-data="{ tab: 'crm' }" class="space-y-4">
        <div class="flex border-b border-secondary/10 gap-6">
            <button @click="tab = 'crm'" :class="tab === 'crm' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 label-mono text-[10px] uppercase transition-all">Clientes CRM</button>
            <button @click="tab = 'hestia'" :class="tab === 'hestia' ? 'border-primary text-primary' : 'border-transparent text-secondary hover:text-primary'" class="pb-2 border-b-2 label-mono text-[10px] uppercase transition-all">Usuarios HestiaCP</button>
        </div>

        <section x-show="tab === 'crm'" class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[720px]">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th class="px-6 py-4 label-mono text-secondary">Cliente</th>
                            <th class="px-6 py-4 label-mono text-secondary">Cuentas vinculadas</th>
                            <th class="px-6 py-4 label-mono text-secondary text-right">Vincular Nueva</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($clients)): ?>
                            <tr><td colspan="3" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay clientes registrados en el CRM.</td></tr>
                        <?php else: ?>
                            <?php foreach ($clients as $client): ?>
                                <tr>
                                    <td class="px-6 py-4">
                                        <p class="text-sm font-semibold text-primary"><?php echo s((string) $client['name']); ?></p>
                                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string) $client['email']); ?></p>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php if (!empty($linkedAccounts[$client['id']])): ?>
                                            <div class="flex flex-wrap gap-2">
                                                <?php foreach ($linkedAccounts[$client['id']] as $hUsername): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-xs border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 label-mono text-[9px]">
                                                        <i data-core-icon="server" class="w-4 h-4"></i> <?php echo s($hUsername); ?>
                                                        <form hx-post="router.php?view=hestiacp_panel&action=unlink_account" hx-target="#main-content" hx-swap="innerHTML" class="inline ml-1" hx-confirm="¿Desvincular cuenta?">
                                                            <input type="hidden" name="client_id" value="<?php echo (int) $client['id']; ?>">
                                                            <input type="hidden" name="hestia_username" value="<?php echo s($hUsername); ?>">
                                                            <button type="submit" class="hover:text-red-500"><i data-core-icon="x" class="w-4 h-4"></i></button>
                                                        </form>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                            <form hx-post="router.php?view=hestiacp_panel&action=retry_password_sync" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 flex items-center gap-2 justify-end">
                                                <input type="hidden" name="client_id" value="<?php echo (int) $client['id']; ?>">
                                                <input type="password" name="new_password" minlength="8" required placeholder="Nueva clave portal" class="bg-neutral px-2 py-1 rounded-xs text-[10px] border border-secondary/20 focus:border-tertiary outline-hidden label-mono max-w-[180px]">
                                                <button type="submit" class="px-3 py-1 rounded-xs border border-secondary/20 bg-neutral/40 text-primary label-mono text-[9px] hover:bg-neutral/70 transition-all">Reintentar sync clave</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="label-mono text-[9px] text-secondary italic">Sin cuentas</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <form hx-post="router.php?view=hestiacp_panel&action=link_account" hx-target="#main-content" hx-swap="innerHTML" class="flex justify-end gap-2">
                                            <input type="hidden" name="client_id" value="<?php echo (int) $client['id']; ?>">
                                            <select name="hestia_username" required class="bg-neutral px-2 py-1 rounded-xs text-[10px] border border-secondary/20 focus:border-tertiary outline-hidden label-mono max-w-[150px]">
                                                <option value="">-- Seleccionar --</option>
                                                <?php foreach ($hestiaUsers as $username => $data): ?>
                                                    <option value="<?php echo s($username); ?>"><?php echo s($username); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="px-3 py-1 rounded-xs border border-tertiary/30 bg-tertiary/10 text-tertiary label-mono text-[9px] hover:bg-tertiary hover:text-white transition-all">Vincular</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section x-show="tab === 'hestia'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php if (empty($hestiaUsers)): ?>
                <div class="col-span-full py-10 text-center label-mono text-[10px] text-secondary border border-dashed border-secondary/20 rounded-lg">No se obtuvieron usuarios desde HestiaCP.</div>
            <?php else: ?>
                <?php foreach ($hestiaUsers as $username => $data): ?>
                    <article class="bg-surface rounded-lg border border-secondary/10 p-5 hover:border-tertiary/30 transition-all">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <h3 class="font-display font-bold text-primary"><?php echo s($username); ?></h3>
                                <p class="label-mono text-[9px] text-secondary">Paquete: <?php echo s($data['PACKAGE'] ?? 'default'); ?></p>
                            </div>
                            <?php if (($data['SUSPENDED'] ?? 'no') === 'yes'): ?>
                                <span class="px-2 py-0.5 rounded-xs border border-red-500/30 bg-red-500/10 text-red-700 label-mono text-[9px]">SUSPENDIDO</span>
                            <?php else: ?>
                                <span class="px-2 py-0.5 rounded-xs border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 label-mono text-[9px]">ACTIVO</span>
                            <?php endif; ?>
                        </div>
                        <div class="grid grid-cols-3 gap-2 mb-4">
                            <div class="bg-neutral px-2 py-2 rounded-md text-center">
                                <p class="text-lg font-bold text-primary"><?php echo (int) ($data['U_WEB_DOMAINS'] ?? 0); ?></p>
                                <p class="label-mono text-[8px] text-secondary">WEBS</p>
                            </div>
                            <div class="bg-neutral px-2 py-2 rounded-md text-center">
                                <p class="text-lg font-bold text-primary"><?php echo (int) ($data['U_DATABASES'] ?? 0); ?></p>
                                <p class="label-mono text-[8px] text-secondary">DBS</p>
                            </div>
                            <div class="bg-neutral px-2 py-2 rounded-md text-center">
                                <p class="text-lg font-bold text-primary"><?php echo (int) ($data['U_MAIL_ACCOUNTS'] ?? 0); ?></p>
                                <p class="label-mono text-[8px] text-secondary">EMAILS</p>
                            </div>
                        </div>
                        <p class="label-mono text-[9px] text-secondary text-right">Espacio usado: <?php echo round(((int)($data['U_DISK'] ?? 0)) / 1024, 2); ?> GB</p>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <?php endif; ?>
</div>
