<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/mounts/dashboard_widget.php
require_once __DIR__ . '/../helpers.php';

$warningDays = 30;
$dueSoon = 0;
$expired = 0;
$dueToday = 0;
$dueThisWeek = 0;
$upcoming = [];
$todayTs = strtotime(date('Y-m-d'));

try {
    $warningStmt = $pdo->query('SELECT warning_days FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
    $warningDays = (int) ($warningStmt ? $warningStmt->fetchColumn() : 30);
    if ($warningDays <= 0) {
        $warningDays = 30;
    }

    $servicesStmt = $pdo->query('
        SELECT s.service_name, s.expires_at, c.name AS client_name
        FROM recurrent_services s
        INNER JOIN clients c ON c.id = s.client_id
        WHERE s.status <> "cancelado"
        ORDER BY s.expires_at ASC
        LIMIT 200
    ');
    $rows = $servicesStmt ? $servicesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    foreach ($rows as $row) {
        $expTs = strtotime((string) ($row['expires_at'] ?? ''));
        if ($expTs === false || $todayTs === false) {
            continue;
        }
        $daysLeft = (int) floor(($expTs - $todayTs) / 86400);
        if ($daysLeft < 0) {
            $expired++;
            continue;
        }
        if ($daysLeft <= $warningDays) {
            $dueSoon++;
            if ($daysLeft === 0) {
                $dueToday++;
            }
            if ($daysLeft >= 0 && $daysLeft <= 7) {
                $dueThisWeek++;
            }
            if (count($upcoming) < 5) {
                $upcoming[] = [
                    'service_name' => (string) ($row['service_name'] ?? 'Servicio'),
                    'client_name' => (string) ($row['client_name'] ?? 'Cliente'),
                    'days_left' => $daysLeft,
                    'expires_at' => (string) ($row['expires_at'] ?? ''),
                    'progress' => servicios_recurrentes_progress_data('', (string) ($row['expires_at'] ?? '')),
                ];
            }
        }
    }
} catch (Throwable $e) {
    $upcoming = [];
}
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Servicios recurrentes</p>
    <button hx-get="router.php?view=servicios_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir módulo</button>
</div>
<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-amber-700">Próximos (<?php echo (int) $warningDays; ?>d)</p>
        <p class="text-xl font-display font-bold text-amber-700"><?php echo (int) $dueSoon; ?></p>
    </div>
    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-red-700">Vencidos</p>
        <p class="text-xl font-display font-bold text-red-700"><?php echo (int) $expired; ?></p>
    </div>
</div>
<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-sky-500/30 bg-sky-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-sky-700">Vencen hoy</p>
        <p class="text-lg font-display font-bold text-sky-700"><?php echo (int) $dueToday; ?></p>
    </div>
    <div class="rounded-md border border-violet-500/30 bg-violet-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-violet-700">Esta semana</p>
        <p class="text-lg font-display font-bold text-violet-700"><?php echo (int) $dueThisWeek; ?></p>
    </div>
</div>
<?php if (empty($upcoming)): ?>
    <p class="label-mono text-[9px] text-secondary">Sin renovaciones próximas.</p>
<?php else: ?>
    <ul class="space-y-2">
        <?php foreach ($upcoming as $row): ?>
            <li class="border border-secondary/10 rounded-md px-3 py-2">
                <p class="text-xs font-semibold text-primary truncate"><?php echo s($row['service_name']); ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo s($row['client_name']); ?> · <?php echo (int) $row['days_left']; ?>d · <?php echo s((string) $row['expires_at']); ?></p>
                <div class="mt-2 flex items-center justify-between gap-2">
                    <span class="label-mono text-[8px] text-secondary"><?php echo s((string) (($row['progress']['label'] ?? ''))); ?></span>
                    <span class="label-mono text-[8px] text-secondary"><?php echo s((string) (($row['progress']['caption'] ?? '0%'))); ?></span>
                </div>
                <div class="mt-1 relative h-2 rounded-full <?php echo s((string) (($row['progress']['track'] ?? 'bg-slate-100'))); ?> overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) (($row['progress']['percent'] ?? 0)); ?>">
                    <div class="h-full rounded-full <?php echo s((string) (($row['progress']['tone'] ?? 'bg-slate-400'))); ?>" style="width: <?php echo (int) (($row['progress']['display_percent'] ?? 0)); ?>%;"></div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
