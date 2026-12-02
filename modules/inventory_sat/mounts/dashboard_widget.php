<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/mounts/dashboard_widget.php

$repairing = 0;
$waiting = 0;
$finished = 0;

try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM mod_sat_orders WHERE status IN ('repairing', 'waiting_parts', 'finished') GROUP BY status");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($row['status'] === 'repairing') $repairing = (int)$row['count'];
        if ($row['status'] === 'waiting_parts') $waiting = (int)$row['count'];
        if ($row['status'] === 'finished') $finished = (int)$row['count'];
    }
} catch (Throwable $e) {
    // Ignorar
}
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Taller / SAT</p>
    <button hx-get="router.php?view=sat_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir Panel</button>
</div>

<div class="grid grid-cols-3 gap-2 mb-3">
    <div class="rounded-md border border-indigo-500/30 bg-indigo-500/10 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-indigo-700 leading-none"><?php echo $repairing; ?></p>
        <p class="label-mono text-[8px] text-indigo-600 uppercase mt-1">Reparando</p>
    </div>
    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-amber-700 leading-none"><?php echo $waiting; ?></p>
        <p class="label-mono text-[8px] text-amber-600 uppercase mt-1">Faltan Piezas</p>
    </div>
    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-emerald-700 leading-none"><?php echo $finished; ?></p>
        <p class="label-mono text-[8px] text-emerald-600 uppercase mt-1">Terminados</p>
    </div>
</div>
