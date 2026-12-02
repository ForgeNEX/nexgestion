<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/mounts/dashboard_widget.php

$draftContracts = 0;
$sentContracts = 0;

try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM mod_contracts WHERE status IN ('draft', 'sent') GROUP BY status");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($row['status'] === 'draft') $draftContracts = (int)$row['count'];
        if ($row['status'] === 'sent') $sentContracts = (int)$row['count'];
    }
} catch (Throwable $e) {
    // Ignorar
}
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Documentación Legal</p>
    <button hx-get="router.php?view=contracts_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver todos</button>
</div>

<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-amber-700">Borradores</p>
        <p class="text-xl font-display font-bold text-amber-700"><?php echo $draftContracts; ?></p>
    </div>
    <div class="rounded-md border border-indigo-500/30 bg-indigo-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-indigo-700">Enviados (Pendientes)</p>
        <p class="text-xl font-display font-bold text-indigo-700"><?php echo $sentContracts; ?></p>
    </div>
</div>
