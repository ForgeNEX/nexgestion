<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/mounts/dashboard_widget.php
require_once __DIR__ . '/../lib/HestiaAPI.php';

$api = new HestiaAPI($pdo);
$isConfigured = $api->isConfigured();

$totalLinked = 0;
try {
    $stmt = $pdo->query('SELECT COUNT(DISTINCT client_id) FROM hestia_accounts');
    $totalLinked = (int) ($stmt ? $stmt->fetchColumn() : 0);
} catch (Throwable $e) {
    // ignorar
}

?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">HestiaCP</p>
    <button hx-get="router.php?view=hestiacp_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir panel</button>
</div>

<?php if (!$isConfigured): ?>
    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-amber-700"><i data-core-icon="triangle-alert" class="w-4 h-4"></i> Sin configurar</p>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 gap-2 mb-3">
        <div class="flex items-center justify-between rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
            <span class="label-mono text-[9px] text-secondary">Clientes con hosting</span>
            <span class="text-lg font-display font-bold text-primary"><?php echo (int) $totalLinked; ?></span>
        </div>
    </div>
<?php endif; ?>
