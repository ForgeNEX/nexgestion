<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// mounts/booking_client_panel.php

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$appointments = [];
$bookingPage = max(1, (int) ($_GET['profile_page'] ?? 1));
$bookingPerPage = 8;
$bookingTotal = 0;
$bookingPages = 1;

if ($clientId > 0) {
    try {
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_booking_appointments WHERE client_id = ?');
        $countStmt->execute([$clientId]);
        $bookingTotal = max(0, (int) $countStmt->fetchColumn());
        $bookingPages = max(1, (int) ceil(max(1, $bookingTotal) / $bookingPerPage));
        $bookingPage = min($bookingPage, $bookingPages);
        $offset = ($bookingPage - 1) * $bookingPerPage;
        $stmt = $pdo->prepare("
            SELECT a.*, s.name as service_name
            FROM mod_booking_appointments a
            JOIN mod_booking_services s ON a.service_id = s.id
            WHERE a.client_id = ?
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
            LIMIT {$bookingPerPage} OFFSET {$offset}
        ");
        $stmt->execute([$clientId]);
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Ignorar
    }
}
?>
<?php include __DIR__ . '/../views/partials/profile_collection_styles.php'; ?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Reservas & Citas</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Historial del Cliente</h3>
        </div>
        <button hx-get="router.php?view=booking_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-sm hover:bg-tertiary/10">Abrir Agenda</button>
    </div>

    <?php if (empty($appointments)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no ha realizado ninguna reserva.</p>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($appointments as $apt):
                $appointmentStatus = strtolower(trim((string) ($apt['status'] ?? '')));
                $appointmentColor = profile_collection_color('appointment', $appointmentStatus);
            ?>
                <article class="profile-collection-card rounded-md border p-3 pl-5" style="--profile-collection-color:<?php echo s($appointmentColor); ?>">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <div class="min-w-0">
                            <p class="profile-collection-title flex items-center gap-2 text-sm font-bold">
                            <i data-core-icon="calendar" class="w-3 h-3 text-secondary"></i>
                            <?php echo s(date('d/m/Y', strtotime($apt['appointment_date']))); ?> a las <?php echo substr($apt['appointment_time'], 0, 5); ?>
                            </p>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            Servicio: <?php echo s($apt['service_name']); ?>
                        </p>
                        </div>
                        <span class="profile-collection-badge shrink-0 self-start rounded-md border px-2 py-0.5 label-mono text-[9px] uppercase font-bold md:self-center"><?php echo s($apt['status']); ?></span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (($module_mount_profile_pagination_url ?? '') !== '' && $bookingPages > 1): ?>
            <?php
            $profile_pagination_page = $bookingPage;
            $profile_pagination_pages = $bookingPages;
            $profile_pagination_total = $bookingTotal;
            $profile_pagination_items = count($appointments);
            $profile_pagination_per_page = $bookingPerPage;
            $profile_pagination_label = 'citas';
            $profile_pagination_base_url = (string) $module_mount_profile_pagination_url;
            include __DIR__ . '/../views/partials/profile_pagination.php';
            unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url);
            ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
