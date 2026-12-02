<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/mounts/dashboard_widget.php

$total = 0;
$available = 0;
$rent = 0;

try {
    $stmt = $pdo->query("SELECT status, transaction_type, COUNT(*) as count FROM mod_re_properties GROUP BY status, transaction_type");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $total += (int)$row['count'];
        if ($row['status'] === 'available') $available += (int)$row['count'];
        if ($row['status'] === 'available' && $row['transaction_type'] === 'rent') $rent += (int)$row['count'];
    }
} catch (Throwable $e) {
    // Ignorar
}

$publicUrl = app_public_url('inmuebles');
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Inmobiliaria</p>
    <button hx-get="router.php?view=re_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Gestor</button>
</div>

<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-center">
        <p class="text-xl font-display font-bold text-emerald-700"><?php echo $available; ?></p>
        <p class="label-mono text-[8px] text-emerald-600 uppercase">Disponibles</p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 text-center">
        <p class="text-xl font-display font-bold text-primary"><?php echo $total; ?></p>
        <p class="label-mono text-[8px] text-secondary uppercase">Total Cartera</p>
    </div>
</div>

<a href="<?php echo s($publicUrl); ?>" target="_blank" class="block w-full py-2 text-center rounded border border-tertiary/20 text-tertiary text-xs font-bold hover:bg-tertiary/10 transition-colors">
    <i data-core-icon="globe" class="w-4 h-4 mr-1"></i> Abrir Portal Público
</a>
