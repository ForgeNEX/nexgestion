<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/mounts/dashboard_widget.php
require_once __DIR__ . '/../actions/_common.php';

$userId = time_tracker_resolve_user_id();
$activeEntry = null;

if ($userId > 0) {
    try {
        time_tracker_ensure_schema($pdo);

        $stmt = $pdo->prepare("
            SELECT t.start_at, t.start_note, c.name AS client_name, p.name AS prospect_name
            FROM mod_time_entries t
            LEFT JOIN clients c ON t.client_id = c.id
            LEFT JOIN prospects p ON t.prospect_id = p.id
            WHERE t.user_id = ? AND t.status = 'running' 
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $activeEntry = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Ignorar
    }
}
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Control de Tiempo</p>
    <button hx-get="router.php?view=time_tracker_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ir al Panel</button>
</div>

<?php if ($activeEntry):
    $relationLabel = 'Tarea General';
    $prospectName = trim((string) ($activeEntry['prospect_name'] ?? ''));
    $clientName = trim((string) ($activeEntry['client_name'] ?? ''));
    if ($prospectName !== '') {
        $relationLabel = 'Lead: ' . $prospectName;
    } elseif ($clientName !== '') {
        $relationLabel = 'Cliente: ' . $clientName;
    }
    $startTs = strtotime($activeEntry['start_at']);
?>
    <div class="rounded-md border border-tertiary/30 bg-tertiary/5 px-4 py-3 relative overflow-hidden">
        <div class="absolute top-0 right-0 w-1 h-full bg-tertiary animate-pulse"></div>
        <div class="flex items-center gap-2 mb-1">
            <p class="label-mono text-[9px] text-tertiary"><i data-core-icon="clock" class="w-4 h-4"></i> CRONÓMETRO ACTIVO</p>
            <span class="px-1.5 py-0.5 rounded bg-tertiary text-white label-mono text-[8px] uppercase tracking-[0.12em] animate-pulse">En curso</span>
        </div>
        <p class="text-sm font-bold text-primary truncate"><?php echo s($relationLabel); ?></p>
        <?php if ($activeEntry['start_note']): ?>
            <p class="text-xs text-secondary truncate"><?php echo s($activeEntry['start_note']); ?></p>
        <?php endif; ?>
        
        <div
            class="mt-2 text-xl font-mono font-bold text-tertiary px-2 py-1 rounded border border-tertiary/40 bg-white/60 shadow-[0_0_14px_rgba(99,102,241,0.2)]"
            hx-get="router.php?view=time_tracker_panel&action=live_counter&start_ts=<?php echo (int) $startTs; ?>"
            hx-trigger="load, every 1s"
            hx-swap="innerHTML"
        >
            00:00:00
        </div>
    </div>
<?php else: ?>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-3 text-center">
        <p class="label-mono text-[9px] text-secondary">Sin cronómetro activo</p>
        <button hx-get="router.php?view=time_tracker_panel" hx-target="#main-content" class="mt-2 text-xs font-bold text-primary hover:text-tertiary"><i data-core-icon="play" class="w-4 h-4 mr-1"></i> Iniciar trabajo</button>
    </div>
<?php endif; ?>

