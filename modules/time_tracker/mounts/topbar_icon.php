<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/mounts/topbar_icon.php
require_once __DIR__ . '/../actions/_common.php';

time_tracker_ensure_schema($pdo);
$userId = time_tracker_resolve_user_id();
$activeEntry = null;

if ($userId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT t.id, t.start_at, t.client_id, t.prospect_id, c.name AS client_name, p.name AS prospect_name
            FROM mod_time_entries t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            WHERE t.user_id = :user_id
              AND t.status = 'running'
            ORDER BY t.id DESC
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        $activeEntry = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $activeEntry = null;
    }
}

$mountDomId = 'topbar-time-tracker-' . md5((string) ($module_mount_view_id ?? 'time_tracker_topbar'));
$activeTitle = 'Iniciar cronómetro';
$activeStartTs = 0;
if (is_array($activeEntry)) {
    $targetLabel = 'General';
    $prospectName = trim((string) ($activeEntry['prospect_name'] ?? ''));
    $clientName = trim((string) ($activeEntry['client_name'] ?? ''));
    if ($prospectName !== '') {
        $targetLabel = 'Lead: ' . $prospectName;
    } elseif ($clientName !== '') {
        $targetLabel = 'Cliente: ' . $clientName;
    }
    $activeTitle = 'Detener cronómetro (' . $targetLabel . ')';
    $activeStartTs = strtotime((string) ($activeEntry['start_at'] ?? ''));
    if ($activeStartTs === false || $activeStartTs < 1) {
        $activeStartTs = time();
    }
}
?>

<div id="<?php echo s($mountDomId); ?>" class="flex items-center">
    <?php if ($activeEntry): ?>
        <span
            class="mr-2 px-2 py-1 rounded-xs border border-tertiary/40 bg-tertiary/10 text-tertiary font-mono text-[10px] font-bold shadow-[0_0_10px_rgba(99,102,241,0.22)]"
            title="<?php echo s($activeTitle); ?>"
            hx-get="router.php?view=time_tracker_panel&action=live_counter&start_ts=<?php echo (int) $activeStartTs; ?>"
            hx-trigger="load, every 1s"
            hx-swap="innerHTML"
        >00:00:00</span>
        <button
            type="button"
            hx-post="router.php?view=time_tracker_panel&action=stop_timer"
            hx-target="#topbar-icons-container"
            hx-swap="none"
            hx-vals='{"entry_id":"<?php echo (int) ($activeEntry['id'] ?? 0); ?>"}'
            class="relative flex items-center justify-center w-9 h-9 bg-red-500/10 hover:bg-red-500/20 rounded-xs border border-red-500/30 text-red-700 transition-all shadow-[0_0_12px_rgba(239,68,68,0.28)]"
            title="<?php echo s($activeTitle); ?>"
        >
            <span class="absolute -top-1 -right-1 w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M7 7h10v10H7z"></path></svg>
        </button>
    <?php else: ?>
        <button
            type="button"
            hx-post="router.php?view=time_tracker_panel&action=start_timer"
            hx-target="#topbar-icons-container"
            hx-swap="none"
            hx-vals='{"client_id":"0","prospect_id":"0","start_note":""}'
            class="flex items-center justify-center w-9 h-9 bg-neutral hover:bg-surface rounded-xs border border-secondary/10 text-secondary hover:text-tertiary transition-all"
            title="<?php echo s($activeTitle); ?>"
        >
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"></path></svg>
        </button>
    <?php endif; ?>
</div>
