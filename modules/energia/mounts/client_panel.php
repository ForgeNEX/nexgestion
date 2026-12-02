<?php
require_once __DIR__ . '/../actions/_common.php';

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
if ($clientId <= 0 || !energia_db_has_tables($pdo)) {
    return;
}

$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$currentUserId = (int) ($current_user_id ?? $_SESSION['user_id'] ?? 0);
$canCreateContract = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $groupId);
$canSeeMoney = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.ver_comisiones', $groupId);

$serviceLabels = energia_service_labels();
$summary = [
    'total' => 0,
    'active' => 0,
    'pending' => 0,
    'estimated' => 0.0,
    'renewal_attention' => 0,
    'renewal_overdue' => 0,
];
$contracts = [];
$renewalMap = [];

try {
    $supportsRenewLinks = energia_table_has_column($pdo, 'mod_energia_contratos', 'renewed_from_contract_id');
    $summaryAccess = energia_contract_access_scope($pdo, $currentUserId, $groupId, 'c', 'energia_client_summary_access');
    $summaryStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN c.estado = 'activo' THEN 1 ELSE 0 END) AS active_total,
            " . ($canSeeMoney ? 'SUM(COALESCE(c.comision_estimada, 0) + COALESCE(c.bonus_estimado, 0))' : '0') . " AS estimated_total
        FROM mod_energia_contratos c
        WHERE c.client_id = :client_id
          AND " . energia_contract_active_where($pdo, 'c') . "
          " . ($summaryAccess['where'] ? (' AND ' . implode(' AND ', $summaryAccess['where'])) : '') . "
    ");
    $summaryStmt->execute(array_merge([':client_id' => $clientId], $summaryAccess['params']));
    $row = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $summary['total'] = (int) ($row['total'] ?? 0);
    $summary['active'] = (int) ($row['active_total'] ?? 0);
    $summary['estimated'] = round((float) ($row['estimated_total'] ?? 0), 2);

    $stateAccess = energia_contract_access_scope($pdo, $currentUserId, $groupId, 'c', 'energia_client_states_access');
    $stateCountsStmt = $pdo->prepare('SELECT c.estado, COUNT(*) AS total FROM mod_energia_contratos c WHERE c.client_id = :client_id AND ' . energia_contract_active_where($pdo, 'c') . ($stateAccess['where'] ? (' AND ' . implode(' AND ', $stateAccess['where'])) : '') . ' GROUP BY c.estado');
    $stateCountsStmt->execute(array_merge([':client_id' => $clientId], $stateAccess['params']));
    foreach ($stateCountsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $stateCount) {
        if (energia_contract_is_open_pipeline_state((string) ($stateCount['estado'] ?? ''))) {
            $summary['pending'] += (int) ($stateCount['total'] ?? 0);
        }
    }

    $listAccess = energia_contract_access_scope($pdo, $currentUserId, $groupId, 'c', 'energia_client_list_access');
    $contractsStmt = $pdo->prepare("
        SELECT
            c.id,
            c.contrato_ref,
            " . ($supportsRenewLinks ? 'c.renewed_from_contract_id' : 'NULL AS renewed_from_contract_id') . ",
            c.referencia_comercializadora,
            c.servicio,
            c.estado,
            c.cups,
            c.cups_gas,
            c.fecha_alta,
            c.fecha_activacion,
            c.fecha_cancelacion,
            c.datos_json,
            co.nombre AS comercializadora_nombre,
            cog.nombre AS comercializadora_gas_nombre
        FROM mod_energia_contratos c
        LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
        LEFT JOIN mod_energia_comercializadoras cog ON cog.id = c.comercializadora_gas_id
        WHERE c.client_id = :client_id AND " . energia_contract_active_where($pdo, 'c') . "
        " . ($listAccess['where'] ? (' AND ' . implode(' AND ', $listAccess['where'])) : '') . "
        ORDER BY COALESCE(c.fecha_activacion, c.fecha_alta, c.created_at) DESC, c.id DESC
        LIMIT 8
    ");
    $contractsStmt->execute(array_merge([':client_id' => $clientId], $listAccess['params']));
    $contracts = $contractsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $renewalAccess = energia_contract_access_scope($pdo, $currentUserId, $groupId, 'c', 'energia_client_renewals_access');
    $renewalRowsStmt = $pdo->prepare('SELECT c.id, c.fecha_alta, c.fecha_activacion, c.datos_json FROM mod_energia_contratos c WHERE c.client_id = :client_id AND ' . energia_contract_active_where($pdo, 'c') . ' AND COALESCE(c.fecha_baja, "") = "" AND COALESCE(c.fecha_cancelacion, "") = ""' . ($renewalAccess['where'] ? (' AND ' . implode(' AND ', $renewalAccess['where'])) : '') . ' LIMIT 500');
    $renewalRowsStmt->execute(array_merge([':client_id' => $clientId], $renewalAccess['params']));
    $renewalRows = $renewalRowsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $renewalMap = energia_contract_active_child_renewal_map($pdo, array_column($renewalRows, 'id'));
    foreach ($renewalRows as $renewalRow) {
        $renewalMeta = energia_contract_renewal_due_meta($renewalRow);
        if ($renewalMeta === null || !empty($renewalMap[(int) ($renewalRow['id'] ?? 0)]['count'])) {
            continue;
        }
        $daysRemaining = (int) ($renewalMeta['days_remaining'] ?? 0);
        if ($daysRemaining < 0) {
            $summary['renewal_overdue']++;
            $summary['renewal_attention']++;
        } elseif ($daysRemaining <= 30) {
            $summary['renewal_attention']++;
        }
    }
} catch (Throwable $e) {
    $contracts = [];
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between gap-3 mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Modulo Energia</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Contratos Energéticos</h3>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($canCreateContract): ?><button
                hx-get="router.php?view=energia_contrato_form&id=0&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase"
            >Nuevo contrato</button><?php endif; ?>
            <button
                hx-get="router.php?view=energia_contratos&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 text-primary label-mono text-[10px] uppercase hover:text-tertiary"
            >Abrir modulo</button>
            <button
                hx-get="router.php?view=energia_vencimientos&client_id=<?php echo (int) $clientId; ?>&energia-venc-renewal-status=pendientes"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-amber-500/30 text-amber-700 label-mono text-[10px] uppercase"
            >Renovaciones<?php if ($summary['renewal_attention'] > 0): ?> · <?php echo (int) $summary['renewal_attention']; ?><?php endif; ?></button>
        </div>
    </div>

    <div class="grid grid-cols-2 <?php echo $canSeeMoney ? 'xl:grid-cols-4' : 'xl:grid-cols-3'; ?> gap-3 mb-4">
        <div class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <p class="label-mono text-[10px] text-secondary">Contratos</p>
            <p class="text-2xl font-bold text-primary"><?php echo $summary['total']; ?></p>
        </div>
        <div class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <p class="label-mono text-[10px] text-secondary">Activos</p>
            <p class="text-2xl font-bold text-emerald-700"><?php echo $summary['active']; ?></p>
        </div>
        <div class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <p class="label-mono text-[10px] text-secondary">Pipeline abierto</p>
            <p class="text-2xl font-bold text-amber-700"><?php echo $summary['pending']; ?></p>
        </div>
        <?php if ($canSeeMoney): ?><div class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <p class="label-mono text-[10px] text-secondary">Ingreso estimado</p>
            <p class="text-2xl font-bold text-primary"><?php echo number_format($summary['estimated'], 2); ?> €</p>
        </div><?php endif; ?>
    </div>
    <?php if ($summary['renewal_attention'] > 0): ?><div class="mb-4 rounded-md border <?php echo $summary['renewal_overdue'] > 0 ? 'border-rose-500/30 bg-rose-500/5' : 'border-amber-500/30 bg-amber-500/5'; ?> px-3 py-2 flex items-center justify-between gap-3"><p class="label-mono text-[10px] <?php echo $summary['renewal_overdue'] > 0 ? 'text-rose-700' : 'text-amber-700'; ?>"><?php echo $summary['renewal_overdue'] > 0 ? (int) $summary['renewal_overdue'] . ' contrato(s) vencido(s)' : 'Sin vencidos'; ?> · <?php echo (int) $summary['renewal_attention']; ?> requieren seguimiento de renovación.</p><button hx-get="router.php?view=energia_vencimientos&client_id=<?php echo (int) $clientId; ?>&energia-venc-renewal-status=pendientes" hx-target="#main-content" class="label-mono text-[9px] text-primary">Ver bandeja</button></div><?php endif; ?>

    <?php if ($contracts === []): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente aún no tiene contratos energéticos vinculados.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($contracts as $contract): ?>
                <?php
                $serviceKey = (string) ($contract['servicio'] ?? 'electricidad');
                $serviceLabel = $serviceLabels[$serviceKey] ?? ucfirst($serviceKey);
                $supplyText = trim(implode(' · ', array_values(array_filter([
                    (string) ($contract['cups'] ?? ''),
                    (string) ($contract['cups_gas'] ?? ''),
                ], static fn(string $value): bool => $value !== ''))));
                $companyText = trim(implode(' / ', array_values(array_filter([
                    (string) ($contract['comercializadora_nombre'] ?? ''),
                    (string) ($contract['comercializadora_gas_nombre'] ?? ''),
                ], static fn(string $value): bool => $value !== ''))));
                $dateText = (string) ($contract['fecha_activacion'] ?: ($contract['fecha_alta'] ?: ($contract['fecha_cancelacion'] ?: '')));
                $isRenewal = (int) ($contract['renewed_from_contract_id'] ?? 0) > 0;
                $renewalMeta = energia_contract_renewal_due_meta($contract);
                $renewalChild = $renewalMap[(int) ($contract['id'] ?? 0)] ?? ['count' => 0, 'latest_contract_id' => 0];
                $daysRemaining = $renewalMeta !== null ? (int) ($renewalMeta['days_remaining'] ?? 0) : null;
                ?>
                <article class="rounded-md border border-secondary/10 bg-neutral/25 p-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-semibold text-primary"><?php echo s((string) $contract['contrato_ref']); ?></p>
                                <span class="inline-flex px-2 py-0.5 rounded-md border border-secondary/20 label-mono text-[9px] uppercase"><?php echo s($serviceLabel); ?></span>
                                <span class="inline-flex px-2 py-0.5 rounded-md border border-secondary/20 label-mono text-[9px] uppercase"><?php echo s((string) $contract['estado']); ?></span>
                                <?php if ($isRenewal): ?><span class="inline-flex px-2 py-0.5 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[9px] uppercase">Renovación</span><?php endif; ?>
                            </div>
                            <?php if ($companyText !== ''): ?><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($companyText); ?></p><?php endif; ?>
                            <?php if ($supplyText !== ''): ?><p class="label-mono text-[9px] text-secondary"><?php echo s($supplyText); ?></p><?php endif; ?>
                            <?php if ((string) ($contract['referencia_comercializadora'] ?? '') !== ''): ?><p class="label-mono text-[9px] text-secondary">Ref. cía: <?php echo s((string) $contract['referencia_comercializadora']); ?></p><?php endif; ?>
                            <?php if ($daysRemaining !== null && empty($renewalChild['count'])): ?><p class="label-mono text-[9px] mt-1 <?php echo $daysRemaining < 0 ? 'text-rose-700' : ($daysRemaining <= 30 ? 'text-amber-700' : 'text-secondary'); ?>"><?php echo $daysRemaining < 0 ? 'Renovación vencida hace ' . abs($daysRemaining) . ' días' : ('Renovación: ' . $daysRemaining . ' días'); ?></p><?php elseif (!empty($renewalChild['count'])): ?><p class="label-mono text-[9px] mt-1 text-emerald-700">Renovación vinculada</p><?php endif; ?>
                        </div>
                        <div class="text-right">
                            <?php if ($dateText !== ''): ?><p class="label-mono text-[9px] text-secondary mb-2"><?php echo s($dateText); ?></p><?php endif; ?>
                            <button
                                hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) $contract['id']; ?>"
                                hx-target="#main-content"
                                class="px-3 py-1 rounded-md border border-secondary/20 text-primary label-mono text-[9px] uppercase hover:text-tertiary"
                            >Ver expediente</button>
                            <?php if ($canCreateContract && $daysRemaining !== null && $daysRemaining <= 30 && empty($renewalChild['count'])): ?><button hx-get="router.php?view=energia_contrato_form&id=0&renew_from=<?php echo (int) $contract['id']; ?>" hx-target="#main-content" class="mt-2 px-3 py-1 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[9px] uppercase">Renovar</button><?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
