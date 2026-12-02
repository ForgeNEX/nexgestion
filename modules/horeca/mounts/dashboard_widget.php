<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/horeca/mounts/dashboard_widget.php

$totalItems = 0;
$totalCategories = 0;

try {
    $stmt1 = $pdo->query("SELECT COUNT(*) FROM mod_horeca_items WHERE is_active = 1");
    $totalItems = (int) ($stmt1 ? $stmt1->fetchColumn() : 0);

    $stmt2 = $pdo->query("SELECT COUNT(*) FROM mod_horeca_categories WHERE is_active = 1");
    $totalCategories = (int) ($stmt2 ? $stmt2->fetchColumn() : 0);
} catch (Throwable $e) {
    // Ignorar
}

$publicMenuUrl = app_public_url('menu');
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">HORECA</p>
    <button hx-get="router.php?view=horeca_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Editar Carta</button>
</div>

<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 text-center">
        <p class="text-xl font-display font-bold text-primary"><?php echo $totalCategories; ?></p>
        <p class="label-mono text-[8px] text-secondary uppercase">Categorías</p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 text-center">
        <p class="text-xl font-display font-bold text-primary"><?php echo $totalItems; ?></p>
        <p class="label-mono text-[8px] text-secondary uppercase">Platos Activos</p>
    </div>
</div>

<a href="<?php echo s($publicMenuUrl); ?>" target="_blank" class="block w-full py-2 text-center rounded bg-tertiary/10 border border-tertiary/30 text-tertiary text-xs font-bold hover:bg-tertiary hover:text-white transition-colors">
    <i data-core-icon="qr-code" class="w-4 h-4 mr-1"></i> Ver Menú QR
</a>
