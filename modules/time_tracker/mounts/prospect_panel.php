<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/mounts/prospect_panel.php
require_once __DIR__ . '/../actions/_common.php';

time_tracker_ensure_schema($pdo);

$prospectId = isset($module_mount_prospect_id) ? (int) $module_mount_prospect_id : 0;
$totalSeconds = 0;
$recentEntries = [];

if ($prospectId > 0) {
    try {
        $stmtTotal = $pdo->prepare("
            SELECT COALESCE(SUM(duration_sec), 0)
            FROM mod_time_entries
            WHERE status = 'stopped' AND prospect_id = :prospect_id
        ");
        $stmtTotal->execute([':prospect_id' => $prospectId]);
        $totalSeconds = (int) $stmtTotal->fetchColumn();

        $stmtRecent = $pdo->prepare("
            SELECT
                t.*,
                p.name AS prospect_name,
                u.name AS user_name,
                u.email AS user_email,
                u.avatar_style AS user_avatar_style,
                u.avatar_seed AS user_avatar_seed
            FROM mod_time_entries t
            LEFT JOIN prospects p ON p.id = t.prospect_id
            LEFT JOIN users u ON u.id = t.user_id
            WHERE t.status = 'stopped'
              AND t.prospect_id = :prospect_id
            ORDER BY t.end_at DESC, t.id DESC
            LIMIT 12
        ");
        $stmtRecent->execute([':prospect_id' => $prospectId]);
        $recentEntries = $stmtRecent->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $recentEntries = [];
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Control de Tiempo</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Horas del Lead</h3>
        </div>
        <div class="text-right">
            <span class="block text-2xl font-display font-bold text-tertiary"><?php echo s(time_tracker_format_duration((int) $totalSeconds)); ?></span>
            <span class="label-mono text-[9px] text-secondary">Total acumulado</span>
        </div>
    </div>

    <?php if (empty($recentEntries)): ?>
        <p class="label-mono text-[10px] text-secondary border-t border-secondary/10 pt-4">No hay horas registradas para este lead.</p>
    <?php else: ?>
        <div class="space-y-3 border-t border-secondary/10 pt-4">
            <?php foreach ($recentEntries as $entry): ?>
                <?php
                $userName = (string) ($entry['user_name'] ?? 'Usuario');
                $userEmail = (string) ($entry['user_email'] ?? $userName);
                $avatar = user_avatar_choice((string) ($entry['user_avatar_style'] ?? ''), (string) ($entry['user_avatar_seed'] ?? ''), $userEmail);
                $avatarUrl = user_avatar_url((string) ($avatar['style'] ?? 'initials'), (string) ($avatar['seed'] ?? 'user'), 48);
                $startAt = (string) ($entry['start_at'] ?? '');
                $endAt = (string) ($entry['end_at'] ?? '');
                ?>
                <article class="p-3 rounded-md border border-secondary/15 bg-neutral/40">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <img src="<?php echo s($avatarUrl); ?>" alt="<?php echo s($userName); ?>" class="w-8 h-8 rounded-xs border border-secondary/20 bg-surface object-cover">
                            <div>
                                <p class="text-sm font-semibold text-primary"><?php echo s($userName); ?></p>
                                <span class="inline-flex mt-1 px-2 py-0.5 rounded-xs border label-mono text-[9px] bg-sky-500/10 text-sky-700 border-sky-500/30">Lead: <?php echo s((string) ($entry['prospect_name'] ?? ('#' . $prospectId))); ?></span>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-1 rounded-md border border-secondary/20 bg-white/70 font-mono text-xs text-primary"><?php echo s($startAt !== '' ? date('d/m/Y', strtotime($startAt)) : '---'); ?></span>
                            <span class="px-2 py-1 rounded-md border border-blue-500/30 bg-blue-500/10 font-mono text-xs text-blue-700">I: <?php echo s($startAt !== '' ? date('H:i', strtotime($startAt)) : '--:--'); ?></span>
                            <span class="px-2 py-1 rounded-md border border-rose-500/30 bg-rose-500/10 font-mono text-xs text-rose-700">F: <?php echo s($endAt !== '' ? date('H:i', strtotime($endAt)) : '--:--'); ?></span>
                            <span class="px-2.5 py-1 rounded-md border border-tertiary/30 bg-tertiary/10 font-mono text-sm font-bold text-tertiary"><?php echo s(time_tracker_format_duration((int) ($entry['duration_sec'] ?? 0))); ?></span>
                        </div>
                    </div>
                    <?php if (!empty($entry['start_note']) || !empty($entry['end_note'])): ?>
                        <div class="mt-2 text-xs text-secondary">
                            <?php if (!empty($entry['start_note'])): ?><p><span class="text-primary font-bold">Inicio:</span> <?php echo s((string) $entry['start_note']); ?></p><?php endif; ?>
                            <?php if (!empty($entry['end_note'])): ?><p><span class="text-primary font-bold">Fin:</span> <?php echo s((string) $entry['end_note']); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
