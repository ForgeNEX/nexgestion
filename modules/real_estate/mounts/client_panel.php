<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/mounts/client_panel.php
require_once __DIR__ . '/../lib.php';

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$statusOptions = re_get_followup_status_options($pdo);
$properties = [];

if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, ref_code, title, status, transaction_type, price, price_on_request, city 
            FROM mod_re_properties 
            WHERE client_id = ? 
            ORDER BY created_at DESC
        ");
        $stmt->execute([$clientId]);
        $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Ignorar
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Inmobiliaria</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Inmuebles Propiedad</h3>
        </div>
        <button hx-get="router.php?view=re_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Ir a Cartera</button>
    </div>

    <?php if (empty($properties)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene inmuebles asignados a su nombre.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($properties as $p): 
                $statusColor = 'text-emerald-500';
                $statusTxt = 'Disponible';
                $statusTxt = $statusOptions[(string) ($p['status'] ?? '')] ?? (string) ($p['status'] ?? 'Disponible');
                if ($p['status'] === 'reserved') { $statusColor = 'text-amber-500'; }
                if ($p['status'] === 'sold') { $statusColor = 'text-indigo-500'; $statusTxt = 'Vendido'; }
                if ($p['status'] === 'rented') { $statusColor = 'text-indigo-500'; $statusTxt = 'Alquilado'; }
                if ($p['status'] === 'inactive') { $statusColor = 'text-slate-400'; $statusTxt = 'Inactivo'; }
            ?>
                <div class="flex justify-between items-center bg-neutral/30 p-3 rounded-md border border-secondary/5 hover:border-tertiary/30 transition-colors">
                    <div>
                        <div class="flex items-center gap-2">
                            <i data-core-icon="house" class="w-3 h-3 text-secondary"></i>
                            <button hx-get="router.php?view=re_form&id=<?php echo (int)$p['id']; ?>" hx-target="#main-content" class="text-sm font-bold text-primary hover:text-tertiary transition-colors text-left max-w-[180px] md:max-w-xs truncate">
                                <?php echo s($p['title']); ?>
                            </button>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            REF: <?php echo s($p['ref_code'] ?: 'S/N'); ?> · <?php echo s($p['city'] ?: 'Sin ciudad'); ?>
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="font-mono font-bold text-sm text-primary block"><?php echo s(re_get_price_label($p)); ?></span>
                        <span class="<?php echo $statusColor; ?> label-mono text-[8px] uppercase font-bold"><?php echo $statusTxt; ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
