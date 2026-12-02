<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para usar liquidaciones.</p></div>';
    return;
}
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">Liquidacion invalida.</p></div>';
    return;
}
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}
$canExport = $can('energia_liquidaciones.exportar');
$canReviewIntegrity = $can('energia_liquidaciones.aprobar');
$canRecalculate = $canReviewIntegrity;
$canReopen = $canReviewIntegrity;
$canManageCarriers = $can('energia_comercializadoras.gestionar');
$hasRecoveryAudit = energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status');
$hasManagerSplit = energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'gerente_scope')
    && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_venta_propia')
    && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_equipo');
$hasIntegrityReview = energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'integrity_review_notes');
$hdrStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
$hdrStmt->execute([$id]);
$liq = $hdrStmt->fetch(PDO::FETCH_ASSOC);
if (!$liq) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">Liquidacion no encontrada.</p></div>';
    return;
}
$integrityReviewerName = '';
if ($hasIntegrityReview && (int) ($liq['integrity_reviewed_by'] ?? 0) > 0) {
    try {
        $reviewerStmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
        $reviewerStmt->execute([(int) ($liq['integrity_reviewed_by'] ?? 0)]);
        $integrityReviewerName = trim((string) ($reviewerStmt->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        $integrityReviewerName = '';
    }
}
$schedule = energia_liquidacion_schedule((string) ($liq['periodo'] ?? ''));
$preflight = energia_liquidacion_preflight($pdo, $id);
$integrityReviews = $hasIntegrityReview ? energia_liquidacion_reviews($pdo, $id, 8) : [];
$executionHistory = energia_liquidacion_executions($pdo, $id, 8);
$issueResolutions = energia_liquidacion_issue_resolutions($pdo, $id);
$itemsStmt = $pdo->prepare("
    SELECT i.*, c.contrato_ref, c.cliente_nombre, c.servicio, c.comision_pagada_comercializadora, c.fecha_pago_comercializadora,
           g.nombre AS gerencia_nombre, co.id AS comercializadora_id, co.nombre AS comercializadora_nombre,
           co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial,
           ou.name AS owner_nombre, du.name AS director_nombre, mu.name AS gerente_nombre
    FROM mod_energia_liquidacion_items i
    INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
    LEFT JOIN mod_energia_gerencias g ON g.id = i.gerencia_id
    LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
    LEFT JOIN users ou ON ou.id = i.owner_user_id
    LEFT JOIN users du ON du.id = i.director_user_id
    LEFT JOIN users mu ON mu.id = i.manager_user_id
    WHERE i.liquidacion_id = ?
    ORDER BY CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END ASC, i.id ASC
");
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$asientosPreview = energia_liquidacion_asientos_preview_rows($items);
$integrity = energia_liquidacion_integrity_snapshot($liq, $items, $asientosPreview);
$detailSnapshot = energia_liquidacion_detail_snapshot($items);
$summary = (array) ($detailSnapshot['summary'] ?? []);
$byOwner = (array) ($detailSnapshot['by_owner'] ?? []);
$byCarrier = (array) ($detailSnapshot['by_carrier'] ?? []);
$managerBuckets = (array) ($detailSnapshot['manager_buckets'] ?? []);
$previousComparisonBase = energia_last_closed_liquidacion_snapshot($pdo, (string) ($liq['periodo'] ?? ''), []);
$previousOwnerSnapshot = [];
$previousCarrierSnapshot = [];
$previousAsientosPreview = [];
$previousOwnerPeriod = '';
$previousOwnerLiquidacionId = 0;
if (!empty($previousComparisonBase['found']) && (int) ($previousComparisonBase['liquidacion_id'] ?? 0) > 0) {
    $previousOwnerLiquidacionId = (int) ($previousComparisonBase['liquidacion_id'] ?? 0);
    $previousOwnerPeriod = (string) ($previousComparisonBase['periodo'] ?? '');
    try {
        $previousItemsStmt = $pdo->prepare("
            SELECT i.*, c.contrato_ref, c.cliente_nombre, c.servicio, c.comision_pagada_comercializadora, c.fecha_pago_comercializadora,
                   g.nombre AS gerencia_nombre, co.id AS comercializadora_id, co.nombre AS comercializadora_nombre,
                   co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial,
                   ou.name AS owner_nombre, du.name AS director_nombre, mu.name AS gerente_nombre
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            LEFT JOIN mod_energia_gerencias g ON g.id = i.gerencia_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            LEFT JOIN users ou ON ou.id = i.owner_user_id
            LEFT JOIN users du ON du.id = i.director_user_id
            LEFT JOIN users mu ON mu.id = i.manager_user_id
            WHERE i.liquidacion_id = ?
            ORDER BY CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END ASC, i.id ASC
        ");
        $previousItemsStmt->execute([$previousOwnerLiquidacionId]);
        $previousItems = $previousItemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $previousDetailSnapshot = energia_liquidacion_detail_snapshot($previousItems);
        $previousOwnerSnapshot = (array) ($previousDetailSnapshot['by_owner'] ?? []);
        $previousCarrierSnapshot = (array) ($previousDetailSnapshot['by_carrier'] ?? []);
        $previousAsientosPreview = energia_liquidacion_asientos_preview_rows($previousItems);
    } catch (Throwable $e) {
        $previousOwnerSnapshot = [];
        $previousCarrierSnapshot = [];
        $previousAsientosPreview = [];
        $previousOwnerPeriod = '';
        $previousOwnerLiquidacionId = 0;
    }
}
$ownerComparisonRows = [];
if ($previousOwnerSnapshot !== [] || $byOwner !== []) {
    $currentOwnerMap = [];
    foreach ($byOwner as $ownerRow) {
        $ownerKey = trim((string) ($ownerRow['owner'] ?? ''));
        if ($ownerKey === '') {
            continue;
        }
        $currentOwnerMap[$ownerKey] = $ownerRow;
    }
    $previousOwnerMap = [];
    foreach ($previousOwnerSnapshot as $ownerRow) {
        $ownerKey = trim((string) ($ownerRow['owner'] ?? ''));
        if ($ownerKey === '') {
            continue;
        }
        $previousOwnerMap[$ownerKey] = $ownerRow;
    }
    $ownerNames = array_values(array_unique(array_merge(array_keys($currentOwnerMap), array_keys($previousOwnerMap))));
    foreach ($ownerNames as $ownerName) {
        $currentOwner = (array) ($currentOwnerMap[$ownerName] ?? []);
        $previousOwner = (array) ($previousOwnerMap[$ownerName] ?? []);
        $ownerComparisonRows[] = [
            'owner' => $ownerName,
            'current_neto' => round((float) ($currentOwner['neto'] ?? 0), 2),
            'previous_neto' => round((float) ($previousOwner['neto'] ?? 0), 2),
            'delta_neto' => round((float) ($currentOwner['neto'] ?? 0) - (float) ($previousOwner['neto'] ?? 0), 2),
            'current_comercial' => round((float) ($currentOwner['comercial'] ?? 0), 2),
            'previous_comercial' => round((float) ($previousOwner['comercial'] ?? 0), 2),
            'delta_comercial' => round((float) ($currentOwner['comercial'] ?? 0) - (float) ($previousOwner['comercial'] ?? 0), 2),
            'current_recoveries' => (int) ($currentOwner['recoveries'] ?? 0),
            'previous_recoveries' => (int) ($previousOwner['recoveries'] ?? 0),
            'delta_recoveries' => (int) ($currentOwner['recoveries'] ?? 0) - (int) ($previousOwner['recoveries'] ?? 0),
            'current_lineas' => (int) ($currentOwner['lineas'] ?? 0),
            'previous_lineas' => (int) ($previousOwner['lineas'] ?? 0),
            'delta_lineas' => (int) ($currentOwner['lineas'] ?? 0) - (int) ($previousOwner['lineas'] ?? 0),
        ];
    }
    usort($ownerComparisonRows, static function (array $a, array $b): int {
        return [abs((float) ($b['delta_comercial'] ?? 0)), abs((float) ($b['delta_neto'] ?? 0)), (float) ($b['current_comercial'] ?? 0)]
            <=> [abs((float) ($a['delta_comercial'] ?? 0)), abs((float) ($a['delta_neto'] ?? 0)), (float) ($a['current_comercial'] ?? 0)];
    });
}
$carrierComparisonRows = [];
if ($previousCarrierSnapshot !== [] || $byCarrier !== []) {
    $currentCarrierMap = [];
    foreach ($byCarrier as $carrierRow) {
        $carrierKey = trim((string) ($carrierRow['nombre'] ?? ''));
        if ($carrierKey === '') {
            continue;
        }
        $currentCarrierMap[$carrierKey] = $carrierRow;
    }
    $previousCarrierMap = [];
    foreach ($previousCarrierSnapshot as $carrierRow) {
        $carrierKey = trim((string) ($carrierRow['nombre'] ?? ''));
        if ($carrierKey === '') {
            continue;
        }
        $previousCarrierMap[$carrierKey] = $carrierRow;
    }
    $carrierNames = array_values(array_unique(array_merge(array_keys($currentCarrierMap), array_keys($previousCarrierMap))));
    foreach ($carrierNames as $carrierName) {
        $currentCarrier = (array) ($currentCarrierMap[$carrierName] ?? []);
        $previousCarrier = (array) ($previousCarrierMap[$carrierName] ?? []);
        $carrierComparisonRows[] = [
            'nombre' => $carrierName,
            'carrier_id' => (int) ($currentCarrier['carrier_id'] ?? ($previousCarrier['carrier_id'] ?? 0)),
            'current_neto' => round((float) ($currentCarrier['neto'] ?? 0), 2),
            'previous_neto' => round((float) ($previousCarrier['neto'] ?? 0), 2),
            'delta_neto' => round((float) ($currentCarrier['neto'] ?? 0) - (float) ($previousCarrier['neto'] ?? 0), 2),
            'current_comercial' => round((float) ($currentCarrier['comercial'] ?? 0), 2),
            'previous_comercial' => round((float) ($previousCarrier['comercial'] ?? 0), 2),
            'delta_comercial' => round((float) ($currentCarrier['comercial'] ?? 0) - (float) ($previousCarrier['comercial'] ?? 0), 2),
            'current_recoveries' => (int) ($currentCarrier['recoveries'] ?? 0),
            'previous_recoveries' => (int) ($previousCarrier['recoveries'] ?? 0),
            'delta_recoveries' => (int) ($currentCarrier['recoveries'] ?? 0) - (int) ($previousCarrier['recoveries'] ?? 0),
            'current_contracts' => (int) ($currentCarrier['contracts_count'] ?? 0),
            'previous_contracts' => (int) ($previousCarrier['contracts_count'] ?? 0),
            'delta_contracts' => (int) ($currentCarrier['contracts_count'] ?? 0) - (int) ($previousCarrier['contracts_count'] ?? 0),
            'current_pending_payments' => (int) ($currentCarrier['pending_payment_count'] ?? 0),
            'previous_pending_payments' => (int) ($previousCarrier['pending_payment_count'] ?? 0),
            'delta_pending_payments' => (int) ($currentCarrier['pending_payment_count'] ?? 0) - (int) ($previousCarrier['pending_payment_count'] ?? 0),
        ];
    }
    usort($carrierComparisonRows, static function (array $a, array $b): int {
        return [abs((float) ($b['delta_neto'] ?? 0)), abs((int) ($b['delta_pending_payments'] ?? 0)), abs((int) ($b['delta_contracts'] ?? 0))]
            <=> [abs((float) ($a['delta_neto'] ?? 0)), abs((int) ($a['delta_pending_payments'] ?? 0)), abs((int) ($a['delta_contracts'] ?? 0))];
    });
}
$accountComparisonRows = [];
if ($previousAsientosPreview !== [] || $asientosPreview !== []) {
    $currentAccountMap = [];
    foreach ((array) ($asientosPreview['by_account'] ?? []) as $accountRow) {
        $accountKey = trim((string) ($accountRow['cuenta'] ?? ''));
        if ($accountKey === '') {
            continue;
        }
        $currentAccountMap[$accountKey] = $accountRow;
    }
    $previousAccountMap = [];
    foreach ((array) ($previousAsientosPreview['by_account'] ?? []) as $accountRow) {
        $accountKey = trim((string) ($accountRow['cuenta'] ?? ''));
        if ($accountKey === '') {
            continue;
        }
        $previousAccountMap[$accountKey] = $accountRow;
    }
    $accountNames = array_values(array_unique(array_merge(array_keys($currentAccountMap), array_keys($previousAccountMap))));
    foreach ($accountNames as $accountName) {
        $currentAccount = (array) ($currentAccountMap[$accountName] ?? []);
        $previousAccount = (array) ($previousAccountMap[$accountName] ?? []);
        $currentDebe = round((float) ($currentAccount['debe'] ?? 0), 2);
        $currentHaber = round((float) ($currentAccount['haber'] ?? 0), 2);
        $previousDebe = round((float) ($previousAccount['debe'] ?? 0), 2);
        $previousHaber = round((float) ($previousAccount['haber'] ?? 0), 2);
        $accountComparisonRows[] = [
            'cuenta' => $accountName,
            'current_debe' => $currentDebe,
            'current_haber' => $currentHaber,
            'current_balance' => round($currentDebe - $currentHaber, 2),
            'previous_debe' => $previousDebe,
            'previous_haber' => $previousHaber,
            'previous_balance' => round($previousDebe - $previousHaber, 2),
            'delta_balance' => round(($currentDebe - $currentHaber) - ($previousDebe - $previousHaber), 2),
            'current_lines' => (int) ($currentAccount['lines'] ?? 0),
            'previous_lines' => (int) ($previousAccount['lines'] ?? 0),
            'delta_lines' => (int) ($currentAccount['lines'] ?? 0) - (int) ($previousAccount['lines'] ?? 0),
        ];
    }
    usort($accountComparisonRows, static function (array $a, array $b): int {
        return [abs((float) ($b['delta_balance'] ?? 0)), abs((int) ($b['delta_lines'] ?? 0)), $b['current_debe'] + $b['current_haber']]
            <=> [abs((float) ($a['delta_balance'] ?? 0)), abs((int) ($a['delta_lines'] ?? 0)), $a['current_debe'] + $a['current_haber']];
    });
}
$historicalDriftCards = [];
 $topOwnerDrift = (array) ($ownerComparisonRows[0] ?? []);
 $topCarrierDrift = (array) ($carrierComparisonRows[0] ?? []);
 $topAccountDrift = (array) ($accountComparisonRows[0] ?? []);
if ($previousOwnerPeriod !== '') {
    if ($ownerComparisonRows !== []) {
        if ($topOwnerDrift !== []) {
            $historicalDriftCards[] = [
                'label' => 'Comercial',
                'title' => (string) ($topOwnerDrift['owner'] ?? 'Sin comercial'),
                'delta' => (float) ($topOwnerDrift['delta_comercial'] ?? 0),
                'detail' => 'Neto ' . number_format((float) ($topOwnerDrift['delta_neto'] ?? 0), 2, ',', '.') . ' € · Recoveries ' . (int) ($topOwnerDrift['delta_recoveries'] ?? 0),
                'url' => $lineUrl(['line_owner' => (string) ($topOwnerDrift['owner'] ?? ''), 'line_page' => 1]),
            ];
        }
    }
    if ($carrierComparisonRows !== []) {
        if ($topCarrierDrift !== []) {
            $historicalDriftCards[] = [
                'label' => 'Carrier',
                'title' => (string) ($topCarrierDrift['nombre'] ?? 'Sin comercializadora'),
                'delta' => (float) ($topCarrierDrift['delta_neto'] ?? 0),
                'detail' => 'Pending carrier ' . ((int) ($topCarrierDrift['delta_pending_payments'] ?? 0) > 0 ? '+' : '') . (int) ($topCarrierDrift['delta_pending_payments'] ?? 0) . ' · Contracts ' . ((int) ($topCarrierDrift['delta_contracts'] ?? 0) > 0 ? '+' : '') . (int) ($topCarrierDrift['delta_contracts'] ?? 0),
                'url' => $lineUrl(['line_carrier' => (string) ($topCarrierDrift['nombre'] ?? ''), 'line_page' => 1]),
            ];
        }
    }
    if ($accountComparisonRows !== []) {
        if ($topAccountDrift !== []) {
            $historicalDriftCards[] = [
                'label' => 'Cuenta',
                'title' => (string) ($topAccountDrift['cuenta'] ?? ''),
                'delta' => (float) ($topAccountDrift['delta_balance'] ?? 0),
                'detail' => 'Líneas ' . ((int) ($topAccountDrift['delta_lines'] ?? 0) > 0 ? '+' : '') . (int) ($topAccountDrift['delta_lines'] ?? 0) . ' · Balance previo ' . number_format((float) ($topAccountDrift['previous_balance'] ?? 0), 2, ',', '.') . ' €',
                'url' => $lineUrl(['account_focus' => (string) ($topAccountDrift['cuenta'] ?? ''), 'line_page' => 1]),
            ];
        }
    }
}
$serviceLabels = energia_service_labels();
$accountFocus = trim((string) ($_GET['account_focus'] ?? ''));
$lineSearch = trim((string) ($_GET['line_search'] ?? ''));
$lineType = strtolower(trim((string) ($_GET['line_type'] ?? '')));
$lineOwner = trim((string) ($_GET['line_owner'] ?? ''));
$lineCarrier = trim((string) ($_GET['line_carrier'] ?? ''));
$lineRecoveryStatus = strtolower(trim((string) ($_GET['line_recovery_status'] ?? '')));
$linePage = max(1, (int) ($_GET['line_page'] ?? 1));
$linePerPage = (int) ($_GET['line_per_page'] ?? 20);
$allowedPerPage = [10, 20, 50, 100];
if (!in_array($linePerPage, $allowedPerPage, true)) {
    $linePerPage = 20;
}
$ownerOptions = array_values(array_map(
    static fn(array $row): string => (string) ($row['owner'] ?? 'Sin comercial'),
    array_values($byOwner)
));
$carrierOptions = array_values(array_map(
    static fn(array $row): string => (string) ($row['nombre'] ?? 'Sin comercializadora'),
    array_values($byCarrier)
));
$recoveryStatusOptions = ['' => 'Todos'];
if ($hasRecoveryAudit) {
    $recoveryStatusOptions += [
        'pendiente' => 'Pendiente',
        'aplicada' => 'Aplicada',
        'condonada' => 'Condonada',
    ];
}
$filteredItems = array_values(array_filter($items, static function (array $item) use ($lineSearch, $lineType, $lineOwner, $lineCarrier, $lineRecoveryStatus, $serviceLabels): bool {
    $itemType = (string) ($item['tipo_linea'] ?? 'comision');
    if ($lineType !== '' && $lineType !== $itemType) {
        return false;
    }
    $itemOwner = trim((string) ($item['owner_nombre'] ?? '')) ?: 'Sin comercial';
    if ($lineOwner !== '' && $lineOwner !== $itemOwner) {
        return false;
    }
    $itemCarrier = trim((string) ($item['comercializadora_nombre'] ?? '')) ?: 'Sin comercializadora';
    if ($lineCarrier !== '' && $lineCarrier !== $itemCarrier) {
        return false;
    }
    if ($lineRecoveryStatus !== '' && $itemType === 'recuperacion') {
        $itemRecoveryStatus = strtolower(trim((string) ($item['recovery_status'] ?? ''))) ?: 'pendiente';
        if ($lineRecoveryStatus !== $itemRecoveryStatus) {
            return false;
        }
    } elseif ($lineRecoveryStatus !== '' && $itemType !== 'recuperacion') {
        return false;
    }
    if ($lineSearch === '') {
        return true;
    }
    $serviceLabel = (string) ($serviceLabels[(string) ($item['servicio'] ?? '')] ?? ucfirst((string) ($item['servicio'] ?? '')));
    $haystack = implode(' ', array_filter([
        (string) ($item['contrato_ref'] ?? ''),
        (string) ($item['cliente_nombre'] ?? ''),
        (string) ($item['owner_nombre'] ?? ''),
        (string) ($item['gerencia_nombre'] ?? ''),
        (string) ($item['comercializadora_nombre'] ?? ''),
        (string) ($item['director_nombre'] ?? ''),
        (string) ($item['gerente_nombre'] ?? ''),
        (string) ($item['motivo_ajuste'] ?? ''),
        (string) ($item['recovery_status'] ?? ''),
        $serviceLabel,
        $itemType,
    ], static fn($value): bool => trim((string) $value) !== ''));

    return stripos($haystack, $lineSearch) !== false;
}));
$lineTotalItems = count($items);
$lineFilteredCount = count($filteredItems);
$lineTotalPages = max(1, (int) ceil($lineFilteredCount / $linePerPage));
if ($linePage > $lineTotalPages) {
    $linePage = $lineTotalPages;
}
$lineOffset = ($linePage - 1) * $linePerPage;
$pagedItems = array_slice($filteredItems, $lineOffset, $linePerPage);
$lineBaseParams = ['view' => 'energia_liquidacion_detalle', 'id' => $id];
if ($lineSearch !== '') {
    $lineBaseParams['line_search'] = $lineSearch;
}
if ($lineType !== '') {
    $lineBaseParams['line_type'] = $lineType;
}
if ($lineOwner !== '') {
    $lineBaseParams['line_owner'] = $lineOwner;
}
if ($lineCarrier !== '') {
    $lineBaseParams['line_carrier'] = $lineCarrier;
}
if ($lineRecoveryStatus !== '') {
    $lineBaseParams['line_recovery_status'] = $lineRecoveryStatus;
}
if ($linePerPage !== 20) {
    $lineBaseParams['line_per_page'] = $linePerPage;
}
if ($linePage > 1) {
    $lineBaseParams['line_page'] = $linePage;
}
if ($accountFocus !== '') {
    $lineBaseParams['account_focus'] = $accountFocus;
}
$lineUrl = static function (array $overrides = []) use ($lineBaseParams): string {
    $params = array_merge($lineBaseParams, $overrides);
    foreach ($params as $key => $value) {
        if ($value === null || $value === '' || ($key === 'line_page' && (int) $value <= 1)) {
            unset($params[$key]);
        }
    }

    return 'router.php?' . http_build_query($params);
};
$lineActionUrl = static function (string $action) use ($lineUrl): string {
    return $lineUrl(['action' => $action]);
};
$previousLineUrl = static function (array $overrides = []) use ($previousOwnerLiquidacionId, $lineSearch, $lineType, $lineOwner, $lineCarrier, $lineRecoveryStatus, $linePerPage, $accountFocus): string {
    if ($previousOwnerLiquidacionId <= 0) {
        return '';
    }
    $params = [
        'view' => 'energia_liquidacion_detalle',
        'id' => $previousOwnerLiquidacionId,
    ];
    if ($lineSearch !== '') {
        $params['line_search'] = $lineSearch;
    }
    if ($lineType !== '') {
        $params['line_type'] = $lineType;
    }
    if ($lineOwner !== '') {
        $params['line_owner'] = $lineOwner;
    }
    if ($lineCarrier !== '') {
        $params['line_carrier'] = $lineCarrier;
    }
    if ($lineRecoveryStatus !== '') {
        $params['line_recovery_status'] = $lineRecoveryStatus;
    }
    if ($linePerPage !== 20) {
        $params['line_per_page'] = $linePerPage;
    }
    if ($accountFocus !== '') {
        $params['account_focus'] = $accountFocus;
    }
    $params = array_merge($params, $overrides);
    foreach ($params as $key => $value) {
        if ($value === null || $value === '' || ($key === 'line_page' && (int) $value <= 1)) {
            unset($params[$key]);
        }
    }
    return 'router.php?' . http_build_query($params);
};
$toolbarEsc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$typeOptions = [
    '' => 'Todos',
    'comision' => 'Comisiones',
    'recuperacion' => 'Recoveries',
];
$lineTypeOptionsHtml = '';
foreach ($typeOptions as $typeValue => $typeLabel) {
    $lineTypeOptionsHtml .= '<option value="' . $toolbarEsc($typeValue) . '"' . ($lineType === $typeValue ? ' selected' : '') . '>' . $toolbarEsc($typeLabel) . '</option>';
}
$lineOwnerOptionsHtml = '<option value="">Todos los comerciales</option>';
foreach ($ownerOptions as $ownerOption) {
    $lineOwnerOptionsHtml .= '<option value="' . $toolbarEsc($ownerOption) . '"' . ($lineOwner === $ownerOption ? ' selected' : '') . '>' . $toolbarEsc($ownerOption) . '</option>';
}
$lineCarrierOptionsHtml = '<option value="">Todas las carriers</option>';
foreach ($carrierOptions as $carrierOption) {
    $lineCarrierOptionsHtml .= '<option value="' . $toolbarEsc($carrierOption) . '"' . ($lineCarrier === $carrierOption ? ' selected' : '') . '>' . $toolbarEsc($carrierOption) . '</option>';
}
$lineRecoveryStatusOptionsHtml = '';
foreach ($recoveryStatusOptions as $statusValue => $statusLabel) {
    $lineRecoveryStatusOptionsHtml .= '<option value="' . $toolbarEsc($statusValue) . '"' . ($lineRecoveryStatus === $statusValue ? ' selected' : '') . '>' . $toolbarEsc($statusLabel) . '</option>';
}
$tableToolbarContentHtml = '
  <form hx-get="' . $toolbarEsc($lineUrl(['line_page' => 1])) . '" hx-target="#main-content" class="flex flex-wrap items-center justify-end gap-2">
    <input type="text" name="line_search" value="' . $toolbarEsc($lineSearch) . '" placeholder="Buscar contrato, cliente, comercial..." class="' . $toolbarEsc(ui_field_classes('text', 'md', 'auto')) . ' w-72 max-w-full">
    <select name="line_type" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      ' . $lineTypeOptionsHtml . '
    </select>
    <select name="line_owner" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      ' . $lineOwnerOptionsHtml . '
    </select>
    <select name="line_carrier" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      ' . $lineCarrierOptionsHtml . '
    </select>
    <select name="line_recovery_status" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      ' . $lineRecoveryStatusOptionsHtml . '
    </select>
    <select name="line_per_page" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      <option value="10"' . ($linePerPage === 10 ? ' selected' : '') . '>10 / página</option>
      <option value="20"' . ($linePerPage === 20 ? ' selected' : '') . '>20 / página</option>
      <option value="50"' . ($linePerPage === 50 ? ' selected' : '') . '>50 / página</option>
      <option value="100"' . ($linePerPage === 100 ? ' selected' : '') . '>100 / página</option>
    </select>
    <button class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">Aplicar</button>
    <button type="button" hx-get="' . $toolbarEsc($lineUrl(['line_search' => null, 'line_type' => null, 'line_owner' => null, 'line_carrier' => null, 'line_recovery_status' => null, 'line_per_page' => 20, 'line_page' => 1])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">Restablecer vista</button>
  </form>';
$tableToolbarClass = 'px-4 pt-3';
$lineNavParts = [];
if ($lineTotalPages > 1) {
    if ($linePage > 1) {
        $lineNavParts[] = '<button type="button" hx-get="' . $toolbarEsc($lineUrl(['line_page' => $linePage - 1])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">Anterior</button>';
    }
    $pageStart = max(1, $linePage - 2);
    $pageEnd = min($lineTotalPages, $linePage + 2);
    if ($pageStart > 1) {
        $lineNavParts[] = '<button type="button" hx-get="' . $toolbarEsc($lineUrl(['line_page' => 1])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">1</button>';
        if ($pageStart > 2) {
            $lineNavParts[] = '<span class="px-2 label-mono text-[10px] text-secondary">...</span>';
        }
    }
    for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++) {
        $lineNavParts[] = '<button type="button" aria-current="' . ($pageNumber === $linePage ? 'page' : 'false') . '" hx-get="' . $toolbarEsc($lineUrl(['line_page' => $pageNumber])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_selectable_classes('chip')) . ' rounded-md border px-3 py-2 label-mono text-[10px]">' . $pageNumber . '</button>';
    }
    if ($pageEnd < $lineTotalPages) {
        if ($pageEnd < ($lineTotalPages - 1)) {
            $lineNavParts[] = '<span class="px-2 label-mono text-[10px] text-secondary">...</span>';
        }
        $lineNavParts[] = '<button type="button" hx-get="' . $toolbarEsc($lineUrl(['line_page' => $lineTotalPages])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">' . $lineTotalPages . '</button>';
    }
    if ($linePage < $lineTotalPages) {
        $lineNavParts[] = '<button type="button" hx-get="' . $toolbarEsc($lineUrl(['line_page' => $linePage + 1])) . '" hx-target="#main-content" class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">Siguiente</button>';
    }
}
$lineFrom = $lineFilteredCount > 0 ? ($lineOffset + 1) : 0;
$lineTo = $lineFilteredCount > 0 ? min($lineOffset + $linePerPage, $lineFilteredCount) : 0;
$tableFooterSummary = $lineFilteredCount === $lineTotalItems
    ? 'Mostrando ' . $lineFrom . '-' . $lineTo . ' de ' . $lineTotalItems . ' líneas'
    : 'Mostrando ' . $lineFrom . '-' . $lineTo . ' de ' . $lineFilteredCount . ' líneas filtradas (' . $lineTotalItems . ' totales)';
$tableFooterPerPageControl = '
  <form hx-get="' . $toolbarEsc($lineUrl(['line_page' => 1])) . '" hx-target="#main-content" class="flex items-center gap-2">
    <input type="hidden" name="line_search" value="' . $toolbarEsc($lineSearch) . '">
    <input type="hidden" name="line_type" value="' . $toolbarEsc($lineType) . '">
    <input type="hidden" name="line_owner" value="' . $toolbarEsc($lineOwner) . '">
    <input type="hidden" name="line_carrier" value="' . $toolbarEsc($lineCarrier) . '">
    <input type="hidden" name="line_recovery_status" value="' . $toolbarEsc($lineRecoveryStatus) . '">
    <select name="line_per_page" data-core-select class="' . $toolbarEsc(ui_field_classes('select', 'md', 'auto')) . '">
      <option value="10"' . ($linePerPage === 10 ? ' selected' : '') . '>10</option>
      <option value="20"' . ($linePerPage === 20 ? ' selected' : '') . '>20</option>
      <option value="50"' . ($linePerPage === 50 ? ' selected' : '') . '>50</option>
      <option value="100"' . ($linePerPage === 100 ? ' selected' : '') . '>100</option>
    </select>
    <button class="' . $toolbarEsc(ui_button_classes('secondary', 'md')) . '">OK</button>
  </form>';
$tableFooterNav = implode('', $lineNavParts);
$accountPreviewRows = (array) ($asientosPreview['rows'] ?? []);
if ($accountFocus !== '') {
    $accountPreviewRows = array_values(array_filter($accountPreviewRows, static function (array $row) use ($accountFocus): bool {
        return (string) ($row['cuenta'] ?? '') === $accountFocus;
    }));
}
$accountPreviewByAccount = array_values(array_filter((array) ($asientosPreview['by_account'] ?? []), static function (array $row) use ($accountFocus): bool {
    return $accountFocus === '' || (string) ($row['cuenta'] ?? '') === $accountFocus;
}));
$imbalancedAccounts = array_values(array_filter((array) ($asientosPreview['by_account'] ?? []), static function (array $row): bool {
    return abs((float) (($row['debe'] ?? 0) - ($row['haber'] ?? 0))) > 0.009;
}));
$pendingRecoveryItems = array_values(array_filter($items, static function (array $item): bool {
    return (string) ($item['tipo_linea'] ?? 'comision') === 'recuperacion'
        && (trim((string) ($item['recovery_status'] ?? '')) === '' || trim((string) ($item['recovery_status'] ?? '')) === 'pendiente');
}));
$pendingCarrierContracts = [];
foreach ($items as $item) {
    if ((int) ($item['comision_pagada_comercializadora'] ?? 0) === 1) {
        continue;
    }
    $contractId = (int) ($item['contrato_id'] ?? 0);
    if ($contractId <= 0 || isset($pendingCarrierContracts[$contractId])) {
        continue;
    }
    $pendingCarrierContracts[$contractId] = [
        'contrato_id' => $contractId,
        'contrato_ref' => (string) ($item['contrato_ref'] ?? ''),
        'cliente_nombre' => (string) ($item['cliente_nombre'] ?? ''),
        'comercializadora_nombre' => trim((string) ($item['comercializadora_nombre'] ?? '')) ?: 'Sin comercializadora',
    ];
}
$renderIssueActionContext = static function (string $issueCode) use ($byCarrier, $pendingCarrierContracts, $pendingRecoveryItems, $canManageCarriers, $imbalancedAccounts, $lineUrl, $accountFocus, $previousLineUrl, $previousOwnerPeriod, $topOwnerDrift, $topCarrierDrift, $topAccountDrift): string {
    ob_start();
    if ($issueCode === 'missing_account_assignments') {
        $carrierRows = array_values(array_filter((array) $byCarrier, static function (array $row): bool {
            return (int) ($row['missing_accounts_count'] ?? 0) > 0;
        }));
        if ($carrierRows !== []) {
            ?>
            <div class="mt-3 space-y-2">
              <p class="label-mono text-[9px] text-secondary">Carriers con cuentas pendientes</p>
              <?php foreach (array_slice($carrierRows, 0, 4) as $carrierRow): ?>
                <article class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2">
                  <p class="text-xs font-semibold text-primary"><?php echo s((string) ($carrierRow['nombre'] ?? 'Sin comercializadora')); ?></p>
                  <p class="text-[11px] text-secondary mt-1">Faltan: <?php echo s((string) ($carrierRow['missing_accounts_list'] ?? '')); ?></p>
                  <?php if ($canManageCarriers && (int) ($carrierRow['carrier_id'] ?? 0) > 0): ?>
                    <button type="button" hx-get="router.php?view=energia_comercializadoras&focus_id=<?php echo (int) ($carrierRow['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> mt-2">Abrir carrier</button>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
              <?php if ($canManageCarriers): ?>
                <button type="button" hx-get="router.php?view=energia_comercializadoras" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir comercializadoras</button>
              <?php endif; ?>
              <?php if ($previousOwnerPeriod !== '' && $topCarrierDrift !== []): ?>
                <article class="rounded-md border border-sky-500/20 bg-sky-500/5 px-3 py-2">
                  <p class="label-mono text-[9px] text-sky-700">Pista histórica · <?php echo s($previousOwnerPeriod); ?></p>
                  <p class="text-[11px] text-secondary mt-1"><?php echo s((string) ($topCarrierDrift['nombre'] ?? 'Sin comercializadora')); ?> concentra el mayor cambio neto frente al cierre anterior.</p>
                  <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($topCarrierDrift['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                    <?php if ($previousLineUrl(['line_carrier' => (string) ($topCarrierDrift['nombre'] ?? ''), 'line_page' => 1]) !== ''): ?>
                      <button type="button" hx-get="<?php echo s($previousLineUrl(['line_carrier' => (string) ($topCarrierDrift['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir anterior</button>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endif; ?>
            </div>
            <?php
        }
    } elseif ($issueCode === 'pending_carrier_payments') {
        if ($pendingCarrierContracts !== []) {
            ?>
            <div class="mt-3 space-y-2">
              <p class="label-mono text-[9px] text-secondary">Contratos pendientes de pago</p>
              <?php foreach (array_slice(array_values($pendingCarrierContracts), 0, 4) as $contractRow): ?>
                <article class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2">
                  <p class="text-xs font-semibold text-primary"><?php echo s((string) ($contractRow['contrato_ref'] ?? 'Contrato')); ?> · <?php echo s((string) ($contractRow['cliente_nombre'] ?? '')); ?></p>
                  <p class="text-[11px] text-secondary mt-1"><?php echo s((string) ($contractRow['comercializadora_nombre'] ?? 'Sin comercializadora')); ?></p>
                  <button type="button" hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($contractRow['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> mt-2">Abrir contrato</button>
                </article>
              <?php endforeach; ?>
              <?php
              $carrierRows = array_values(array_filter((array) $byCarrier, static function (array $row): bool {
                  return (int) ($row['pending_payment_count'] ?? 0) > 0 && (int) ($row['carrier_id'] ?? 0) > 0;
              }));
              ?>
              <?php if ($carrierRows !== []): ?>
                <div class="flex flex-wrap gap-2">
                  <?php foreach (array_slice($carrierRows, 0, 3) as $carrierRow): ?>
                    <button type="button" hx-get="router.php?view=energia_contratos&modo=lista&carrier_payment_pending=1&carrier_id=<?php echo (int) ($carrierRow['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Pendientes <?php echo s((string) ($carrierRow['nombre'] ?? 'Carrier')); ?></button>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if ($previousOwnerPeriod !== '' && $topCarrierDrift !== []): ?>
                <article class="rounded-md border border-sky-500/20 bg-sky-500/5 px-3 py-2">
                  <p class="label-mono text-[9px] text-sky-700">Pista histórica · <?php echo s($previousOwnerPeriod); ?></p>
                  <p class="text-[11px] text-secondary mt-1"><?php echo s((string) ($topCarrierDrift['nombre'] ?? 'Sin comercializadora')); ?> empeora más el pendiente carrier frente al cierre anterior.</p>
                  <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($topCarrierDrift['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                    <?php if ((int) ($topCarrierDrift['carrier_id'] ?? 0) > 0): ?>
                      <button type="button" hx-get="router.php?view=energia_contratos&modo=lista&carrier_payment_pending=1&carrier_id=<?php echo (int) ($topCarrierDrift['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Pendientes carrier</button>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endif; ?>
            </div>
            <?php
        }
    } elseif ($issueCode === 'recoveries_pending') {
        if ($pendingRecoveryItems !== []) {
            ?>
            <div class="mt-3 space-y-2">
              <p class="label-mono text-[9px] text-secondary">Recoveries pendientes</p>
              <?php foreach (array_slice($pendingRecoveryItems, 0, 4) as $recoveryRow): ?>
                <article class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2">
                  <p class="text-xs font-semibold text-primary"><?php echo s((string) ($recoveryRow['contrato_ref'] ?? 'Contrato')); ?> · <?php echo s((string) ($recoveryRow['cliente_nombre'] ?? '')); ?></p>
                  <p class="text-[11px] text-secondary mt-1"><?php echo s(trim((string) ($recoveryRow['motivo_ajuste'] ?? '')) !== '' ? (string) ($recoveryRow['motivo_ajuste'] ?? '') : 'Recovery pendiente'); ?></p>
                  <button type="button" hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($recoveryRow['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> mt-2">Abrir contrato</button>
                </article>
              <?php endforeach; ?>
              <?php if ($previousOwnerPeriod !== '' && $topOwnerDrift !== []): ?>
                <article class="rounded-md border border-sky-500/20 bg-sky-500/5 px-3 py-2">
                  <p class="label-mono text-[9px] text-sky-700">Pista histórica · <?php echo s($previousOwnerPeriod); ?></p>
                  <p class="text-[11px] text-secondary mt-1"><?php echo s((string) ($topOwnerDrift['owner'] ?? 'Sin comercial')); ?> es quien más aumenta recoveries frente al cierre anterior.</p>
                  <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => (string) ($topOwnerDrift['owner'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Recoveries actual</button>
                    <?php if ($previousLineUrl(['line_owner' => (string) ($topOwnerDrift['owner'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1]) !== ''): ?>
                      <button type="button" hx-get="<?php echo s($previousLineUrl(['line_owner' => (string) ($topOwnerDrift['owner'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Recoveries anterior</button>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endif; ?>
            </div>
            <?php
        }
    } elseif ($issueCode === 'asiento_difference') {
        if ($imbalancedAccounts !== []) {
            ?>
            <div class="mt-3 space-y-2">
              <p class="label-mono text-[9px] text-secondary">Cuentas desbalanceadas</p>
              <?php foreach (array_slice($imbalancedAccounts, 0, 5) as $accountRow): ?>
                <article class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2">
                  <p class="text-xs font-semibold text-primary">Cuenta <?php echo s((string) ($accountRow['cuenta'] ?? '')); ?></p>
                  <p class="text-[11px] text-secondary mt-1">Debe <?php echo number_format((float) ($accountRow['debe'] ?? 0), 2, ',', '.'); ?> € · Haber <?php echo number_format((float) ($accountRow['haber'] ?? 0), 2, ',', '.'); ?> €</p>
                  <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => (string) ($accountRow['cuenta'] ?? '')])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> mt-2"><?php echo $accountFocus === (string) ($accountRow['cuenta'] ?? '') ? 'Cuenta enfocada' : 'Enfocar cuenta'; ?></button>
                </article>
              <?php endforeach; ?>
              <?php if ($accountFocus !== ''): ?>
                <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => null])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Quitar foco contable</button>
              <?php endif; ?>
              <?php if ($previousOwnerPeriod !== '' && $topAccountDrift !== []): ?>
                <article class="rounded-md border border-sky-500/20 bg-sky-500/5 px-3 py-2">
                  <p class="label-mono text-[9px] text-sky-700">Pista histórica · <?php echo s($previousOwnerPeriod); ?></p>
                  <p class="text-[11px] text-secondary mt-1">La cuenta <?php echo s((string) ($topAccountDrift['cuenta'] ?? '')); ?> es la que más cambia su balance frente al cierre anterior.</p>
                  <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => (string) ($topAccountDrift['cuenta'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                    <?php if ($previousLineUrl(['account_focus' => (string) ($topAccountDrift['cuenta'] ?? ''), 'line_page' => 1]) !== ''): ?>
                      <button type="button" hx-get="<?php echo s($previousLineUrl(['account_focus' => (string) ($topAccountDrift['cuenta'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir anterior</button>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endif; ?>
            </div>
            <?php
        }
    }
    return (string) ob_get_clean();
};
$issueHistoryContext = static function (string $issueCode) use ($byCarrier, $pendingRecoveryItems, $canManageCarriers, $imbalancedAccounts, $lineUrl, $previousLineUrl, $topOwnerDrift, $topCarrierDrift, $topAccountDrift): array {
    return energia_liquidacion_issue_history_context($issueCode, [
        'by_carrier' => $byCarrier,
        'pending_recovery_items' => $pendingRecoveryItems,
        'can_manage_carriers' => $canManageCarriers,
        'imbalanced_accounts' => $imbalancedAccounts,
        'top_owner_drift' => $topOwnerDrift,
        'top_carrier_drift' => $topCarrierDrift,
        'top_account_drift' => $topAccountDrift,
        'current_url_builder' => $lineUrl,
        'previous_url_builder' => $previousLineUrl,
    ]);
};
$resolveIssueContextFromSemanticFocus = static function (string $focusType, string $focusValue, string $focusAux = '', bool $usePrevious = false) use ($lineUrl, $previousLineUrl): array {
    return energia_liquidacion_issue_context_from_focus($focusType, $focusValue, $focusAux, $usePrevious, $lineUrl, $previousLineUrl);
};
$renderIssueResolutionAggregateItems = static function (array $items, int $limit = 4) use ($issueHistoryContext): string {
    $items = array_values($items);
    if ($items === []) {
        return '';
    }
    ob_start();
    ?>
    <div class="mt-2 space-y-2">
      <?php foreach (array_slice($items, 0, max(1, $limit)) as $resolutionItem): ?>
        <?php
        $itemStatus = strtolower(trim((string) ($resolutionItem['status'] ?? 'pendiente'))) ?: 'pendiente';
        $itemStatusTone = $itemStatus === 'resuelta'
            ? 'success'
            : ($itemStatus === 'asumida' ? 'warning' : 'neutral');
        $itemLabel = trim((string) ($resolutionItem['issue_label'] ?? '')) !== ''
            ? (string) ($resolutionItem['issue_label'] ?? '')
            : (string) ($resolutionItem['issue_code'] ?? 'Incidencia');
        $itemContext = [
            'url' => trim((string) (($resolutionItem['current_context'] ?? [])['url'] ?? '')),
            'label' => trim((string) (($resolutionItem['current_context'] ?? [])['label'] ?? '')),
            'previous_url' => trim((string) (($resolutionItem['previous_context'] ?? [])['url'] ?? '')),
            'previous_label' => trim((string) (($resolutionItem['previous_context'] ?? [])['label'] ?? '')),
        ];
        if ($itemContext['url'] === '' && trim((string) ($resolutionItem['issue_code'] ?? '')) !== '') {
            $itemContext = (array) $issueHistoryContext((string) ($resolutionItem['issue_code'] ?? ''));
        }
        ?>
        <div class="flex flex-wrap items-center gap-2">
          <span class="inline-flex items-center gap-1 rounded-full border px-2 py-1 text-[10px] <?php echo s(ui_badge_skin_classes($itemStatusTone, 'soft')); ?>">
            <span><?php echo s($itemLabel); ?></span>
            <span class="label-mono"><?php echo s(ucfirst($itemStatus)); ?></span>
          </span>
          <?php if (trim((string) ($itemContext['url'] ?? '')) !== ''): ?>
            <button type="button" hx-get="<?php echo s((string) ($itemContext['url'] ?? '')); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo s(trim((string) ($itemContext['label'] ?? '')) !== '' ? (string) ($itemContext['label'] ?? '') : 'Abrir contexto'); ?></button>
          <?php endif; ?>
          <?php if (trim((string) ($itemContext['previous_url'] ?? '')) !== ''): ?>
            <button type="button" hx-get="<?php echo s((string) ($itemContext['previous_url'] ?? '')); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo s(trim((string) ($itemContext['previous_label'] ?? '')) !== '' ? (string) ($itemContext['previous_label'] ?? '') : 'Abrir anterior'); ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
};
$renderIssueResolution = static function (string $issueCode, string $issueScope, string $issueLabel) use ($issueResolutions, $canReviewIntegrity, $lineActionUrl, $id, $issueHistoryContext): string {
    $resolution = (array) ($issueResolutions[$issueCode] ?? []);
    $status = strtolower(trim((string) ($resolution['status'] ?? 'pendiente'))) ?: 'pendiente';
    $notes = trim((string) ($resolution['notes'] ?? ''));
    $resolvedByName = trim((string) ($resolution['resolved_by_name'] ?? ''));
    $resolvedAt = trim((string) ($resolution['resolved_at'] ?? ''));
    $statusLabel = $status === 'resuelta' ? 'Resuelta' : ($status === 'asumida' ? 'Asumida' : 'Pendiente');
    $statusClass = $status === 'resuelta' ? 'text-emerald-700' : ($status === 'asumida' ? 'text-sky-700' : 'text-amber-700');
    $historyContext = $issueHistoryContext($issueCode);
    ob_start();
    ?>
    <div class="mt-3 rounded-md border border-secondary/10 bg-surface px-3 py-2">
      <div class="flex items-start justify-between gap-3">
        <div>
          <p class="label-mono text-[9px] <?php echo s($statusClass); ?>"><?php echo s($statusLabel); ?></p>
          <?php if ($resolvedAt !== ''): ?>
            <p class="text-[11px] text-secondary mt-1"><?php echo s(energia_format_datetime($resolvedAt)); ?><?php if ($resolvedByName !== ''): ?> · <?php echo s($resolvedByName); ?><?php endif; ?></p>
          <?php endif; ?>
          <?php if ($notes !== ''): ?><p class="text-[11px] text-secondary mt-1 whitespace-pre-line"><?php echo s($notes); ?></p><?php endif; ?>
        </div>
      </div>
      <?php if ($canReviewIntegrity): ?>
        <form hx-post="<?php echo s($lineActionUrl('save_liquidacion_issue_resolution')); ?>" hx-target="#main-content" class="mt-3 space-y-2">
          <input type="hidden" name="liquidacion_id" value="<?php echo (int) $id; ?>">
          <input type="hidden" name="issue_code" value="<?php echo s($issueCode); ?>">
          <input type="hidden" name="issue_scope" value="<?php echo s($issueScope); ?>">
          <input type="hidden" name="issue_label" value="<?php echo s($issueLabel); ?>">
          <input type="hidden" name="resolution_context_url" value="<?php echo s((string) ($historyContext['url'] ?? '')); ?>">
          <input type="hidden" name="resolution_context_label" value="<?php echo s((string) ($historyContext['label'] ?? '')); ?>">
          <input type="hidden" name="resolution_context_focus_type" value="<?php echo s((string) ($historyContext['focus_type'] ?? '')); ?>">
          <input type="hidden" name="resolution_context_focus_value" value="<?php echo s((string) ($historyContext['focus_value'] ?? '')); ?>">
          <input type="hidden" name="resolution_context_focus_aux" value="<?php echo s((string) ($historyContext['focus_aux'] ?? '')); ?>">
          <input type="hidden" name="resolution_previous_context_url" value="<?php echo s((string) ($historyContext['previous_url'] ?? '')); ?>">
          <input type="hidden" name="resolution_previous_context_label" value="<?php echo s((string) ($historyContext['previous_label'] ?? '')); ?>">
          <input type="hidden" name="resolution_previous_context_focus_type" value="<?php echo s((string) ($historyContext['previous_focus_type'] ?? '')); ?>">
          <input type="hidden" name="resolution_previous_context_focus_value" value="<?php echo s((string) ($historyContext['previous_focus_value'] ?? '')); ?>">
          <input type="hidden" name="resolution_previous_context_focus_aux" value="<?php echo s((string) ($historyContext['previous_focus_aux'] ?? '')); ?>">
          <select name="resolution_status" data-core-select class="<?php echo s(ui_field_classes('select', 'node')); ?>">
            <option value="pendiente" <?php echo $status === 'pendiente' ? 'selected' : ''; ?>>Pendiente</option>
            <option value="resuelta" <?php echo $status === 'resuelta' ? 'selected' : ''; ?>>Resuelta</option>
            <option value="asumida" <?php echo $status === 'asumida' ? 'selected' : ''; ?>>Asumida</option>
          </select>
          <textarea name="resolution_notes" rows="2" class="<?php echo s(ui_field_classes('textarea', 'node')); ?>" placeholder="Qué se ha hecho o por qué se asume la incidencia."><?php echo s($notes); ?></textarea>
          <button class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Guardar resolución</button>
        </form>
      <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
};
?>
<div id="energia-liquidacion-detalle" class="space-y-5" data-core-select-engine="native">
  <?php if ($actionOk === true): ?><div data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="soft" role="status" aria-live="polite" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
  <?php if ($actionError): ?><div data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="soft" role="alert" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

  <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
      <?php if ($canReopen && in_array((string) ($liq['estado'] ?? 'borrador'), ['cerrada', 'aprobada'], true)): ?>
        <form hx-post="<?php echo s($lineActionUrl('reopen_liquidacion')); ?>" hx-target="#main-content" class="inline">
          <input type="hidden" name="liquidacion_id" value="<?php echo (int) $id; ?>">
          <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Reabrir</button>
        </form>
      <?php endif; ?>
      <?php if ($canRecalculate && in_array((string) ($liq['estado'] ?? 'borrador'), ['cerrada', 'aprobada', 'pagada'], true)): ?>
        <form hx-post="<?php echo s($lineActionUrl('recalculate_liquidacion')); ?>" hx-target="#main-content" class="inline">
          <input type="hidden" name="liquidacion_id" value="<?php echo (int) $id; ?>">
          <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Recalcular</button>
        </form>
      <?php endif; ?>
      <?php if ($canExport): ?>
        <form hx-post="<?php echo s($lineActionUrl('export_liquidacion_resumen_xls')); ?>" hx-target="#main-content" class="inline">
          <input type="hidden" name="liquidacion_id" value="<?php echo (int) $id; ?>">
          <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Exportar resumen</button>
        </form>
      <?php endif; ?>
      <button type="button" hx-get="router.php?view=energia_liquidaciones" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Volver</button>
    </div>
  <?php
  $moduleHeroActionsHtml = trim((string) ob_get_clean());
  $moduleHeroKey = 'energy';
  $moduleHeroTitle = 'Energía · Liquidación ' . (string) ($liq['periodo'] ?? '');
  $moduleHeroDescription = 'Estado ' . (string) ($liq['estado'] ?? 'borrador')
      . ' · bruto ' . number_format((float) ($liq['total_bruto'] ?? 0), 2, ',', '.') . ' €';
  if (($schedule['payout_label'] ?? '') !== '') {
      $moduleHeroDescription .= ' · corte ' . (string) ($schedule['cutoff_label'] ?? '')
          . ' · pago previsto ' . (string) ($schedule['payout_label'] ?? '');
  }
  include __DIR__ . '/../../../views/partials/module_hero.php';
  ?>

  <div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-6 gap-3">
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Comisiones</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($summary['comision']['count'] ?? 0); ?></p><p class="text-sm text-secondary"><?php echo number_format((float) ($summary['comision']['bruto'] ?? 0), 2, ',', '.'); ?> €</p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Recuperaciones</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($summary['recuperacion']['count'] ?? 0); ?></p><p class="text-sm text-secondary"><?php echo number_format((float) ($summary['recuperacion']['bruto'] ?? 0), 2, ',', '.'); ?> €</p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Directores</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) ($liq['total_directores'] ?? 0), 2, ',', '.'); ?> €</p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Gerentes</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) ($liq['total_gerentes'] ?? 0), 2, ',', '.'); ?> €</p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Gerente venta propia</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) ($liq['total_venta_propia_gerente'] ?? 0), 2, ',', '.'); ?> €</p><p class="text-sm text-secondary"><?php echo (int) ($managerBuckets['venta_propia']['count'] ?? 0); ?> lineas</p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Gerente equipo</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) ($liq['total_equipo_gerente'] ?? 0), 2, ',', '.'); ?> €</p><p class="text-sm text-secondary"><?php echo (int) ($managerBuckets['equipo']['count'] ?? 0); ?> lineas</p></div>
  </div>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3">
      <div>
        <p class="label-mono text-[10px] text-secondary mb-1">Preflight</p>
        <h3 class="font-display font-bold text-primary"><?php echo !empty($preflight['ok']) ? 'Cierre permitido' : 'Bloqueo operativo'; ?></h3>
        <p class="text-sm text-secondary mt-1">Versión lógica <?php echo s((string) ($preflight['metadata']['logic_version'] ?? '-')); ?> · firma <?php echo s((string) ($preflight['metadata']['dataset_signature'] ?? '-')); ?></p>
        <?php if ($historicalDriftCards !== [] && $previousOwnerPeriod !== ''): ?>
          <p class="label-mono text-[10px] text-secondary mt-2">Desvíos guiados vs <?php echo s($previousOwnerPeriod); ?></p>
        <?php endif; ?>
      </div>
      <div class="flex gap-2 flex-wrap">
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo (int) ($preflight['counts']['lineas'] ?? 0); ?> lineas</span>
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes(!empty($preflight['ok']) ? 'success' : 'warning', 'soft')); ?>"><?php echo (int) ($preflight['counts']['comerciales_sin_cobertura'] ?? 0); ?> sin cobertura</span>
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes((int) ($preflight['counts']['integridad_bloqueos'] ?? 0) > 0 ? 'warning' : 'neutral', 'soft')); ?>"><?php echo (int) ($preflight['counts']['integridad_bloqueos'] ?? 0); ?> bloqueos econ.</span>
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo (int) ($preflight['counts']['integridad_avisos'] ?? 0); ?> avisos integ.</span>
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo (int) ($preflight['counts']['contratos_sin_gerencia'] ?? 0); ?> sin gerencia</span>
        <span class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo (int) ($preflight['counts']['contratos_sin_comercial'] ?? 0); ?> sin comercial</span>
      </div>
    </div>
    <?php if ($historicalDriftCards !== []): ?>
      <div class="grid grid-cols-1 xl:grid-cols-3 gap-3 mt-4">
        <?php foreach ($historicalDriftCards as $driftCard): ?>
          <?php $driftClass = abs((float) ($driftCard['delta'] ?? 0)) <= 0.009 ? 'text-secondary' : ((float) ($driftCard['delta'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700'); ?>
          <article class="rounded-md border border-secondary/10 bg-neutral/20 p-3">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($driftCard['label'] ?? 'Desvío')); ?></p>
                <p class="text-sm font-semibold text-primary mt-1"><?php echo s((string) ($driftCard['title'] ?? '')); ?></p>
              </div>
              <p class="text-sm font-semibold <?php echo s($driftClass); ?>"><?php echo ((float) ($driftCard['delta'] ?? 0) > 0 ? '+' : '') . number_format((float) ($driftCard['delta'] ?? 0), 2, ',', '.'); ?><?php echo (string) ($driftCard['label'] ?? '') === 'Cuenta' ? ' €' : ' €'; ?></p>
            </div>
            <p class="text-xs text-secondary mt-2"><?php echo s((string) ($driftCard['detail'] ?? '')); ?></p>
            <?php if (trim((string) ($driftCard['url'] ?? '')) !== ''): ?>
              <button type="button" hx-get="<?php echo s((string) ($driftCard['url'] ?? '')); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> mt-3">Abrir contexto</button>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mt-4">
      <div class="rounded-lg border border-secondary/10 bg-neutral/20 p-3">
        <p class="label-mono text-[10px] text-secondary mb-2">Bloqueos</p>
        <?php if (!empty($preflight['blocking']['comerciales_sin_cobertura']) || !empty($preflight['blocking']['integridad_economica'])): ?>
          <div class="space-y-2">
            <?php foreach (array_slice(array_values((array) $preflight['blocking']['comerciales_sin_cobertura']), 0, 8) as $row): ?>
              <article class="rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2">
                <p class="text-sm font-semibold text-primary"><?php echo s((string) ($row['contrato_ref'] ?? 'Contrato')); ?> · <?php echo s((string) ($row['cliente_nombre'] ?? '')); ?></p>
                <p class="text-xs text-secondary"><?php echo s(trim((string) ($row['gerencia_nombre'] ?? '')) !== '' ? (string) ($row['gerencia_nombre'] ?? '') : 'Sin gerencia'); ?> · owner <?php echo s(($row['owner_user_id'] ?? null) !== null ? ('#' . (int) $row['owner_user_id']) : 'sin asignar'); ?></p>
              </article>
            <?php endforeach; ?>
            <?php foreach (array_values((array) ($preflight['blocking']['integridad_economica'] ?? [])) as $issue): ?>
              <article class="rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2">
                <p class="text-sm font-semibold text-primary"><?php echo s((string) ($issue['label'] ?? 'Bloqueo economico')); ?></p>
                <p class="text-xs text-secondary">
                  <?php if (array_key_exists('delta', (array) $issue)): ?>
                    Diferencia <?php echo number_format((float) ($issue['delta'] ?? 0), 2, ',', '.'); ?> €
                  <?php else: ?>
                    <?php echo (int) ($issue['count'] ?? 0); ?> incidencias
                  <?php endif; ?>
                </p>
                <?php echo $renderIssueResolution((string) ($issue['code'] ?? ''), 'blocking', (string) ($issue['label'] ?? 'Bloqueo economico')); ?>
                <?php echo $renderIssueActionContext((string) ($issue['code'] ?? '')); ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="text-sm text-secondary">Sin bloqueos de cobertura ni de integridad economica.</p>
        <?php endif; ?>
      </div>
      <div class="rounded-lg border border-secondary/10 bg-neutral/20 p-3">
        <p class="label-mono text-[10px] text-secondary mb-2">Avisos</p>
        <div class="space-y-2 text-sm text-secondary">
          <p>Gerencias sin gerente: <?php echo (int) ($preflight['counts']['gerencias_sin_gerente'] ?? 0); ?></p>
          <p>Gerencias sin director: <?php echo (int) ($preflight['counts']['gerencias_sin_director'] ?? 0); ?></p>
          <p>Contratos sin gerencia: <?php echo (int) ($preflight['counts']['contratos_sin_gerencia'] ?? 0); ?></p>
          <p>Contratos sin comercial: <?php echo (int) ($preflight['counts']['contratos_sin_comercial'] ?? 0); ?></p>
          <div>
            <p>Recoveries pendientes: <?php echo (int) ($preflight['counts']['recoveries_pendientes'] ?? 0); ?></p>
            <?php if ((int) ($preflight['counts']['recoveries_pendientes'] ?? 0) > 0): ?>
              <?php echo $renderIssueResolution('recoveries_pending', 'warning', 'Recoveries pendientes de aplicar o condonar'); ?>
              <?php echo $renderIssueActionContext('recoveries_pending'); ?>
            <?php endif; ?>
          </div>
          <div>
            <p>Pago carrier pendiente: <?php echo (int) ($preflight['counts']['pending_carrier_payments'] ?? 0); ?></p>
            <?php if ((int) ($preflight['counts']['pending_carrier_payments'] ?? 0) > 0): ?>
              <?php echo $renderIssueResolution('pending_carrier_payments', 'warning', 'Contratos pendientes de pago por comercializadora'); ?>
              <?php echo $renderIssueActionContext('pending_carrier_payments'); ?>
            <?php endif; ?>
          </div>
          <p>Asignaciones contables faltantes: <?php echo (int) ($preflight['counts']['missing_account_assignments'] ?? 0); ?></p>
        </div>
      </div>
    </div>
  </section>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <section class="xl:col-span-2 bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <h3 class="font-display font-bold text-primary">Lineas del periodo</h3>
        <span class="label-mono text-[10px] text-secondary"><?php echo (int) $lineFilteredCount; ?> / <?php echo (int) $lineTotalItems; ?> lineas</span>
      </div>
      <?php include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
      <div class="overflow-x-auto">
        <table data-ds-component="table" class="min-w-full">
          <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Contrato</th><th class="px-4 py-3 label-mono text-secondary text-left">Tipo</th><th class="px-4 py-3 label-mono text-secondary text-left">Jerarquía</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th><th class="px-4 py-3 label-mono text-secondary text-left">Gerente</th><th class="px-4 py-3 label-mono text-secondary text-left">Comercial</th><th class="px-4 py-3 label-mono text-secondary text-left">Recuperación</th></tr></thead>
          <tbody>
          <?php foreach ($pagedItems as $item): ?>
            <?php $isRecovery = (string) ($item['tipo_linea'] ?? 'comision') === 'recuperacion'; ?>
            <tr class="border-b border-secondary/10">
              <td class="px-4 py-3">
                <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($item['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
                  <p class="font-semibold text-primary text-sm"><?php echo s((string) ($item['contrato_ref'] ?? '')); ?></p>
                  <p class="text-xs text-secondary"><?php echo s((string) ($item['cliente_nombre'] ?? '')); ?> · <?php echo s($serviceLabels[(string) ($item['servicio'] ?? '')] ?? ucfirst((string) ($item['servicio'] ?? ''))); ?></p>
                </button>
              </td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo s($isRecovery ? 'Recuperacion' : 'Comision'); ?><?php if ($isRecovery && trim((string) ($item['motivo_ajuste'] ?? '')) !== ''): ?><p class="text-xs text-secondary"><?php echo s((string) ($item['motivo_ajuste'] ?? '')); ?></p><?php endif; ?></td>
              <td class="px-4 py-3 text-sm text-secondary"><?php echo s(trim(implode(' / ', array_values(array_filter([trim((string) ($item['director_nombre'] ?? '')) !== '' ? 'Dir. ' . trim((string) ($item['director_nombre'] ?? '')) : '', trim((string) ($item['gerente_nombre'] ?? '')) !== '' ? 'Ger. ' . trim((string) ($item['gerente_nombre'] ?? '')) : ''], static fn(string $v): bool => $v !== '')))) ?: '-'); ?><p class="text-xs text-secondary"><?php echo s((string) ($item['gerencia_nombre'] ?? 'Sin gerencia')); ?></p></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($item['ingreso_bruto'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($item['importe_gerente'] ?? 0), 2, ',', '.'); ?> €<?php if ($hasManagerSplit): ?><p class="text-xs text-secondary"><?php echo s((string) ($item['gerente_scope'] ?? 'sin_gerente')); ?><?php if ((float) ($item['importe_gerente_venta_propia'] ?? 0) !== 0.0): ?> · VP <?php echo number_format((float) ($item['importe_gerente_venta_propia'] ?? 0), 2, ',', '.'); ?> €<?php endif; ?><?php if ((float) ($item['importe_gerente_equipo'] ?? 0) !== 0.0): ?> · Eq <?php echo number_format((float) ($item['importe_gerente_equipo'] ?? 0), 2, ',', '.'); ?> €<?php endif; ?></p><?php endif; ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo s(trim((string) ($item['owner_nombre'] ?? '')) !== '' ? (string) $item['owner_nombre'] : '-'); ?><p class="text-xs text-secondary"><?php echo number_format((float) ($item['importe_comercial'] ?? 0), 2, ',', '.'); ?> €</p></td>
              <td class="px-4 py-3 text-sm text-primary">
                <?php if ($isRecovery): ?>
                  <p><?php echo s((string) (($item['recovery_status'] ?? 'pendiente') ?: 'pendiente')); ?></p>
                  <?php if ($hasRecoveryAudit): ?>
                    <form hx-post="<?php echo s($lineActionUrl('update_recovery_status')); ?>" hx-target="#main-content" class="mt-2 space-y-2">
                      <input type="hidden" name="item_id" value="<?php echo (int) ($item['id'] ?? 0); ?>">
                      <select name="recovery_status" data-core-select class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                        <?php foreach (['pendiente', 'aplicada', 'condonada'] as $status): ?><option value="<?php echo s($status); ?>" <?php echo (string) (($item['recovery_status'] ?? 'pendiente') ?: 'pendiente') === $status ? 'selected' : ''; ?>><?php echo s(ucfirst($status)); ?></option><?php endforeach; ?>
                      </select>
                      <input name="recovery_notes" value="<?php echo s((string) ($item['recovery_notes'] ?? '')); ?>" placeholder="Notas" class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
                      <button class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Guardar</button>
                    </form>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-secondary">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$pagedItems): ?><tr><td colspan="7" class="px-4 py-10 text-center label-mono text-[10px] text-secondary"><?php echo $lineFilteredCount === 0 && $lineTotalItems > 0 ? 'Sin resultados para los filtros actuales.' : 'Sin líneas en esta liquidación.'; ?></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php
      $tableFooterClass = 'px-4 py-3 border-t border-secondary/10';
      include __DIR__ . '/../../../views/partials/core_table_footer.php';
      ?>
    </section>

    <aside class="space-y-4">
      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Resumen por comercial</h3>
          <p class="text-xs text-secondary mt-1">Lectura de pago neto del período con recuperaciones separadas para facilitar la revisión contable.</p>
        </div>
        <div class="p-4 space-y-3">
          <?php foreach ($byOwner as $row): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary"><?php echo s((string) ($row['owner'] ?? 'Sin comercial')); ?></p>
                  <p class="text-xs text-secondary mt-1"><?php echo (int) ($row['lineas'] ?? 0); ?> líneas · <?php echo (int) ($row['comisiones'] ?? 0); ?> comisiones · <?php echo (int) ($row['recoveries'] ?? 0); ?> recoveries</p>
                </div>
                <p class="text-sm font-semibold <?php echo (float) ($row['neto'] ?? 0) < 0 ? 'text-rose-700' : 'text-primary'; ?>"><?php echo number_format((float) ($row['neto'] ?? 0), 2, ',', '.'); ?> €</p>
              </div>
              <p class="text-xs text-secondary mt-2">Comisiones <?php echo number_format((float) ($row['bruto_comisiones'] ?? 0), 2, ',', '.'); ?> € · Recoveries <?php echo number_format((float) ($row['bruto_recoveries'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs text-secondary">Empresa <?php echo number_format((float) ($row['empresa'] ?? 0), 2, ',', '.'); ?> € · Director <?php echo number_format((float) ($row['director'] ?? 0), 2, ',', '.'); ?> € · Gerente <?php echo number_format((float) ($row['gerente'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs text-secondary">Gerente VP <?php echo number_format((float) ($row['gerente_venta_propia'] ?? 0), 2, ',', '.'); ?> € · Equipo <?php echo number_format((float) ($row['gerente_equipo'] ?? 0), 2, ',', '.'); ?> € · Comercial <?php echo number_format((float) ($row['comercial'] ?? 0), 2, ',', '.'); ?> €</p>
              <?php if ((int) ($row['recoveries'] ?? 0) > 0): ?>
                <p class="text-xs text-secondary">Recoveries: <?php echo (int) ($row['recovery_pendientes'] ?? 0); ?> pendientes · <?php echo (int) ($row['recovery_aplicadas'] ?? 0); ?> aplicadas · <?php echo (int) ($row['recovery_condonadas'] ?? 0); ?> condonadas</p>
              <?php endif; ?>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => (string) ($row['owner'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo $lineOwner === (string) ($row['owner'] ?? '') ? 'Comercial filtrado' : 'Ver líneas'; ?></button>
                <?php if ((int) ($row['recoveries'] ?? 0) > 0): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => (string) ($row['owner'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ver recoveries</button>
                <?php endif; ?>
                <?php if ($lineOwner === (string) ($row['owner'] ?? '')): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => null, 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Quitar filtro</button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if (!$byOwner): ?><p class="text-sm text-secondary">Sin resumen por responsables todavía.</p><?php endif; ?>
        </div>
      </section>

      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Controles de integridad</h3>
          <p class="text-xs text-secondary mt-1">Compara cabecera, líneas y asientos para detectar descuadres antes del cierre o la exportación.</p>
        </div>
        <div class="p-4 space-y-3">
          <?php if ($hasIntegrityReview): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary">Revision operativa</p>
                  <p class="text-xs text-secondary mt-1">
                    <?php if (trim((string) ($liq['integrity_reviewed_at'] ?? '')) !== ''): ?>
                      Última revisión <?php echo s(energia_format_datetime((string) ($liq['integrity_reviewed_at'] ?? ''))); ?><?php if ($integrityReviewerName !== ''): ?> · <?php echo s($integrityReviewerName); ?><?php endif; ?>
                    <?php else: ?>
                      Sin revisión registrada todavía.
                    <?php endif; ?>
                  </p>
                </div>
                <p class="text-sm font-semibold <?php echo !empty($preflight['ok']) ? 'text-emerald-700' : 'text-amber-700'; ?>">
                  <?php echo !empty($preflight['ok']) ? 'Dataset operativo' : 'Pendiente de revisión'; ?>
                </p>
              </div>
              <?php if (trim((string) ($liq['integrity_review_notes'] ?? '')) !== ''): ?>
                <p class="text-xs text-secondary mt-2 whitespace-pre-line"><?php echo s((string) ($liq['integrity_review_notes'] ?? '')); ?></p>
              <?php endif; ?>
              <?php if ($canReviewIntegrity): ?>
                <form hx-post="<?php echo s($lineActionUrl('save_liquidacion_integrity_review')); ?>" hx-target="#main-content" class="mt-3 space-y-2">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int) $id; ?>">
                  <textarea name="integrity_review_notes" rows="3" class="<?php echo s(ui_field_classes('textarea', 'md')); ?>" placeholder="Deja trazabilidad de la revisión económica, ajustes pendientes o criterio de cierre."><?php echo s((string) ($liq['integrity_review_notes'] ?? '')); ?></textarea>
                  <button class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Guardar revisión</button>
                </form>
              <?php endif; ?>
              <?php if ($integrityReviews !== []): ?>
                <div class="mt-3 space-y-2">
                  <p class="label-mono text-[10px] text-secondary">Historial reciente</p>
                  <?php foreach ($integrityReviews as $review): ?>
                    <?php $reviewSnapshot = (array) ($review['preflight_snapshot'] ?? []); ?>
                    <?php $reviewCounts = (array) ($reviewSnapshot['counts'] ?? []); ?>
                    <?php $reviewSummary = (array) ($review['summary_snapshot'] ?? []); ?>
                    <?php $reviewIssueResolutionCounts = (array) (((array) ($reviewSummary['issue_resolution_summary'] ?? []))['counts'] ?? []); ?>
                    <?php $reviewIssueResolutionItems = array_values((array) (((array) ($reviewSummary['issue_resolution_summary'] ?? []))['items'] ?? [])); ?>
                    <article class="rounded-md border border-secondary/10 bg-surface px-3 py-2">
                      <div class="flex items-start justify-between gap-3">
                        <div>
                          <p class="text-xs font-semibold text-primary">
                            <?php echo s(trim((string) ($review['actor_name'] ?? '')) !== '' ? (string) ($review['actor_name'] ?? '') : ('Usuario #' . (int) ($review['actor_user_id'] ?? 0))); ?>
                            ·
                            <?php echo s(energia_format_datetime((string) ($review['created_at'] ?? ''))); ?>
                          </p>
                          <p class="text-xs text-secondary mt-1 whitespace-pre-line"><?php echo s((string) ($review['notes'] ?? '')); ?></p>
                        </div>
                        <?php if ($reviewSnapshot !== []): ?>
                          <p class="label-mono text-[9px] <?php echo !empty($reviewSnapshot['ok']) ? 'text-emerald-700' : 'text-amber-700'; ?>">
                            <?php echo !empty($reviewSnapshot['ok']) ? 'OK' : 'Revisar'; ?>
                          </p>
                        <?php endif; ?>
                      </div>
                      <?php if ($reviewSnapshot !== []): ?>
                        <p class="text-[11px] text-secondary mt-2">
                          Cobertura <?php echo (int) ($reviewCounts['comerciales_sin_cobertura'] ?? 0); ?>
                          · Bloqueos <?php echo (int) ($reviewCounts['integridad_bloqueos'] ?? 0); ?>
                          · Avisos <?php echo (int) ($reviewCounts['integridad_avisos'] ?? 0); ?>
                        </p>
                      <?php endif; ?>
                      <?php if ($reviewIssueResolutionCounts !== []): ?>
                        <p class="text-[11px] text-secondary mt-1">
                          Incidencias <?php echo (int) ($reviewIssueResolutionCounts['total'] ?? 0); ?>
                          · Resueltas <?php echo (int) ($reviewIssueResolutionCounts['resuelta'] ?? 0); ?>
                          · Asumidas <?php echo (int) ($reviewIssueResolutionCounts['asumida'] ?? 0); ?>
                          · Pendientes <?php echo (int) ($reviewIssueResolutionCounts['pendiente'] ?? 0); ?>
                        </p>
                        <?php echo $renderIssueResolutionAggregateItems($reviewIssueResolutionItems, 3); ?>
                      <?php endif; ?>
                    </article>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </article>
          <?php endif; ?>
          <?php if ($executionHistory !== []): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary">Historial operativo</p>
                  <p class="text-xs text-secondary mt-1">Traza cierre, aprobación y pago con snapshot del preflight y resumen económico del dataset.</p>
                </div>
                <p class="label-mono text-[10px] text-secondary"><?php echo (int) count($executionHistory); ?> eventos</p>
              </div>
              <div class="mt-3 space-y-2">
                <?php foreach ($executionHistory as $execution): ?>
                  <?php
                  $executionPreflight = (array) ($execution['preflight_snapshot'] ?? []);
                  $executionCounts = (array) ($executionPreflight['counts'] ?? []);
                  $executionSummary = (array) ($execution['summary_snapshot'] ?? []);
                  $executionDetailSummary = (array) ($executionSummary['detail_summary'] ?? []);
                  $executionAsientosSummary = (array) (($executionSummary['asientos'] ?? [])['summary'] ?? []);
                  $executionHistorical = (array) ($executionSummary['historical'] ?? []);
                  $executionIssueResolutionSummary = (array) ($executionSummary['issue_resolution_summary'] ?? []);
                  $executionIssueResolutionCounts = (array) ($executionIssueResolutionSummary['counts'] ?? []);
                  $executionIssueResolutionItems = array_values((array) ($executionIssueResolutionSummary['items'] ?? []));
                  $executionIssueResolution = (array) ($executionSummary['issue_resolution'] ?? []);
                  $executionIssueContext = [];
                  $executionStatus = trim((string) ($execution['result_status'] ?? 'error'));
                  $actionCode = trim((string) ($execution['action_code'] ?? 'close_liquidacion'));
                  $actionLabel = $actionCode === 'approve_liquidacion'
                      ? 'Aprobacion'
                                  : ($actionCode === 'pay_liquidacion'
                                      ? 'Pago'
                                  : ($actionCode === 'reopen_liquidacion'
                                      ? 'Reapertura'
                                  : ($actionCode === 'save_liquidacion_issue_resolution'
                                      ? 'Resolucion incidencia'
                                  : ($actionCode === 'recalculate_liquidacion'
                                      ? 'Recalculo'
                                      : ($actionCode === 'recalculate_liquidaciones_batch'
                                          ? 'Recalculo global'
                          : ($actionCode === 'export_liquidacion_csv'
                              ? 'Export CSV'
                              : ($actionCode === 'export_liquidacion_asientos_csv'
                                  ? 'Export Asientos'
                                  : ($actionCode === 'export_liquidacion_resumen_xls' ? 'Export Resumen' : 'Cierre'))))))));
                  $statusLabel = $executionStatus === 'ok'
                      ? ($actionCode === 'approve_liquidacion'
                          ? 'Aprobada'
                          : ($actionCode === 'pay_liquidacion'
                              ? 'Pagada'
                              : ($actionCode === 'reopen_liquidacion'
                                  ? 'Reabierta'
                                  : ($actionCode === 'save_liquidacion_issue_resolution'
                                      ? 'Registrada'
                                      : (($actionCode === 'recalculate_liquidacion' || $actionCode === 'recalculate_liquidaciones_batch') ? 'Recalculada' : 'Cerrada')))))
                      : ($executionStatus === 'blocked' ? 'Bloqueada' : 'Error');
                  if (str_starts_with($actionCode, 'export_') && $executionStatus === 'ok') {
                      $statusLabel = 'Exportado';
                  }
                  if ($actionCode === 'save_liquidacion_issue_resolution' && $executionStatus === 'ok') {
                      $statusLabel = trim((string) ($executionIssueResolution['status_label'] ?? '')) !== ''
                          ? ucfirst((string) ($executionIssueResolution['status_label'] ?? ''))
                          : 'Registrada';
                  }
                  if ($actionCode === 'save_liquidacion_issue_resolution') {
                      $executionIssueContext = [
                          'url' => trim((string) ($executionIssueResolution['context_url'] ?? '')),
                          'label' => trim((string) ($executionIssueResolution['context_label'] ?? '')),
                          'focus_type' => trim((string) ($executionIssueResolution['context_focus_type'] ?? '')),
                          'focus_value' => trim((string) ($executionIssueResolution['context_focus_value'] ?? '')),
                          'focus_aux' => trim((string) ($executionIssueResolution['context_focus_aux'] ?? '')),
                          'previous_url' => trim((string) ($executionIssueResolution['previous_context_url'] ?? '')),
                          'previous_label' => trim((string) ($executionIssueResolution['previous_context_label'] ?? '')),
                          'previous_focus_type' => trim((string) ($executionIssueResolution['previous_context_focus_type'] ?? '')),
                          'previous_focus_value' => trim((string) ($executionIssueResolution['previous_context_focus_value'] ?? '')),
                          'previous_focus_aux' => trim((string) ($executionIssueResolution['previous_context_focus_aux'] ?? '')),
                      ];
                      if ($executionIssueContext['url'] === '' && $executionIssueContext['focus_type'] !== '') {
                          $executionIssueContext = array_merge(
                              $executionIssueContext,
                              (array) $resolveIssueContextFromSemanticFocus(
                                  (string) ($executionIssueContext['focus_type'] ?? ''),
                                  (string) ($executionIssueContext['focus_value'] ?? ''),
                                  (string) ($executionIssueContext['focus_aux'] ?? ''),
                                  false
                              )
                          );
                      }
                      if ($executionIssueContext['previous_url'] === '' && $executionIssueContext['previous_focus_type'] !== '') {
                          $previousContext = (array) $resolveIssueContextFromSemanticFocus(
                              (string) ($executionIssueContext['previous_focus_type'] ?? ''),
                              (string) ($executionIssueContext['previous_focus_value'] ?? ''),
                              (string) ($executionIssueContext['previous_focus_aux'] ?? ''),
                              true
                          );
                          if ($previousContext !== []) {
                              $executionIssueContext['previous_url'] = (string) ($previousContext['url'] ?? '');
                              $executionIssueContext['previous_label'] = (string) ($previousContext['label'] ?? ($executionIssueContext['previous_label'] ?? ''));
                          }
                      }
                      if ($executionIssueContext['url'] === '' && trim((string) ($executionIssueResolution['issue_code'] ?? '')) !== '') {
                          $executionIssueContext = (array) $issueHistoryContext((string) ($executionIssueResolution['issue_code'] ?? ''));
                      }
                  }
                  $statusClass = $executionStatus === 'ok' ? 'text-emerald-700' : ($executionStatus === 'blocked' ? 'text-amber-700' : 'text-rose-700');
                  if ($actionCode === 'save_liquidacion_issue_resolution' && $executionStatus === 'ok') {
                      $issueResolutionStatus = trim((string) ($executionIssueResolution['status'] ?? ''));
                      $statusClass = $issueResolutionStatus === 'resuelta'
                          ? 'text-emerald-700'
                          : ($issueResolutionStatus === 'asumida' ? 'text-amber-700' : 'text-secondary');
                  }
                  ?>
                  <article class="rounded-md border border-secondary/10 bg-surface px-3 py-2">
                    <div class="flex items-start justify-between gap-3">
                      <div>
                        <p class="text-xs font-semibold text-primary">
                          <?php echo s(trim((string) ($execution['actor_name'] ?? '')) !== '' ? (string) ($execution['actor_name'] ?? '') : ('Usuario #' . (int) ($execution['actor_user_id'] ?? 0))); ?>
                          ·
                          <?php echo s(energia_format_datetime((string) ($execution['created_at'] ?? ''))); ?>
                        </p>
                        <p class="text-[11px] text-secondary mt-1">
                          <?php echo s($actionLabel); ?>
                          · lógica <?php echo s((string) ($execution['logic_version'] ?? '-')); ?>
                        </p>
                        <?php if ($actionCode === 'save_liquidacion_issue_resolution' && $executionIssueResolution !== []): ?>
                          <p class="text-[11px] text-secondary mt-1">
                            <?php echo s(trim((string) ($executionIssueResolution['issue_label'] ?? '')) !== '' ? (string) ($executionIssueResolution['issue_label'] ?? '') : (string) ($executionIssueResolution['issue_code'] ?? '')); ?>
                            <?php if (trim((string) ($executionIssueResolution['issue_code'] ?? '')) !== ''): ?>
                              · <?php echo s((string) ($executionIssueResolution['issue_code'] ?? '')); ?>
                            <?php endif; ?>
                            <?php if (trim((string) ($executionIssueResolution['issue_scope'] ?? '')) !== ''): ?>
                              · scope <?php echo s((string) ($executionIssueResolution['issue_scope'] ?? '')); ?>
                            <?php endif; ?>
                          </p>
                          <?php if (trim((string) ($executionIssueContext['url'] ?? '')) !== '' || trim((string) ($executionIssueContext['previous_url'] ?? '')) !== ''): ?>
                            <div class="mt-2 flex flex-wrap gap-2">
                              <?php if (trim((string) ($executionIssueContext['url'] ?? '')) !== ''): ?>
                                <button type="button" hx-get="<?php echo s((string) ($executionIssueContext['url'] ?? '')); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo s(trim((string) ($executionIssueContext['label'] ?? '')) !== '' ? (string) ($executionIssueContext['label'] ?? '') : 'Abrir contexto'); ?></button>
                              <?php endif; ?>
                              <?php if (trim((string) ($executionIssueContext['previous_url'] ?? '')) !== ''): ?>
                                <button type="button" hx-get="<?php echo s((string) ($executionIssueContext['previous_url'] ?? '')); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo s(trim((string) ($executionIssueContext['previous_label'] ?? '')) !== '' ? (string) ($executionIssueContext['previous_label'] ?? '') : 'Abrir anterior'); ?></button>
                              <?php endif; ?>
                            </div>
                          <?php endif; ?>
                        <?php endif; ?>
                        <?php if (trim((string) ($execution['notes'] ?? '')) !== ''): ?>
                          <p class="text-[11px] text-secondary mt-1 whitespace-pre-line"><?php echo s((string) ($execution['notes'] ?? '')); ?></p>
                        <?php endif; ?>
                      </div>
                      <p class="label-mono text-[9px] <?php echo s($statusClass); ?>"><?php echo s($statusLabel); ?></p>
                    </div>
                    <p class="text-[11px] text-secondary mt-2">
                      Cobertura <?php echo (int) ($executionCounts['comerciales_sin_cobertura'] ?? 0); ?>
                      · Bloqueos <?php echo (int) ($executionCounts['integridad_bloqueos'] ?? 0); ?>
                      · Avisos <?php echo (int) ($executionCounts['integridad_avisos'] ?? 0); ?>
                      · Líneas <?php echo (int) ($executionCounts['lineas'] ?? 0); ?>
                    </p>
                    <?php if ((int) ($executionIssueResolutionCounts['total'] ?? 0) > 0): ?>
                      <p class="text-[11px] text-secondary">
                        Resoluciones <?php echo (int) ($executionIssueResolutionCounts['total'] ?? 0); ?>
                        · Resueltas <?php echo (int) ($executionIssueResolutionCounts['resuelta'] ?? 0); ?>
                        · Asumidas <?php echo (int) ($executionIssueResolutionCounts['asumida'] ?? 0); ?>
                        · Pendientes <?php echo (int) ($executionIssueResolutionCounts['pendiente'] ?? 0); ?>
                      </p>
                      <?php echo $renderIssueResolutionAggregateItems($executionIssueResolutionItems, 4); ?>
                    <?php endif; ?>
                    <p class="text-[11px] text-secondary">
                      Neto <?php echo number_format((float) ($executionDetailSummary['neto_total'] ?? 0), 2, ',', '.'); ?> €
                      · Recoveries <?php echo number_format((float) ($executionDetailSummary['recoveries_total'] ?? 0), 2, ',', '.'); ?> €
                      · Diferencia asiento <?php echo number_format((float) ($executionAsientosSummary['difference'] ?? 0), 2, ',', '.'); ?> €
                    </p>
                    <?php if (trim((string) ($executionHistorical['previous_period'] ?? '')) !== ''): ?>
                      <p class="text-[11px] text-secondary">
                        Histórico <?php echo s((string) ($executionHistorical['previous_period'] ?? '')); ?>
                        <?php if (!empty($executionHistorical['top_owner'])): ?>
                          · Comercial <?php echo s((string) (($executionHistorical['top_owner']['owner'] ?? ''))); ?>
                        <?php endif; ?>
                        <?php if (!empty($executionHistorical['top_carrier'])): ?>
                          · Carrier <?php echo s((string) (($executionHistorical['top_carrier']['nombre'] ?? ''))); ?>
                        <?php endif; ?>
                        <?php if (!empty($executionHistorical['top_account'])): ?>
                          · Cuenta <?php echo s((string) (($executionHistorical['top_account']['cuenta'] ?? ''))); ?>
                        <?php endif; ?>
                      </p>
                    <?php endif; ?>
                  </article>
                <?php endforeach; ?>
              </div>
            </article>
          <?php endif; ?>
          <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary">Estado del dataset</p>
                <p class="text-xs text-secondary mt-1"><?php echo (int) ($integrity['computed']['items'] ?? 0); ?> líneas · <?php echo (int) ($asientosPreview['summary']['lines'] ?? 0); ?> asientos previstos</p>
              </div>
              <p class="text-sm font-semibold <?php echo !empty($integrity['is_consistent']) ? 'text-emerald-700' : 'text-rose-700'; ?>">
                <?php echo !empty($integrity['is_consistent']) ? 'Consistente' : 'Revisar'; ?>
              </p>
            </div>
            <p class="text-xs text-secondary mt-2">Recoveries: <?php echo (int) ($integrity['computed']['recoveries_pending'] ?? 0); ?> pendientes · <?php echo (int) ($integrity['computed']['recoveries_applied'] ?? 0); ?> aplicadas · <?php echo (int) ($integrity['computed']['recoveries_condoned'] ?? 0); ?> condonadas</p>
            <p class="text-xs text-secondary">Asignaciones contables ausentes: <?php echo (int) ($integrity['computed']['missing_account_assignments'] ?? 0); ?> · Pago carrier pendiente: <?php echo (int) ($integrity['computed']['pending_carrier_payments'] ?? 0); ?></p>
          </article>
          <?php foreach ([
            'total_bruto' => 'Bruto',
            'total_empresa' => 'Empresa',
            'total_gerencias' => 'Gerencias',
            'total_directores' => 'Directores',
            'total_gerentes' => 'Gerentes',
            'total_venta_propia_gerente' => 'Gerente VP',
            'total_equipo_gerente' => 'Gerente equipo',
            'total_comerciales' => 'Comerciales',
            'total_recuperaciones' => 'Recoveries',
            'asiento_difference' => 'Cuadre asiento',
          ] as $key => $label): ?>
            <?php $delta = (float) ($integrity['differences'][$key] ?? 0); ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary"><?php echo s($label); ?></p>
                  <?php if ($key !== 'asiento_difference'): ?>
                    <p class="text-xs text-secondary mt-1">Cabecera <?php echo number_format((float) ($integrity['header'][$key] ?? 0), 2, ',', '.'); ?> € · Líneas <?php echo number_format((float) ($integrity['computed'][$key] ?? 0), 2, ',', '.'); ?> €</p>
                  <?php else: ?>
                    <p class="text-xs text-secondary mt-1">Debe <?php echo number_format((float) ($asientosPreview['summary']['total_debe'] ?? 0), 2, ',', '.'); ?> € · Haber <?php echo number_format((float) ($asientosPreview['summary']['total_haber'] ?? 0), 2, ',', '.'); ?> €</p>
                  <?php endif; ?>
                </div>
                <p class="text-sm font-semibold <?php echo abs($delta) > 0.009 ? 'text-rose-700' : 'text-emerald-700'; ?>"><?php echo number_format($delta, 2, ',', '.'); ?> €</p>
              </div>
              <?php if ($key === 'asiento_difference' && abs($delta) > 0.009): ?>
                <?php echo $renderIssueResolution('asiento_difference', 'blocking', 'El preview contable no cuadra entre debe y haber'); ?>
                <?php echo $renderIssueActionContext('asiento_difference'); ?>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <?php if ($ownerComparisonRows !== [] && $previousOwnerPeriod !== ''): ?>
      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Comparativa por comercial</h3>
          <p class="text-xs text-secondary mt-1">Vs liquidación materializada anterior · <?php echo s($previousOwnerPeriod); ?></p>
        </div>
        <div class="p-4 space-y-3">
          <?php foreach (array_slice($ownerComparisonRows, 0, 8) as $row): ?>
            <?php
            $deltaCommercialClass = abs((float) ($row['delta_comercial'] ?? 0)) <= 0.009 ? 'text-secondary' : ((float) ($row['delta_comercial'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700');
            $deltaNetClass = abs((float) ($row['delta_neto'] ?? 0)) <= 0.009 ? 'text-secondary' : ((float) ($row['delta_neto'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700');
            $deltaRecoveriesClass = (int) ($row['delta_recoveries'] ?? 0) === 0 ? 'text-secondary' : ((int) ($row['delta_recoveries'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700');
            ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary"><?php echo s((string) ($row['owner'] ?? 'Sin comercial')); ?></p>
                  <p class="text-xs text-secondary mt-1">Comercial actual <?php echo number_format((float) ($row['current_comercial'] ?? 0), 2, ',', '.'); ?> € · anterior <?php echo number_format((float) ($row['previous_comercial'] ?? 0), 2, ',', '.'); ?> €</p>
                </div>
                <p class="text-sm font-semibold <?php echo s($deltaCommercialClass); ?>"><?php echo ((float) ($row['delta_comercial'] ?? 0) > 0 ? '+' : '') . number_format((float) ($row['delta_comercial'] ?? 0), 2, ',', '.'); ?> €</p>
              </div>
              <p class="text-xs text-secondary mt-2">Neto actual <?php echo number_format((float) ($row['current_neto'] ?? 0), 2, ',', '.'); ?> € · anterior <?php echo number_format((float) ($row['previous_neto'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs <?php echo s($deltaNetClass); ?>">Delta neto <?php echo ((float) ($row['delta_neto'] ?? 0) > 0 ? '+' : '') . number_format((float) ($row['delta_neto'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs text-secondary mt-1">Recoveries actual <?php echo (int) ($row['current_recoveries'] ?? 0); ?> · anterior <?php echo (int) ($row['previous_recoveries'] ?? 0); ?> · líneas <?php echo (int) ($row['current_lineas'] ?? 0); ?>/<?php echo (int) ($row['previous_lineas'] ?? 0); ?></p>
              <p class="text-xs <?php echo s($deltaRecoveriesClass); ?>">Delta recoveries <?php echo ((int) ($row['delta_recoveries'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_recoveries'] ?? 0); ?> · delta líneas <?php echo ((int) ($row['delta_lineas'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_lineas'] ?? 0); ?></p>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => (string) ($row['owner'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                <?php if ($previousOwnerLiquidacionId > 0): ?>
                  <button type="button" hx-get="<?php echo s($previousLineUrl(['line_owner' => (string) ($row['owner'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir anterior</button>
                <?php endif; ?>
                <?php if ((int) ($row['current_recoveries'] ?? 0) > 0): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_owner' => (string) ($row['owner'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Recoveries actual</button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($carrierComparisonRows !== [] && $previousOwnerPeriod !== ''): ?>
      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Comparativa por comercializadora</h3>
          <p class="text-xs text-secondary mt-1">Vs liquidación materializada anterior · <?php echo s($previousOwnerPeriod); ?></p>
        </div>
        <div class="p-4 space-y-3">
          <?php foreach (array_slice($carrierComparisonRows, 0, 8) as $row): ?>
            <?php
            $deltaCarrierNetClass = abs((float) ($row['delta_neto'] ?? 0)) <= 0.009 ? 'text-secondary' : ((float) ($row['delta_neto'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700');
            $deltaCarrierPendingClass = (int) ($row['delta_pending_payments'] ?? 0) === 0 ? 'text-secondary' : ((int) ($row['delta_pending_payments'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700');
            ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin comercializadora')); ?></p>
                  <p class="text-xs text-secondary mt-1">Neto actual <?php echo number_format((float) ($row['current_neto'] ?? 0), 2, ',', '.'); ?> € · anterior <?php echo number_format((float) ($row['previous_neto'] ?? 0), 2, ',', '.'); ?> €</p>
                </div>
                <p class="text-sm font-semibold <?php echo s($deltaCarrierNetClass); ?>"><?php echo ((float) ($row['delta_neto'] ?? 0) > 0 ? '+' : '') . number_format((float) ($row['delta_neto'] ?? 0), 2, ',', '.'); ?> €</p>
              </div>
              <p class="text-xs text-secondary mt-2">Comercial actual <?php echo number_format((float) ($row['current_comercial'] ?? 0), 2, ',', '.'); ?> € · anterior <?php echo number_format((float) ($row['previous_comercial'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs text-secondary">Contracts <?php echo (int) ($row['current_contracts'] ?? 0); ?> / <?php echo (int) ($row['previous_contracts'] ?? 0); ?> · Recoveries <?php echo (int) ($row['current_recoveries'] ?? 0); ?> / <?php echo (int) ($row['previous_recoveries'] ?? 0); ?></p>
              <p class="text-xs <?php echo s($deltaCarrierPendingClass); ?>">Pending carrier actual <?php echo (int) ($row['current_pending_payments'] ?? 0); ?> · anterior <?php echo (int) ($row['previous_pending_payments'] ?? 0); ?> · delta <?php echo ((int) ($row['delta_pending_payments'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_pending_payments'] ?? 0); ?></p>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($row['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                <?php if ($previousOwnerLiquidacionId > 0): ?>
                  <button type="button" hx-get="<?php echo s($previousLineUrl(['line_carrier' => (string) ($row['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir anterior</button>
                <?php endif; ?>
                <?php if ((int) ($row['current_recoveries'] ?? 0) > 0): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($row['nombre'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Recoveries actual</button>
                <?php endif; ?>
                <?php if ((int) ($row['current_pending_payments'] ?? 0) > 0 && (int) ($row['carrier_id'] ?? 0) > 0): ?>
                  <button type="button" hx-get="router.php?view=energia_contratos&modo=lista&carrier_payment_pending=1&carrier_id=<?php echo (int) ($row['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Pendientes carrier</button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Resumen contable por comercializadora</h3>
          <p class="text-xs text-secondary mt-1">Sirve para revisar pendiente de pago y cobertura de cuentas antes de exportar asientos.</p>
        </div>
        <div class="p-4 space-y-3">
          <?php foreach ($byCarrier as $row): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin comercializadora')); ?></p>
                  <p class="text-xs text-secondary mt-1"><?php echo (int) ($row['contracts_count'] ?? 0); ?> contratos · <?php echo (int) ($row['lineas'] ?? 0); ?> líneas · <?php echo (int) ($row['recoveries'] ?? 0); ?> recoveries</p>
                </div>
                <p class="text-sm font-semibold <?php echo (float) ($row['neto'] ?? 0) < 0 ? 'text-rose-700' : 'text-primary'; ?>"><?php echo number_format((float) ($row['neto'] ?? 0), 2, ',', '.'); ?> €</p>
              </div>
              <p class="text-xs text-secondary mt-2">Empresa <?php echo number_format((float) ($row['empresa'] ?? 0), 2, ',', '.'); ?> € · Gerencia <?php echo number_format((float) ($row['gerencia'] ?? 0), 2, ',', '.'); ?> € · Comercial <?php echo number_format((float) ($row['comercial'] ?? 0), 2, ',', '.'); ?> €</p>
              <p class="text-xs text-secondary">Pendientes de pago comercializadora: <?php echo (int) ($row['pending_payment_count'] ?? 0); ?></p>
              <?php if ((int) ($row['missing_accounts_count'] ?? 0) > 0): ?>
                <p class="text-xs text-amber-700">Cuentas ausentes para exportación: <?php echo s((string) ($row['missing_accounts_list'] ?? '')); ?></p>
              <?php else: ?>
                <p class="text-xs text-emerald-700">Cuentas contables completas para exportación.</p>
              <?php endif; ?>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($row['nombre'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo $lineCarrier === (string) ($row['nombre'] ?? '') ? 'Carrier filtrada' : 'Ver líneas'; ?></button>
                <?php if ((int) ($row['recoveries'] ?? 0) > 0): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => (string) ($row['nombre'] ?? ''), 'line_type' => 'recuperacion', 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ver recoveries</button>
                <?php endif; ?>
                <?php if ((int) ($row['pending_payment_count'] ?? 0) > 0 && (int) ($row['carrier_id'] ?? 0) > 0): ?>
                  <button type="button" hx-get="router.php?view=energia_contratos&modo=lista&carrier_payment_pending=1&carrier_id=<?php echo (int) ($row['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Pendientes carrier</button>
                <?php endif; ?>
                <?php if ($canManageCarriers && (int) ($row['carrier_id'] ?? 0) > 0): ?>
                  <button type="button" hx-get="router.php?view=energia_comercializadoras&focus_id=<?php echo (int) ($row['carrier_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir carrier</button>
                <?php endif; ?>
                <?php if ($lineCarrier === (string) ($row['nombre'] ?? '')): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['line_carrier' => null, 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Quitar filtro</button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if (!$byCarrier): ?><p class="text-sm text-secondary">Sin resumen por comercializadora todavía.</p><?php endif; ?>
        </div>
      </section>

      <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
          <h3 class="font-display font-bold text-primary">Preview de asientos</h3>
          <p class="text-xs text-secondary mt-1">Replica en pantalla la misma lógica usada por la exportación contable para revisar cuadre antes de sacar CSV.</p>
        </div>
        <div class="p-4 space-y-3">
          <?php if ($accountComparisonRows !== [] && $previousOwnerPeriod !== ''): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary">Comparativa por cuenta</p>
                  <p class="text-xs text-secondary mt-1">Vs liquidación materializada anterior · <?php echo s($previousOwnerPeriod); ?></p>
                </div>
                <p class="label-mono text-[10px] text-secondary"><?php echo count($accountComparisonRows); ?> cuentas</p>
              </div>
              <div class="mt-3 space-y-3">
                <?php foreach (array_slice($accountComparisonRows, 0, 8) as $row): ?>
                  <?php $deltaAccountClass = abs((float) ($row['delta_balance'] ?? 0)) <= 0.009 ? 'text-secondary' : ((float) ($row['delta_balance'] ?? 0) > 0 ? 'text-emerald-700' : 'text-rose-700'); ?>
                  <article class="rounded-md border border-secondary/10 bg-surface px-3 py-2">
                    <div class="flex items-start justify-between gap-3">
                      <div>
                        <p class="text-xs font-semibold text-primary">Cuenta <?php echo s((string) ($row['cuenta'] ?? '')); ?></p>
                        <p class="text-[11px] text-secondary mt-1">Balance actual <?php echo number_format((float) ($row['current_balance'] ?? 0), 2, ',', '.'); ?> € · anterior <?php echo number_format((float) ($row['previous_balance'] ?? 0), 2, ',', '.'); ?> €</p>
                      </div>
                      <p class="text-xs font-semibold <?php echo s($deltaAccountClass); ?>"><?php echo ((float) ($row['delta_balance'] ?? 0) > 0 ? '+' : '') . number_format((float) ($row['delta_balance'] ?? 0), 2, ',', '.'); ?> €</p>
                    </div>
                    <p class="text-[11px] text-secondary mt-2">Debe/Haber actual <?php echo number_format((float) ($row['current_debe'] ?? 0), 2, ',', '.'); ?> / <?php echo number_format((float) ($row['current_haber'] ?? 0), 2, ',', '.'); ?> €</p>
                    <p class="text-[11px] text-secondary">Debe/Haber anterior <?php echo number_format((float) ($row['previous_debe'] ?? 0), 2, ',', '.'); ?> / <?php echo number_format((float) ($row['previous_haber'] ?? 0), 2, ',', '.'); ?> € · líneas <?php echo (int) ($row['current_lines'] ?? 0); ?>/<?php echo (int) ($row['previous_lines'] ?? 0); ?></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                      <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => (string) ($row['cuenta'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir actual</button>
                      <?php if ($previousOwnerLiquidacionId > 0): ?>
                        <button type="button" hx-get="<?php echo s($previousLineUrl(['account_focus' => (string) ($row['cuenta'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir anterior</button>
                      <?php endif; ?>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            </article>
          <?php endif; ?>
          <?php if ($accountFocus !== ''): ?>
            <div class="rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2">
              <p class="label-mono text-[10px] text-amber-700">Foco contable activo: cuenta <?php echo s($accountFocus); ?></p>
              <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => null])); ?>" hx-target="#main-content" class="mt-2 px-2 py-1 rounded-md border border-amber-500/30 label-mono text-[9px] text-amber-700">Quitar foco</button>
            </div>
          <?php endif; ?>
          <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary">Cuadre del asiento</p>
                <p class="text-xs text-secondary mt-1"><?php echo (int) count($accountPreviewRows); ?> líneas contables visibles<?php if ($accountFocus === ''): ?> · <?php echo (int) ($asientosPreview['summary']['lines'] ?? 0); ?> previstas<?php endif; ?></p>
              </div>
              <p class="text-sm font-semibold <?php echo abs((float) ($asientosPreview['summary']['difference'] ?? 0)) > 0.009 ? 'text-rose-700' : 'text-emerald-700'; ?>">
                <?php echo abs((float) ($asientosPreview['summary']['difference'] ?? 0)) > 0.009 ? 'Descuadre' : 'Cuadrado'; ?>
              </p>
            </div>
            <p class="text-xs text-secondary mt-2">Debe <?php echo number_format((float) ($asientosPreview['summary']['total_debe'] ?? 0), 2, ',', '.'); ?> € · Haber <?php echo number_format((float) ($asientosPreview['summary']['total_haber'] ?? 0), 2, ',', '.'); ?> €</p>
            <p class="text-xs <?php echo abs((float) ($asientosPreview['summary']['difference'] ?? 0)) > 0.009 ? 'text-rose-700' : 'text-emerald-700'; ?>">Diferencia <?php echo number_format((float) ($asientosPreview['summary']['difference'] ?? 0), 2, ',', '.'); ?> €</p>
          </article>
          <?php foreach (array_slice($accountPreviewByAccount, 0, 8) as $account): ?>
            <article class="rounded-md border border-secondary/10 bg-neutral/30 p-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-primary">Cuenta <?php echo s((string) ($account['cuenta'] ?? '')); ?></p>
                  <p class="text-xs text-secondary mt-1"><?php echo (int) ($account['lines'] ?? 0); ?> líneas</p>
                </div>
                <p class="text-sm font-semibold text-primary"><?php echo number_format((float) (($account['debe'] ?? 0) - ($account['haber'] ?? 0)), 2, ',', '.'); ?> €</p>
              </div>
              <p class="text-xs text-secondary mt-2">Debe <?php echo number_format((float) ($account['debe'] ?? 0), 2, ',', '.'); ?> € · Haber <?php echo number_format((float) ($account['haber'] ?? 0), 2, ',', '.'); ?> €</p>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => (string) ($account['cuenta'] ?? ''), 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo $accountFocus === (string) ($account['cuenta'] ?? '') ? 'Cuenta enfocada' : 'Enfocar cuenta'; ?></button>
                <?php if ($accountFocus === (string) ($account['cuenta'] ?? '')): ?>
                  <button type="button" hx-get="<?php echo s($lineUrl(['account_focus' => null, 'line_page' => 1])); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Quitar foco</button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if ($accountPreviewByAccount !== []): ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/30 p-3 overflow-x-auto">
              <table data-ds-component="table" class="min-w-full text-left">
                <thead><tr class="border-b border-secondary/10"><th class="px-3 py-2 label-mono text-[10px] text-secondary">Cuenta</th><th class="px-3 py-2 label-mono text-[10px] text-secondary">Ref</th><th class="px-3 py-2 label-mono text-[10px] text-secondary">Concepto</th><th class="px-3 py-2 label-mono text-[10px] text-secondary">Debe</th><th class="px-3 py-2 label-mono text-[10px] text-secondary">Haber</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($accountPreviewRows, 0, 30) as $entry): ?>
                  <tr class="border-b border-secondary/10">
                    <td class="px-3 py-2 text-xs text-primary"><?php echo s((string) ($entry['cuenta'] ?? '')); ?></td>
                    <td class="px-3 py-2 text-xs text-secondary"><?php echo s((string) ($entry['asiento_ref'] ?? '')); ?></td>
                    <td class="px-3 py-2 text-xs text-secondary"><?php echo s((string) ($entry['concepto'] ?? '')); ?></td>
                    <td class="px-3 py-2 text-xs text-primary"><?php echo number_format((float) ($entry['debe'] ?? 0), 2, ',', '.'); ?> €</td>
                    <td class="px-3 py-2 text-xs text-primary"><?php echo number_format((float) ($entry['haber'] ?? 0), 2, ',', '.'); ?> €</td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
          <?php if (empty($accountPreviewByAccount)): ?><p class="text-sm text-secondary"><?php echo $accountFocus !== '' ? 'No hay movimientos previstos para la cuenta enfocada.' : 'Sin preview de asientos todavía.'; ?></p><?php endif; ?>
        </div>
      </section>
    </aside>
  </div>
</div>
