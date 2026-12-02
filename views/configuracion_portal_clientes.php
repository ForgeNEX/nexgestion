<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_portal_clientes.php - Configuración global del portal de clientes
require_once __DIR__ . '/partials/config_ui.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    require_once __DIR__ . '/../db.php';
}
if (!isset($gestor_modulos)) {
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
}

$action_ok = null;
$action_error = '';
$action_message = '';
if (isset($portal_action_result) && is_array($portal_action_result)) {
    $action_ok = (bool) ($portal_action_result['ok'] ?? false);
    $action_error = (string) ($portal_action_result['error'] ?? '');
    $action_message = (string) ($portal_action_result['message'] ?? '');
}

$mountOptions = [];
$mountVisibilityMap = [];

try {
    $mounts = $gestor_modulos->obtenerMontajes('client.profile.panels', null);
    foreach ($mounts as $mount) {
        if (!is_array($mount)) {
            continue;
        }
        $moduleSlug = strtolower(trim((string) ($mount['slug'] ?? '')));
        $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
        if ($moduleSlug === '' || $mountId === '') {
            continue;
        }
        $key = $moduleSlug . '::' . $mountId;
        $mountOptions[$key] = [
            'key' => $key,
            'module_slug' => $moduleSlug,
            'mount_id' => $mountId,
            'title' => (string) ($mount['title'] ?? $mountId),
            'tab_id' => (string) ($mount['tab_id'] ?? ''),
            'order' => (int) ($mount['order'] ?? 999),
        ];
    }

    $mountVisStmt = $pdo->query('SELECT module_slug, mount_id, is_enabled, sort_order FROM client_portal_mount_visibility ORDER BY sort_order ASC');
    $mountVisRows = $mountVisStmt ? $mountVisStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($mountVisRows as $row) {
        $moduleSlug = strtolower(trim((string) ($row['module_slug'] ?? '')));
        $mountId = strtolower(trim((string) ($row['mount_id'] ?? '')));
        if ($moduleSlug === '' || $mountId === '') {
            continue;
        }
        $mountVisibilityMap[$moduleSlug . '::' . $mountId] = [
            'enabled' => (int) ($row['is_enabled'] ?? 0) === 1,
            'order' => (int) ($row['sort_order'] ?? 999),
        ];
    }
} catch (Throwable $e) {
    $mountOptions = [];
}
$portalVisibleCount = 0;
$portalHiddenCount = 0;
foreach ($mountOptions as $key => $mount) {
    $visibility = $mountVisibilityMap[$key] ?? null;
    $visible = $visibility === null ? true : (bool) ($visibility['enabled'] ?? false);
    if ($visible) {
        $portalVisibleCount++;
    } else {
        $portalHiddenCount++;
    }
}
$moduleHeroTitle = 'PORTAL CLIENTES';
$moduleHeroDescription = 'Gobierna qué paneles del portal quedan expuestos al cliente final y en qué orden operativo.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <?php echo crm_config_ui_stat_card('Montajes', (string) count($mountOptions), 'Puntos de extensión detectados en portal cliente.'); ?>
        <?php echo crm_config_ui_stat_card('Visibles', (string) $portalVisibleCount, 'Paneles publicados hoy para cliente.', $portalVisibleCount > 0 ? 'text-tertiary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Ocultos', (string) $portalHiddenCount, 'Paneles preparados pero no mostrados.', $portalHiddenCount > 0 ? 'text-primary' : 'text-secondary'); ?>
    </div>

    <div class="bg-surface rounded-[1.75rem] border border-secondary/10 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] overflow-hidden">
    <div class="px-6 py-5 border-b border-secondary/10 bg-neutral/20 flex items-center gap-2">
        <div>
            <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase mt-1">Paneles visibles</h3>
        </div>
        <?php echo crm_config_ui_tooltip('Aquí sólo se gobiernan los enganches declarados por módulos en `client.profile.panels`; no se edita el contenido de cada panel, sólo su disponibilidad y orden.'); ?>
    </div>

    <?php if ($action_ok === true): ?>
        <div class="mx-6 mt-4 bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($action_message !== '' ? $action_message : 'Portal actualizado correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($action_message !== '' ? $action_message : 'Portal actualizado correctamente.'); ?></p>
        </div>
    <?php elseif ($action_error !== ''): ?>
        <div class="mx-6 mt-4 bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($action_error); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>

    <div class="p-6 space-y-6">
        <form hx-post="router.php?view=configuracion_portal_clientes&action=save_portal_clientes" hx-target="#config-seccion" hx-swap="innerHTML" class="space-y-4">
            <section data-portal-mounts="1" class="space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Contenido del panel cliente</p>
                    <h4 class="font-display text-lg font-bold uppercase tracking-tight text-primary">Enganches permitidos</h4>
                </div>

                <?php if (empty($mountOptions)): ?>
                    <div class="border border-secondary/10 rounded-md p-4">
                        <p class="label-mono text-[10px] text-secondary">No hay mounts declarados en <code>client.profile.panels</code>.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto border border-secondary/10 rounded-md">
                        <table class="w-full min-w-[860px] border-collapse text-left">
                            <thead>
                                <tr class="bg-neutral/40 border-b border-secondary/10">
                                    <th class="px-4 py-3 label-mono text-secondary">Visible</th>
                                    <th class="px-4 py-3 label-mono text-secondary">Módulo</th>
                                    <th class="px-4 py-3 label-mono text-secondary">Panel</th>
                                    <th class="px-4 py-3 label-mono text-secondary">Pestaña</th>
                                    <th class="px-4 py-3 label-mono text-secondary">Orden</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-secondary/10">
                                <?php foreach ($mountOptions as $key => $mount): ?>
                                    <?php
                                    $visibility = $mountVisibilityMap[$key] ?? null;
                                    $visible = $visibility === null ? true : (bool) ($visibility['enabled'] ?? false);
                                    $order = $visibility === null ? (int) ($mount['order'] ?? 999) : (int) ($visibility['order'] ?? 999);
                                    ?>
                                    <tr>
                                        <td class="px-4 py-3">
                                            <label class="inline-flex items-center gap-2 text-xs text-primary">
                                                <input type="checkbox" name="mounts[<?php echo s($key); ?>][enabled]" value="1" class="<?php echo ui_field_classes('choice'); ?>"<?php echo $visible ? ' checked' : ''; ?>>
                                                Mostrar
                                            </label>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($mount['module_slug'] ?? '')); ?></p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="text-xs font-semibold text-primary"><?php echo s((string) ($mount['title'] ?? 'Panel')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($mount['mount_id'] ?? '')); ?></p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) (($mount['tab_id'] ?? '') !== '' ? $mount['tab_id'] : 'vista_general')); ?></p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <input type="number" name="mounts[<?php echo s($key); ?>][order]" value="<?php echo (int) $order; ?>" min="1" max="99999" class="w-28 <?php echo ui_field_classes('text', 'md', 'auto'); ?> text-xs">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <div class="flex justify-end">
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Guardar portal clientes</button>
            </div>
        </form>
    </div>
</div>
</div>
