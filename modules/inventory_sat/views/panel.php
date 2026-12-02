<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/views/panel.php
require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$orders = [];
$stats = ['total' => 0, 'repairing' => 0, 'waiting' => 0, 'finished' => 0];

try {
    $stmt = $pdo->query("
        SELECT o.*, c.name as client_name, c.email as client_email
        FROM mod_sat_orders o
        LEFT JOIN clients c ON o.client_id = c.id
        ORDER BY o.created_at DESC
        LIMIT 100
    ");
    $orders = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    foreach ($orders as $o) {
        if (!in_array($o['status'], ['delivered', 'cancelled'])) $stats['total']++;
        if ($o['status'] === 'repairing') $stats['repairing']++;
        if ($o['status'] === 'waiting_parts') $stats['waiting']++;
        if ($o['status'] === 'finished') $stats['finished']++;
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar las órdenes de trabajo.';
}

$statusMap = [
    'received' => ['Recibido', 'bg-slate-500/10 text-slate-600 border-slate-500/30'],
    'budgeting' => ['En Presupuesto', 'bg-blue-500/10 text-blue-600 border-blue-500/30'],
    'waiting_parts' => ['Espera de Piezas', 'bg-amber-500/10 text-amber-700 border-amber-500/30'],
    'repairing' => ['Reparando', 'bg-indigo-500/10 text-indigo-700 border-indigo-500/30'],
    'finished' => ['Terminado', 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'],
    'delivered' => ['Entregado', 'bg-neutral text-secondary border-secondary/20'],
    'cancelled' => ['Cancelado', 'bg-red-500/10 text-red-700 border-red-500/30']
];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Órdenes de Trabajo';
    $moduleHeroDescription = 'Gestión operativa de Órdenes de Trabajo.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex gap-2">
            <button hx-get="router.php?view=sat_inventory" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:bg-neutral/50 transition-all inline-flex items-center">
                <i data-core-icon="boxes" class="w-4 h-4 mr-2"></i> Inventario
            </button>
            <button hx-get="router.php?view=sat_order_form&id=0" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:shadow-md transition-all inline-flex items-center">
                <i data-core-icon="plus" class="w-4 h-4 mr-2"></i> Nueva Orden
            </button>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Taller (Activos)</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['total']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Reparando</p>
            <p class="text-3xl font-display font-bold text-indigo-600"><?php echo $stats['repairing']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Bloqueados (Espera Piezas)</p>
            <p class="text-3xl font-display font-bold text-amber-600"><?php echo $stats['waiting']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Terminados (Por recoger)</p>
            <p class="text-3xl font-display font-bold text-emerald-600"><?php echo $stats['finished']; ?></p>
        </article>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary w-24">ID Orden</th>
                        <th class="px-6 py-4 label-mono text-secondary">Cliente</th>
                        <th class="px-6 py-4 label-mono text-secondary">Equipo / Vehículo</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">F. Estimada</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="6" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay órdenes de reparación.</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $o): 
                            $statusInfo = $statusMap[$o['status']] ?? ['Desconocido', 'bg-neutral text-secondary'];
                            $isArchived = in_array($o['status'], ['delivered', 'cancelled']);
                        ?>
                            <tr class="hover:bg-neutral/20 transition-colors <?php echo $isArchived ? 'opacity-50' : ''; ?>">
                                <td class="px-6 py-4">
                                    <p class="font-mono font-bold text-sm text-primary">#<?php echo str_pad($o['id'], 5, '0', STR_PAD_LEFT); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo date('d/m/Y', strtotime($o['created_at'])); ?></p>
                                </td>
                                <td class="px-6 py-4">
                                    <p class="font-bold text-sm text-primary"><?php echo s($o['client_name'] ?? 'Sin asignar'); ?></p>
                                </td>
                                <td class="px-6 py-4">
                                    <p class="text-sm font-semibold text-primary"><?php echo s($o['device_type']); ?> <?php echo s($o['device_brand']); ?></p>
                                    <p class="label-mono text-[9px] text-secondary">S/N o Ref: <?php echo s($o['device_sn'] ?: 'N/A'); ?></p>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex px-2 py-0.5 rounded-xs border label-mono text-[9px] <?php echo s($statusInfo[1]); ?> uppercase">
                                        <?php echo s($statusInfo[0]); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right label-mono text-[10px] text-secondary">
                                    <?php echo $o['estimated_delivery'] ? date('d/m/Y', strtotime($o['estimated_delivery'])) : 'Sin definir'; ?>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button hx-get="router.php?view=sat_order_form&id=<?php echo (int) $o['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all">
                                            <?php echo $isArchived ? 'Ver' : 'Gestionar'; ?>
                                        </button>
                                        <form hx-post="router.php?view=sat_panel&action=delete_order" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar definitivamente esta orden de trabajo?">
                                            <input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
                                            <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px] hover:bg-red-500/10 transition-all">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
