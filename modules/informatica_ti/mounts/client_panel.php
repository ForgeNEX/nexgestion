<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/services_billing.php';
require_once __DIR__ . '/../lib/licenses_inventory.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';

$itClientId = isset($client_id) ? (int) $client_id : (int) ($_GET['id'] ?? 0);
$clientServices = [];
$billingHistory = [];
$activeLicenses = [];
$upcomingPlans = [];
$openIncidents = [];
$serviceMediaCountMap = [];

try {
    if ($itClientId > 0) {
        it_services_ensure_schema($pdo);
        it_services_process_due_billings($pdo);

        $svcStmt = $pdo->prepare("
            SELECT id, service_name, service_type, price_amount, recurrence_interval, recurrence_unit, next_charge_at, status
            FROM mod_it_client_services
            WHERE client_id = :client_id
              AND billing_mode = 'recurrente'
            ORDER BY status ASC, next_charge_at ASC, id DESC
            LIMIT 80
        ");
        $svcStmt->execute([':client_id' => $itClientId]);
        $clientServices = $svcStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($clientServices !== []) {
            $serviceIds = [];
            foreach ($clientServices as $svcRow) {
                $sid = (int) ($svcRow['id'] ?? 0);
                if ($sid > 0) {
                    $serviceIds[] = $sid;
                }
            }
            if ($serviceIds !== []) {
                $ph = implode(',', array_fill(0, count($serviceIds), '?'));
                $mcStmt = $pdo->prepare("
                    SELECT entity_id, COUNT(*) AS total
                    FROM core_media
                    WHERE entity_type = 'it_service'
                      AND entity_id IN ($ph)
                    GROUP BY entity_id
                ");
                $mcStmt->execute($serviceIds);
                foreach (($mcStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mc) {
                    $serviceMediaCountMap[(int) ($mc['entity_id'] ?? 0)] = (int) ($mc['total'] ?? 0);
                }
            }
        }

        $histStmt = $pdo->prepare("
            SELECT service_id, billed_for_date, billed_amount, status, created_at
            FROM mod_it_service_billing_history
            WHERE client_id = :client_id
            ORDER BY billed_for_date DESC, id DESC
            LIMIT 20
        ");
        $histStmt->execute([':client_id' => $itClientId]);
        $billingHistory = $histStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        it_licenses_ensure_schema($pdo);
        $licStmt = $pdo->prepare("
            SELECT
                cl.id,
                cat.software_name,
                cat.billing_model,
                cl.quantity,
                cl.expires_at,
                cl.total_sale_amount
            FROM mod_it_client_licenses cl
            INNER JOIN mod_it_license_catalog cat ON cat.id = cl.catalog_id
            WHERE cl.client_id = :client_id
              AND cl.status = 'activa'
            ORDER BY cl.expires_at IS NULL DESC, cl.expires_at ASC, cl.id DESC
            LIMIT 30
        ");
        $licStmt->execute([':client_id' => $itClientId]);
        $activeLicenses = $licStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        it_maintenance_ensure_schema($pdo);
        $planStmt = $pdo->prepare("
            SELECT plan_title, next_run_at, status
            FROM mod_it_maintenance_plans
            WHERE client_id = :client_id
              AND status IN ('activa', 'pausa')
            ORDER BY next_run_at ASC, id DESC
            LIMIT 12
        ");
        $planStmt->execute([':client_id' => $itClientId]);
        $upcomingPlans = $planStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $incStmt = $pdo->prepare("
            SELECT title, priority, status, sla_target_at
            FROM mod_it_incidents
            WHERE client_id = :client_id
              AND status IN ('abierta', 'en_progreso')
            ORDER BY opened_at DESC, id DESC
            LIMIT 12
        ");
        $incStmt->execute([':client_id' => $itClientId]);
        $openIncidents = $incStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    error_log('Error it client panel: ' . $e->getMessage());
}
?>
<section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">Espacio TI</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Cliente centralizado</h3>
        </div>
        <div class="flex items-center gap-2">
            <a
                href="router.php?view=it_servicios&client_id=<?php echo $itClientId; ?>"
                class="inline-flex px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Servicios</a>
            <a
                href="router.php?view=it_licencias&client_id=<?php echo $itClientId; ?>"
                class="inline-flex px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Licencias</a>
            <button
                type="button"
                id="it-open-client-media"
                class="inline-flex px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Medios TI</button>
        </div>
    </div>

    <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Servicios TI del cliente</p>
        <?php if ($clientServices === []): ?>
            <p class="text-sm text-secondary">Este cliente no tiene servicios TI registrados.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($clientServices as $svc): ?>
                    <?php
                    $svcId = (int) ($svc['id'] ?? 0);
                    $svcStatus = strtolower(trim((string) ($svc['status'] ?? 'activo')));
                    $interval = max(1, (int) ($svc['recurrence_interval'] ?? 1));
                    $unit = (string) ($svc['recurrence_unit'] ?? 'month');
                    $chipClass = $svcStatus === 'activo'
                        ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-700'
                        : ($svcStatus === 'pausa'
                            ? 'bg-amber-500/10 border border-amber-500/30 text-amber-700'
                            : 'bg-slate-500/10 border border-slate-500/30 text-slate-700');
                    ?>
                    <article class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($svc['service_name'] ?? 'Servicio')); ?></p>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo s($chipClass); ?>"><?php echo s($svcStatus); ?></span>
                                <p class="label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($svc['price_amount'] ?? 0), 2, ',', '.'); ?></p>
                            </div>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($svc['service_type'] ?? '')); ?> · <?php echo s(it_services_cycle_label($interval, $unit)); ?> · Próxima: <?php echo s((string) ($svc['next_charge_at'] ?? '-')); ?></p>
                        <div class="mt-2 flex items-center justify-end">
                            <button
                                type="button"
                                class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all it-open-service-media"
                                data-service-id="<?php echo $svcId; ?>"
                            >Medios (<?php echo (int) ($serviceMediaCountMap[$svcId] ?? 0); ?>)</button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Licencias activas</p>
        <?php if ($activeLicenses === []): ?>
            <p class="text-sm text-secondary">Este cliente no tiene licencias activas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($activeLicenses as $lic): ?>
                    <article class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($lic['software_name'] ?? 'Licencia')); ?></p>
                            <p class="label-mono text-[10px] text-secondary">x<?php echo (int) ($lic['quantity'] ?? 1); ?> · €<?php echo number_format((float) ($lic['total_sale_amount'] ?? 0), 2, ',', '.'); ?></p>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            <?php echo s((string) ($lic['billing_model'] ?? '')); ?> ·
                            Vence: <?php echo !empty($lic['expires_at']) ? s((string) $lic['expires_at']) : 'lifetime'; ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Historial facturado</p>
        <?php if ($billingHistory === []): ?>
            <p class="text-sm text-secondary">Sin historial de facturación registrado aún.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-md border border-secondary/10">
                <table class="w-full text-xs">
                    <thead class="bg-neutral/20">
                        <tr>
                            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary">Fecha</th>
                            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary">Importe</th>
                            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($billingHistory as $row): ?>
                            <tr>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($row['billed_for_date'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-secondary">€<?php echo number_format((float) ($row['billed_amount'] ?? 0), 2, ',', '.'); ?></td>
                                <td class="px-3 py-2"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] bg-emerald-500/10 border border-emerald-500/30 text-emerald-700"><?php echo s((string) ($row['status'] ?? 'facturado')); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Próximos mantenimientos</p>
        <?php if ($upcomingPlans === []): ?>
            <p class="text-sm text-secondary">Sin planes preventivos activos para este cliente.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($upcomingPlans as $plan): ?>
                    <article class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($plan['plan_title'] ?? 'Plan')); ?></p>
                            <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($plan['next_run_at'] ?? '-')); ?></p>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">Estado: <?php echo s((string) ($plan['status'] ?? '')); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Incidencias abiertas</p>
        <?php if ($openIncidents === []): ?>
            <p class="text-sm text-secondary">Sin incidencias abiertas en este cliente.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($openIncidents as $inc): ?>
                    <article class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($inc['title'] ?? 'Incidencia')); ?></p>
                            <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($inc['priority'] ?? 'media')); ?></p>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">Estado: <?php echo s((string) ($inc['status'] ?? 'abierta')); ?><?php if (!empty($inc['sla_target_at'])): ?> · SLA: <?php echo s(substr((string) $inc['sla_target_at'], 0, 10)); ?><?php endif; ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<script>
(() => {
    const openClientBtn = document.getElementById('it-open-client-media');
    openClientBtn?.addEventListener('click', () => {
        if (typeof window.coreOpenMediaPicker === 'function') {
            window.coreOpenMediaPicker({
                entityType: 'it_client',
                entityId: <?php echo (int) $itClientId; ?>,
                contextTitle: 'TI Cliente #<?php echo (int) $itClientId; ?>',
                targetInputId: '',
                targetLabelId: ''
            });
            return;
        }
        alert('No se pudo abrir Medios en este momento.');
    });
    const serviceButtons = document.querySelectorAll('.it-open-service-media[data-service-id]');
    serviceButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const serviceId = parseInt(String(btn.getAttribute('data-service-id') || '0'), 10) || 0;
            if (serviceId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'it_service',
                    entityId: serviceId,
                    contextTitle: 'Servicio TI #' + serviceId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            alert('No se pudo abrir Medios en este momento.');
        });
    });
})();
</script>
