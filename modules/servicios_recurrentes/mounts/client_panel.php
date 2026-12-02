<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/mounts/client_panel.php
require_once __DIR__ . '/../helpers.php';

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$mountContext = (string) ($module_mount_context ?? 'staff');
$isPortalContext = $mountContext === 'client_portal';
$warningDays = 30;
$rows = [];
$historyByService = [];

if ($clientId > 0) {
    try {
        $warningStmt = $pdo->query('SELECT warning_days FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
        $warningDays = (int) ($warningStmt ? $warningStmt->fetchColumn() : 30);
        if ($warningDays <= 0) {
            $warningDays = 30;
        }

        $stmt = $pdo->prepare('
            SELECT s.id, s.service_name, s.purchased_at, s.expires_at, s.renewal_days, s.price_amount, s.status, s.notes, cat.name AS category_name
            FROM recurrent_services s
            INNER JOIN recurrent_service_categories cat ON cat.id = s.category_id
            WHERE s.client_id = :client_id
              AND (:portal_context = 0 OR s.status <> "cancelado")
            ORDER BY s.expires_at ASC, s.id ASC
        ');
        $stmt->execute([
            ':client_id' => $clientId,
            ':portal_context' => $isPortalContext ? 1 : 0,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $serviceIds = array_values(array_unique(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows)));
        $serviceIds = array_values(array_filter($serviceIds, static fn (int $id): bool => $id > 0));
        if ($serviceIds !== []) {
            $placeholders = [];
            $params = [];
            foreach ($serviceIds as $index => $serviceId) {
                $placeholder = ':service_id_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $serviceId;
            }

            $historyStmt = $pdo->prepare('
                SELECT h.id, h.service_id, h.event_type, h.payload_json, h.changed_by, h.created_at,
                       u.name AS actor_name, u.username AS actor_username
                FROM recurrent_service_history h
                LEFT JOIN users u ON u.id = h.changed_by
                WHERE h.service_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY h.created_at DESC, h.id DESC
                LIMIT 120
            ');
            $historyStmt->execute($params);
            $historyRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($historyRows as $historyRow) {
                $historyServiceId = (int) ($historyRow['service_id'] ?? 0);
                if ($historyServiceId <= 0 || isset($historyByService[$historyServiceId])) {
                    continue;
                }
                $historyByService[$historyServiceId] = $historyRow;
            }
        }
    } catch (Throwable $e) {
        $rows = [];
        $historyByService = [];
    }
}

$portalDueSoon = 0;
$portalExpired = 0;
foreach ($rows as $row) {
    $statusData = servicios_recurrentes_visual_status($row, $warningDays);
    if ((string) ($statusData['code'] ?? '') === 'por_vencer') {
        $portalDueSoon++;
    } elseif ((string) ($statusData['code'] ?? '') === 'vencido') {
        $portalExpired++;
    }
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary"><?php echo $isPortalContext ? 'Tus servicios activos y su vencimiento' : 'Servicios del cliente'; ?></p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo $isPortalContext ? 'Servicios y renovaciones' : 'Renovaciones asociadas'; ?></h3>
        </div>
        <?php if (!$isPortalContext): ?>
            <button hx-get="router.php?view=servicios_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Gestionar en módulo</button>
        <?php endif; ?>
    </div>

    <?php if ($isPortalContext && ($portalDueSoon > 0 || $portalExpired > 0)): ?>
        <div class="mb-4 rounded-lg border <?php echo $portalExpired > 0 ? 'border-red-300 bg-red-50' : 'border-amber-300 bg-amber-50'; ?> px-4 py-3">
            <p class="label-mono text-[10px] <?php echo $portalExpired > 0 ? 'text-red-700' : 'text-amber-700'; ?>">
                <?php if ($portalExpired > 0): ?>
                    Tienes <?php echo (int) $portalExpired; ?> servicio(s) vencido(s) y <?php echo (int) $portalDueSoon; ?> próximo(s) a vencer.
                <?php else: ?>
                    Tienes <?php echo (int) $portalDueSoon; ?> servicio(s) próximo(s) a vencer en los próximos <?php echo (int) $warningDays; ?> días.
                <?php endif; ?>
            </p>
            <p class="text-xs text-secondary mt-2">Si necesitas renovar o revisar un servicio, contacta con el equipo desde soporte del portal.</p>
        </div>
    <?php endif; ?>

    <?php if (empty($rows)): ?>
        <p class="label-mono text-[10px] text-secondary"><?php echo $isPortalContext ? 'No hay servicios recurrentes visibles todavía.' : 'Este cliente no tiene servicios recurrentes registrados.'; ?></p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($rows as $row): ?>
                <?php
                $statusData = servicios_recurrentes_visual_status($row, $warningDays);
                $progress = servicios_recurrentes_progress_data((string) ($row['purchased_at'] ?? ''), (string) ($row['expires_at'] ?? ''));
                $lastHistory = $historyByService[(int) ($row['id'] ?? 0)] ?? null;
                $lastHistoryMeta = is_array($lastHistory) ? servicios_recurrentes_history_meta($lastHistory) : null;
                ?>
                <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 space-y-3">
                    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h4 class="text-sm font-semibold text-primary"><?php echo s((string) ($row['service_name'] ?? 'Servicio')); ?></h4>
                                <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s((string) $statusData['class']); ?>">
                                    <?php echo s((string) $statusData['text']); ?>
                                </span>
                            </div>
                            <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($row['category_name'] ?? 'Categoría')); ?> · Renueva cada <?php echo (int) ($row['renewal_days'] ?? 0); ?>d</p>
                            <?php if (trim((string) ($row['notes'] ?? '')) !== '' && !$isPortalContext): ?>
                                <p class="text-xs text-secondary mt-2"><?php echo s((string) $row['notes']); ?></p>
                            <?php elseif (trim((string) ($row['notes'] ?? '')) !== '' && $isPortalContext): ?>
                                <p class="text-xs text-secondary mt-2"><?php echo s((string) $row['notes']); ?></p>
                            <?php endif; ?>
                            <?php if (is_array($lastHistoryMeta)): ?>
                                <p class="label-mono text-[10px] text-secondary mt-2">
                                    Último movimiento: <?php echo s((string) ($lastHistoryMeta['title'] ?? 'Movimiento')); ?>
                                    · <?php echo s((string) ($lastHistory['created_at'] ?? '')); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div class="text-left md:text-right">
                            <?php if ($row['price_amount'] !== null && $row['price_amount'] !== ''): ?>
                                <p class="font-display font-bold text-primary"><?php echo number_format((float) $row['price_amount'], 2, ',', '.'); ?> €</p>
                            <?php endif; ?>
                            <p class="label-mono text-[10px] text-secondary">Compra: <?php echo s((string) ($row['purchased_at'] ?? '')); ?></p>
                            <p class="label-mono text-[10px] text-secondary">Vence: <?php echo s((string) ($row['expires_at'] ?? '')); ?></p>
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="label-mono text-[10px] text-secondary">Progreso del ciclo</span>
                            <span class="label-mono text-[10px] text-secondary"><?php echo s((string) ($progress['caption'] ?? '0%')); ?></span>
                        </div>
                        <div class="relative h-2.5 rounded-full <?php echo s((string) ($progress['track'] ?? 'bg-slate-100')); ?> overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) ($progress['percent'] ?? 0); ?>">
                            <div class="h-full rounded-full <?php echo s((string) $progress['tone']); ?> transition-all duration-500" style="width: <?php echo (int) ($progress['display_percent'] ?? 0); ?>%;"></div>
                            <?php if ((int) ($progress['display_percent'] ?? 0) > 0): ?>
                                <span class="absolute top-1/2 -translate-y-1/2 h-3.5 w-3.5 rounded-full border-2 border-white shadow-xs <?php echo s((string) ($progress['dot'] ?? 'bg-slate-400')); ?>" style="left: calc(<?php echo (int) ($progress['display_percent'] ?? 0); ?>% - 0.4375rem);"></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (is_array($lastHistoryMeta) && trim((string) ($lastHistoryMeta['detail'] ?? '')) !== ''): ?>
                        <p class="text-xs text-secondary"><?php echo s((string) $lastHistoryMeta['detail']); ?></p>
                    <?php else: ?>
                        <p class="text-xs text-secondary"><?php echo s((string) ($progress['label'] ?? '')); ?></p>
                    <?php endif; ?>
                    <?php if ($isPortalContext): ?>
                        <div class="flex justify-end">
                            <a href="<?php echo s(app_path('portal.php?view_section=soporte')); ?>" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary">
                                Solicitar ayuda o renovación
                            </a>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
