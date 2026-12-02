<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/mounts/client_panel.php

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$orders = [];

if ($clientId > 0) {
    try {
        // Obtenemos las órdenes y calculamos su coste total al vuelo
        $stmt = $pdo->prepare("
            SELECT o.id, o.device_type, o.device_brand, o.status, o.created_at,
                   (o.labor_cost + COALESCE((SELECT SUM(quantity * unit_price) FROM mod_sat_order_parts WHERE order_id = o.id), 0)) as total_cost
            FROM mod_sat_orders o 
            WHERE o.client_id = ? 
            ORDER BY o.created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$clientId]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Ignorar
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Taller / SAT</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Historial Reparaciones</h3>
        </div>
        <button hx-get="router.php?view=sat_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Ver Taller</button>
    </div>

    <?php if (empty($orders)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene ningún equipo en el taller ni reparaciones previas.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($orders as $o): 
                $statusColor = 'text-slate-500';
                $statusTxt = 'Recibido';
                if ($o['status'] === 'budgeting') { $statusColor = 'text-blue-500'; $statusTxt = 'En Presupuesto'; }
                if ($o['status'] === 'waiting_parts') { $statusColor = 'text-amber-500'; $statusTxt = 'Piezas'; }
                if ($o['status'] === 'repairing') { $statusColor = 'text-indigo-500'; $statusTxt = 'Reparando'; }
                if ($o['status'] === 'finished') { $statusColor = 'text-emerald-500'; $statusTxt = 'Terminado'; }
                if ($o['status'] === 'delivered') { $statusColor = 'text-secondary'; $statusTxt = 'Entregado'; }
                if ($o['status'] === 'cancelled') { $statusColor = 'text-red-500'; $statusTxt = 'Cancelado'; }
            ?>
                <div class="flex justify-between items-center bg-neutral/30 p-3 rounded-md border border-secondary/5 hover:border-tertiary/30 transition-colors">
                    <div>
                        <div class="flex items-center gap-2">
                            <i data-core-icon="wrench" class="w-3 h-3 text-secondary"></i>
                            <button hx-get="router.php?view=sat_order_form&id=<?php echo (int)$o['id']; ?>" hx-target="#main-content" class="text-sm font-bold text-primary hover:text-tertiary transition-colors">
                                <?php echo s($o['device_type'] . ' ' . $o['device_brand']); ?>
                            </button>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            Ingreso: <?php echo date('d/m/Y', strtotime($o['created_at'])); ?> 
                            · <span class="<?php echo $statusColor; ?> font-bold uppercase"><?php echo $statusTxt; ?></span>
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="font-mono font-bold text-sm text-primary block"><?php echo number_format((float)$o['total_cost'], 2); ?> €</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
