<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// mounts/booking_dashboard.php

$today = date('Y-m-d');
$appointments = [];

try {
    $stmt = $pdo->prepare("
        SELECT a.id, a.appointment_time, a.guest_name, s.name as service_name, a.status 
        FROM mod_booking_appointments a
        JOIN mod_booking_services s ON a.service_id = s.id
        WHERE a.appointment_date = ? 
        ORDER BY a.appointment_time ASC
        LIMIT 5
    ");
    $stmt->execute([$today]);
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Ignorar
}
?>

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Reservas & Citas</p>
    <button hx-get="router.php?view=booking_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver Agenda</button>
</div>

<h4 class="font-display font-bold text-primary mb-3">Citas para Hoy</h4>

<?php if (empty($appointments)): ?>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-4 text-center">
        <p class="label-mono text-[9px] text-secondary">No hay citas programadas para hoy.</p>
    </div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($appointments as $apt): 
            $statusColor = ui_badge_classes('neutral', 'soft', 'sm');
            if ($apt['status'] === 'pending') $statusColor = ui_badge_classes('warning', 'soft', 'sm');
            if ($apt['status'] === 'confirmed') $statusColor = ui_badge_classes('info', 'soft', 'sm');
            if ($apt['status'] === 'completed') $statusColor = ui_badge_classes('success', 'soft', 'sm');
        ?>
            <div class="flex items-center gap-3 p-2 rounded-md border border-secondary/10 bg-surface">
                <div class="px-2 py-1 rounded bg-neutral label-mono text-[10px] font-bold text-primary">
                    <?php echo substr($apt['appointment_time'], 0, 5); ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold text-primary truncate"><?php echo s($apt['guest_name']); ?></p>
                    <p class="label-mono text-[8px] text-secondary truncate"><?php echo s($apt['service_name']); ?></p>
                </div>
                <span class="inline-flex px-1.5 py-0.5 rounded border label-mono text-[8px] <?php echo s($statusColor); ?> uppercase">
                    <?php echo s($apt['status']); ?>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
