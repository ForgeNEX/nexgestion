<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para usar liquidaciones.</p></div>';
    return;
}
$actionOk = null; $actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId);
};
$canCreate = $can('energia_liquidaciones.crear');
$canClose = $can('energia_liquidaciones.cerrar');
$canApprove = $can('energia_liquidaciones.aprobar');
$canPay = $can('energia_liquidaciones.pagar');
$canExport = $can('energia_liquidaciones.exportar');
$canRecalculate = $canApprove;
$canReopen = $canApprove;
$currentUserId = isset($current_user_id) ? (int) $current_user_id : 0;
$savedLiquidacionesView = [];
if ($currentUserId > 0) {
    try {
        $savedStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $savedStmt->execute([
            ':user_id' => $currentUserId,
            ':setting_key' => 'energia_liquidaciones_view_v1',
        ]);
        $savedRaw = trim((string) ($savedStmt->fetchColumn() ?: ''));
        if ($savedRaw !== '') {
            $savedDecoded = json_decode($savedRaw, true);
            if (is_array($savedDecoded)) {
                $savedLiquidacionesView = $savedDecoded;
            }
        }
    } catch (Throwable $e) {
        $savedLiquidacionesView = [];
    }
}
$filters = [
    'estado' => strtolower(trim((string) ($_GET['liq_estado'] ?? ''))),
    'periodo_desde' => trim((string) ($_GET['liq_periodo_desde'] ?? '')),
    'periodo_hasta' => trim((string) ($_GET['liq_periodo_hasta'] ?? '')),
    'preflight' => strtolower(trim((string) ($_GET['liq_preflight'] ?? ''))),
    'owner_user_id' => (int) ($_GET['liq_owner'] ?? 0),
    'carrier_id' => (int) ($_GET['liq_carrier'] ?? 0),
    'sort' => strtolower(trim((string) ($_GET['liq_sort'] ?? ($savedLiquidacionesView['sort'] ?? 'periodo_desc')))),
    'per_page' => (int) ($_GET['liq_per_page'] ?? ($savedLiquidacionesView['per_page'] ?? 24)),
];
$currentPage = max(1, (int) ($_GET['liq_page'] ?? 1));
$scopeFilters = [];
$scopeLabel = 'Vista global';
if (isset($current_user_id) && (int) $current_user_id > 0) {
    $scope = energia_default_scope_filters($pdo, (int) $current_user_id, $groupId);
    $scopeFilters = (array) ($scope['filters'] ?? []);
    $scopeLabel = trim((string) ($scope['label'] ?? '')) !== '' ? (string) ($scope['label'] ?? '') : 'Vista global';
}
$peopleFilters = energia_people_filters($pdo);
$comercializadoras = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$list = [];
$pagedList = [];
$preflightByLiquidacion = [];
$scopePayoutFilters = $scopeFilters;
if ($filters['owner_user_id'] > 0) {
    $scopePayoutFilters['owner_user_id'] = $filters['owner_user_id'];
}
if ($filters['carrier_id'] > 0) {
    $scopePayoutFilters['comercializadora_id'] = $filters['carrier_id'];
}
$scopePayouts = energia_pending_payouts_snapshot($pdo, $scopePayoutFilters, 50);
$scopePayoutMap = [];
foreach ((array) ($scopePayouts['items'] ?? []) as $scopeItem) {
    $scopePayoutMap[(int) ($scopeItem['liquidacion_id'] ?? 0)] = $scopeItem;
}
$currentPeriodo = date('Y-m');
$previewFilters = $scopeFilters;
if ($filters['owner_user_id'] > 0) {
    $previewFilters['owner_user_id'] = $filters['owner_user_id'];
}
if ($filters['carrier_id'] > 0) {
    $previewFilters['comercializadora_id'] = $filters['carrier_id'];
}
$previewOpenPeriodo = energia_liquidacion_preview_snapshot($pdo, $currentPeriodo, $previewFilters);
$lastClosedComparison = energia_last_closed_liquidacion_snapshot($pdo, $currentPeriodo, $previewFilters);
$currentPeriodoSchedule = energia_liquidacion_schedule($currentPeriodo);
$materializedRecalculateIds = [];
$filterStates = ['borrador', 'cerrada', 'aprobada', 'pagada'];
if (!in_array($filters['estado'], $filterStates, true)) {
    $filters['estado'] = '';
}
if (!preg_match('/^\d{4}-\d{2}$/', $filters['periodo_desde'])) {
    $filters['periodo_desde'] = '';
}
if (!preg_match('/^\d{4}-\d{2}$/', $filters['periodo_hasta'])) {
    $filters['periodo_hasta'] = '';
}
if (!in_array($filters['preflight'], ['ok', 'blocked'], true)) {
    $filters['preflight'] = '';
}
$allowedPerPage = [12, 24, 48, 96];
if (!in_array($filters['per_page'], $allowedPerPage, true)) {
    $filters['per_page'] = 24;
}
$allowedSorts = [
    'periodo_desc',
    'periodo_asc',
    'bruto_desc',
    'bruto_asc',
    'visible_desc',
    'recoveries_desc',
];
if (!in_array($filters['sort'], $allowedSorts, true)) {
    $filters['sort'] = 'periodo_desc';
}
$ownerOptionMap = [];
foreach ((array) ($peopleFilters['comerciales'] ?? []) as $user) {
    $ownerId = (int) ($user['id'] ?? 0);
    if ($ownerId <= 0) {
        continue;
    }
    $ownerOptionMap[$ownerId] = (string) ($user['name'] ?? ('Usuario #' . $ownerId));
}
$carrierOptionMap = [];
foreach ($comercializadoras as $comercializadora) {
    $carrierId = (int) ($comercializadora['id'] ?? 0);
    if ($carrierId <= 0) {
        continue;
    }
    $carrierOptionMap[$carrierId] = (string) ($comercializadora['nombre'] ?? ('Carrier #' . $carrierId));
}
$liquidacionOwnerMap = [];
$liquidacionCarrierMap = [];
$listSummary = [
    'rows' => 0,
    'total_bruto' => 0.0,
    'borrador' => 0,
    'cerrada' => 0,
    'aprobada' => 0,
    'pagada' => 0,
];
try {
    $where = [];
    $params = [];
    if ($filters['estado'] !== '') {
        $where[] = 'estado = ?';
        $params[] = $filters['estado'];
    }
    if ($filters['periodo_desde'] !== '') {
        $where[] = 'periodo >= ?';
        $params[] = $filters['periodo_desde'];
    }
    if ($filters['periodo_hasta'] !== '') {
        $where[] = 'periodo <= ?';
        $params[] = $filters['periodo_hasta'];
    }
    $sql = 'SELECT * FROM mod_energia_liquidaciones';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY periodo DESC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $list = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($scopeFilters !== []) {
        $list = array_values(array_filter($list, static function (array $row) use ($scopePayoutMap): bool {
            return isset($scopePayoutMap[(int) ($row['id'] ?? 0)]);
        }));
    }
    $liquidacionIds = array_values(array_filter(array_map(static function (array $row): int {
        return (int) ($row['id'] ?? 0);
    }, $list), static fn(int $id): bool => $id > 0));
    if ($liquidacionIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($liquidacionIds), '?'));
        $metaStmt = $pdo->prepare("
            SELECT i.liquidacion_id, i.owner_user_id, COALESCE(u.name, 'Sin comercial') AS owner_nombre,
                   c.comercializadora_id, COALESCE(co.nombre, 'Sin comercializadora') AS carrier_nombre
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            LEFT JOIN users u ON u.id = i.owner_user_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            WHERE i.liquidacion_id IN ({$placeholders})
            GROUP BY i.liquidacion_id, i.owner_user_id, u.name, c.comercializadora_id, co.nombre
        ");
        $metaStmt->execute($liquidacionIds);
        foreach (($metaStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $metaRow) {
            $liqId = (int) ($metaRow['liquidacion_id'] ?? 0);
            if ($liqId <= 0) {
                continue;
            }
            $ownerId = (int) ($metaRow['owner_user_id'] ?? 0);
            if ($ownerId > 0) {
                $liquidacionOwnerMap[$liqId][$ownerId] = true;
                if (!isset($ownerOptionMap[$ownerId])) {
                    $ownerOptionMap[$ownerId] = (string) ($metaRow['owner_nombre'] ?? ('Usuario #' . $ownerId));
                }
            }
            $carrierId = (int) ($metaRow['comercializadora_id'] ?? 0);
            if ($carrierId > 0) {
                $liquidacionCarrierMap[$liqId][$carrierId] = true;
                if (!isset($carrierOptionMap[$carrierId])) {
                    $carrierOptionMap[$carrierId] = (string) ($metaRow['carrier_nombre'] ?? ('Carrier #' . $carrierId));
                }
            }
        }
    }
    if ($filters['owner_user_id'] > 0) {
        $list = array_values(array_filter($list, static function (array $row) use ($filters, $liquidacionOwnerMap): bool {
            $liqId = (int) ($row['id'] ?? 0);
            return isset($liquidacionOwnerMap[$liqId][$filters['owner_user_id']]);
        }));
    }
    if ($filters['carrier_id'] > 0) {
        $list = array_values(array_filter($list, static function (array $row) use ($filters, $liquidacionCarrierMap): bool {
            $liqId = (int) ($row['id'] ?? 0);
            return isset($liquidacionCarrierMap[$liqId][$filters['carrier_id']]);
        }));
    }
    foreach ($list as $row) {
        $liqId = (int) ($row['id'] ?? 0);
        if ($liqId <= 0) {
            continue;
        }
        $preflightByLiquidacion[$liqId] = energia_liquidacion_preflight($pdo, $liqId);
    }
    if ($filters['preflight'] !== '') {
        $list = array_values(array_filter($list, static function (array $row) use ($preflightByLiquidacion, $filters): bool {
            $liqId = (int) ($row['id'] ?? 0);
            $ok = !empty($preflightByLiquidacion[$liqId]['ok']);
            return $filters['preflight'] === 'ok' ? $ok : !$ok;
        }));
    }
    usort($list, static function (array $a, array $b) use ($filters, $scopePayoutMap): int {
        $sort = (string) ($filters['sort'] ?? 'periodo_desc');
        $periodoA = (string) ($a['periodo'] ?? '');
        $periodoB = (string) ($b['periodo'] ?? '');
        $idA = (int) ($a['id'] ?? 0);
        $idB = (int) ($b['id'] ?? 0);
        if ($sort === 'periodo_asc') {
            return [$periodoA, $idA] <=> [$periodoB, $idB];
        }
        if ($sort === 'bruto_desc') {
            return [(float) ($b['total_bruto'] ?? 0), $periodoB, $idB] <=> [(float) ($a['total_bruto'] ?? 0), $periodoA, $idA];
        }
        if ($sort === 'bruto_asc') {
            return [(float) ($a['total_bruto'] ?? 0), $periodoA, $idA] <=> [(float) ($b['total_bruto'] ?? 0), $periodoB, $idB];
        }
        if ($sort === 'visible_desc') {
            $visibleA = (float) (($scopePayoutMap[$idA]['importe_scope'] ?? 0));
            $visibleB = (float) (($scopePayoutMap[$idB]['importe_scope'] ?? 0));
            return [$visibleB, $periodoB, $idB] <=> [$visibleA, $periodoA, $idA];
        }
        if ($sort === 'recoveries_desc') {
            $recoveriesA = (float) ($a['total_recuperaciones'] ?? 0);
            $recoveriesB = (float) ($b['total_recuperaciones'] ?? 0);
            return [$recoveriesB, $periodoB, $idB] <=> [$recoveriesA, $periodoA, $idA];
        }
        return [$periodoB, $idB] <=> [$periodoA, $idA];
    });
    foreach ($list as $row) {
        $estado = (string) ($row['estado'] ?? '');
        if (isset($listSummary[$estado])) {
            $listSummary[$estado]++;
        }
        $listSummary['rows']++;
        $listSummary['total_bruto'] += (float) ($row['total_bruto'] ?? 0);
    }
} catch (Throwable $e) {
}
$listSummary['total_bruto'] = round((float) $listSummary['total_bruto'], 2);
$totalRows = count($list);
$totalPages = max(1, (int) ceil($totalRows / max(1, $filters['per_page'])));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$pageOffset = ($currentPage - 1) * $filters['per_page'];
$pagedList = array_slice($list, $pageOffset, $filters['per_page']);
$pageSummary = [
    'rows' => 0,
    'total_bruto' => 0.0,
];
$materializedRecalculateIds = [];
foreach ($pagedList as $row) {
    $liqId = (int) ($row['id'] ?? 0);
    if ($liqId <= 0) {
        continue;
    }
    $pageSummary['rows']++;
    $pageSummary['total_bruto'] += (float) ($row['total_bruto'] ?? 0);
    if (in_array((string) ($row['estado'] ?? ''), ['cerrada', 'aprobada', 'pagada'], true)) {
        $materializedRecalculateIds[] = $liqId;
    }
}
$pageSummary['total_bruto'] = round((float) $pageSummary['total_bruto'], 2);
$list = $pagedList;
$comparisonMetrics = [
    'Bruto' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_bruto'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_bruto'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Empresa' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_empresa'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_empresa'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Comerciales' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_comerciales'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_comerciales'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Directores' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_directores'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_directores'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Gerentes' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_gerentes'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_gerentes'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Recuperación BA' => [
        'current' => (float) ($previewOpenPeriodo['summary']['total_recuperaciones'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['total_recuperaciones'] ?? 0)),
        'suffix' => ' €',
        'format' => 'money',
    ],
    'Contratos' => [
        'current' => (float) ($previewOpenPeriodo['summary']['contracts_count'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['contracts_count'] ?? 0)),
        'suffix' => '',
        'format' => 'int',
    ],
    'Recoveries' => [
        'current' => (float) ($previewOpenPeriodo['summary']['recoveries_count'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['recoveries_count'] ?? 0)),
        'suffix' => '',
        'format' => 'int',
    ],
    'Pending carrier' => [
        'current' => (float) ($previewOpenPeriodo['summary']['pending_carrier_payments'] ?? 0),
        'previous' => (float) (($lastClosedComparison['summary']['pending_carrier_payments'] ?? 0)),
        'suffix' => '',
        'format' => 'int',
    ],
];
$currentLiquidacionId = (int) ($previewOpenPeriodo['existing_liquidacion_id'] ?? 0);
$previousLiquidacionId = (int) ($lastClosedComparison['liquidacion_id'] ?? 0);
$currentContractsBaseParams = ['view' => 'energia_contratos', 'modo' => 'lista'];
if ($filters['owner_user_id'] > 0) {
    $currentContractsBaseParams['owner_user_id'] = $filters['owner_user_id'];
}
if ($filters['carrier_id'] > 0) {
    $currentContractsBaseParams['carrier_id'] = $filters['carrier_id'];
}
$comparisonActionUrl = static function (string $metricLabel, string $context) use ($currentLiquidacionId, $previousLiquidacionId, $currentContractsBaseParams): string {
    $detailId = $context === 'current' ? $currentLiquidacionId : $previousLiquidacionId;
    if ($detailId > 0) {
        $params = ['view' => 'energia_liquidacion_detalle', 'id' => $detailId];
        if (in_array($metricLabel, ['Recoveries', 'Recuperación BA'], true)) {
            $params['line_type'] = 'recuperacion';
        }
        return 'router.php?' . http_build_query($params);
    }
    if ($context === 'current' && $metricLabel === 'Pending carrier') {
        $params = $currentContractsBaseParams;
        $params['carrier_payment_pending'] = 1;
        return 'router.php?' . http_build_query($params);
    }
    return '';
};
?>
<div class="space-y-5" data-core-select-engine="native">
  <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
  <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

  <?php ob_start(); ?>
    <div class="flex items-center gap-2">
      <?php if ($canRecalculate && count($materializedRecalculateIds) > 1): ?>
        <form hx-post="router.php?view=energia_liquidaciones&action=recalculate_liquidaciones_batch" hx-target="#main-content" class="inline">
          <?php foreach ($materializedRecalculateIds as $recalculateId): ?>
            <input type="hidden" name="liquidacion_ids[]" value="<?php echo (int) $recalculateId; ?>">
          <?php endforeach; ?>
          <button class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Recalcular visibles</button>
        </form>
      <?php endif; ?>
      <button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Volver a contratos</button>
    </div>
  <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Liquidaciones'; $moduleHeroDescription = $scopeFilters !== [] ? $scopeLabel : 'Revisión, cálculo y seguimiento de liquidaciones por comercializadora.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="grid grid-cols-2 xl:grid-cols-6 gap-3">
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Filtradas</p><p class="text-xl font-bold text-primary"><?php echo (int) ($listSummary['rows'] ?? 0); ?></p><p class="text-xs text-secondary mt-1">Total del conjunto filtrado</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Bruto filtrado</p><p class="text-xl font-bold text-primary"><?php echo number_format((float) ($listSummary['total_bruto'] ?? 0), 2, ',', '.'); ?> €</p><p class="text-xs text-secondary mt-1">Antes de paginar</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Borrador</p><p class="text-xl font-bold text-primary"><?php echo (int) ($listSummary['borrador'] ?? 0); ?></p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Cerrada</p><p class="text-xl font-bold text-primary"><?php echo (int) ($listSummary['cerrada'] ?? 0); ?></p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Página actual</p><p class="text-xl font-bold text-primary"><?php echo (int) ($pageSummary['rows'] ?? 0); ?></p><p class="text-xs text-secondary mt-1"><?php echo (int) $currentPage; ?> / <?php echo (int) $totalPages; ?></p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Bruto página</p><p class="text-xl font-bold text-primary"><?php echo number_format((float) ($pageSummary['total_bruto'] ?? 0), 2, ',', '.'); ?> €</p><p class="text-xs text-secondary mt-1">Solo filas renderizadas</p></div>
    </div>
    <form hx-get="router.php?view=energia_liquidaciones" hx-target="#main-content" class="mt-4 grid grid-cols-1 md:grid-cols-4 xl:grid-cols-10 gap-3 items-end">
      <label class="block"><span class="label-mono text-[10px] text-secondary">Estado</span><select name="liq_estado" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><option value="borrador" <?php echo $filters['estado'] === 'borrador' ? 'selected' : ''; ?>>Borrador</option><option value="cerrada" <?php echo $filters['estado'] === 'cerrada' ? 'selected' : ''; ?>>Cerrada</option><option value="aprobada" <?php echo $filters['estado'] === 'aprobada' ? 'selected' : ''; ?>>Aprobada</option><option value="pagada" <?php echo $filters['estado'] === 'pagada' ? 'selected' : ''; ?>>Pagada</option></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Preflight</span><select name="liq_preflight" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><option value="ok" <?php echo $filters['preflight'] === 'ok' ? 'selected' : ''; ?>>OK</option><option value="blocked" <?php echo $filters['preflight'] === 'blocked' ? 'selected' : ''; ?>>Bloqueadas</option></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Periodo desde</span><input type="month" name="liq_periodo_desde" value="<?php echo s((string) $filters['periodo_desde']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Periodo hasta</span><input type="month" name="liq_periodo_hasta" value="<?php echo s((string) $filters['periodo_hasta']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Comercial</span><select name="liq_owner" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><?php foreach ($ownerOptionMap as $ownerId => $ownerName): ?><option value="<?php echo (int) $ownerId; ?>" <?php echo (int) $filters['owner_user_id'] === (int) $ownerId ? 'selected' : ''; ?>><?php echo s((string) $ownerName); ?></option><?php endforeach; ?></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Comercializadora</span><select name="liq_carrier" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todas</option><?php foreach ($carrierOptionMap as $carrierId => $carrierName): ?><option value="<?php echo (int) $carrierId; ?>" <?php echo (int) $filters['carrier_id'] === (int) $carrierId ? 'selected' : ''; ?>><?php echo s((string) $carrierName); ?></option><?php endforeach; ?></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Orden</span><select id="energia-liq-sort" name="liq_sort" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="periodo_desc" <?php echo $filters['sort'] === 'periodo_desc' ? 'selected' : ''; ?>>Periodo reciente</option><option value="periodo_asc" <?php echo $filters['sort'] === 'periodo_asc' ? 'selected' : ''; ?>>Periodo antiguo</option><option value="bruto_desc" <?php echo $filters['sort'] === 'bruto_desc' ? 'selected' : ''; ?>>Mayor bruto</option><option value="bruto_asc" <?php echo $filters['sort'] === 'bruto_asc' ? 'selected' : ''; ?>>Menor bruto</option><option value="visible_desc" <?php echo $filters['sort'] === 'visible_desc' ? 'selected' : ''; ?>>Mayor importe visible</option><option value="recoveries_desc" <?php echo $filters['sort'] === 'recoveries_desc' ? 'selected' : ''; ?>>Más recoveries</option></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Por página</span><select id="energia-liq-per-page" name="liq_per_page" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="12" <?php echo $filters['per_page'] === 12 ? 'selected' : ''; ?>>12</option><option value="24" <?php echo $filters['per_page'] === 24 ? 'selected' : ''; ?>>24</option><option value="48" <?php echo $filters['per_page'] === 48 ? 'selected' : ''; ?>>48</option><option value="96" <?php echo $filters['per_page'] === 96 ? 'selected' : ''; ?>>96</option></select></label>
      <div class="flex gap-2 md:col-span-2 xl:col-span-2">
        <button class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Filtrar</button>
        <button type="button" hx-get="router.php?view=energia_liquidaciones" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Reset</button>
      </div>
    </form>
  </section>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
      <div>
        <p class="label-mono text-[10px] text-secondary mb-1">Periodo actual</p>
        <h3 class="font-display font-bold text-primary uppercase"><?php echo s($currentPeriodo); ?></h3>
        <?php if (!empty($previewOpenPeriodo['has_liquidacion'])): ?>
          <p class="text-sm text-secondary mt-1">Ya existe liquidación para este periodo con estado <?php echo s((string) ($previewOpenPeriodo['existing_liquidacion_estado'] ?? 'borrador')); ?>.</p>
        <?php else: ?>
          <p class="text-sm text-secondary mt-1">Vista previa del periodo abierto usando la lógica real de liquidación del módulo.</p>
        <?php endif; ?>
        <?php if ($filters['owner_user_id'] > 0 || $filters['carrier_id'] > 0): ?>
          <p class="label-mono text-[10px] text-secondary mt-2">Preview ajustado a los filtros económicos activos de esta bandeja.</p>
        <?php endif; ?>
        <?php if ($currentPeriodoSchedule['payout_label'] !== ''): ?>
          <p class="label-mono text-[10px] text-secondary mt-2">Corte <?php echo s((string) ($currentPeriodoSchedule['cutoff_label'] ?? '')); ?> · pago previsto <?php echo s((string) ($currentPeriodoSchedule['payout_label'] ?? '')); ?></p>
        <?php endif; ?>
      </div>
      <div class="flex gap-2 flex-wrap">
        <?php if (!empty($previewOpenPeriodo['has_liquidacion']) && (int) ($previewOpenPeriodo['existing_liquidacion_id'] ?? 0) > 0): ?>
          <button hx-get="router.php?view=energia_liquidacion_detalle&id=<?php echo (int) ($previewOpenPeriodo['existing_liquidacion_id'] ?? 0); ?>" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Abrir liquidación actual</button>
        <?php elseif ($canCreate): ?>
          <button hx-post="router.php?view=energia_liquidaciones&action=create_liquidacion" hx-target="#main-content" hx-vals='{"periodo":"<?php echo s($currentPeriodo); ?>","pct_empresa":"<?php echo s((string) ($previewOpenPeriodo['percentages']['pct_empresa'] ?? 40)); ?>","pct_gerencia":"<?php echo s((string) ($previewOpenPeriodo['percentages']['pct_gerencia'] ?? 20)); ?>","pct_comercial":"<?php echo s((string) ($previewOpenPeriodo['percentages']['pct_comercial'] ?? 40)); ?>","include_recoveries":"1"}' class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Generar periodo actual</button>
        <?php endif; ?>
      </div>
    </div>
    <div class="grid grid-cols-2 xl:grid-cols-7 gap-3 mt-4">
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Contratos</p><p class="text-xl font-bold text-primary"><?php echo (int) ($previewOpenPeriodo['summary']['contracts_count'] ?? 0); ?></p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Recoveries</p><p class="text-xl font-bold text-violet-700"><?php echo (int) ($previewOpenPeriodo['summary']['recoveries_count'] ?? 0); ?></p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Bruto</p><p class="text-xl font-bold text-primary"><?php echo number_format((float) ($previewOpenPeriodo['summary']['total_bruto'] ?? 0), 2, ',', '.'); ?> €</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Empresa</p><p class="text-xl font-bold text-primary"><?php echo number_format((float) ($previewOpenPeriodo['summary']['total_empresa'] ?? 0), 2, ',', '.'); ?> €</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Comerciales</p><p class="text-xl font-bold text-primary"><?php echo number_format((float) ($previewOpenPeriodo['summary']['total_comerciales'] ?? 0), 2, ',', '.'); ?> €</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Recuperación BA</p><p class="text-xl font-bold text-rose-700"><?php echo number_format((float) ($previewOpenPeriodo['summary']['total_recuperaciones'] ?? 0), 2, ',', '.'); ?> €</p></div>
      <div class="bg-neutral rounded-lg border border-secondary/10 p-3"><p class="label-mono text-[10px] text-secondary">Pago carrier pendiente</p><p class="text-xl font-bold text-amber-700"><?php echo (int) ($previewOpenPeriodo['summary']['pending_carrier_payments'] ?? 0); ?></p></div>
    </div>
    <?php if (!empty($lastClosedComparison['found'])): ?>
      <div class="mt-4 rounded-lg border border-secondary/10 bg-neutral/30 p-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
          <div>
            <p class="label-mono text-[10px] text-secondary">Comparativa rápida</p>
            <h4 class="font-display font-bold text-primary mt-1">Vs última liquidación materializada · <?php echo s((string) ($lastClosedComparison['periodo'] ?? '')); ?></h4>
            <p class="text-sm text-secondary mt-1">Estado <?php echo s((string) ($lastClosedComparison['estado'] ?? 'cerrada')); ?><?php if (($lastClosedComparison['liquidacion_id'] ?? 0) > 0): ?> · <button hx-get="router.php?view=energia_liquidacion_detalle&id=<?php echo (int) ($lastClosedComparison['liquidacion_id'] ?? 0); ?>" hx-target="#main-content" class="underline decoration-dotted underline-offset-2">abrir detalle</button><?php endif; ?></p>
          </div>
          <p class="label-mono text-[10px] text-secondary">La comparación reutiliza el mismo scope y filtros económicos activos.</p>
        </div>
        <div class="grid grid-cols-2 xl:grid-cols-4 2xl:grid-cols-8 gap-3 mt-4">
          <?php foreach ($comparisonMetrics as $label => $metric): ?>
            <?php
            $currentValue = (float) ($metric['current'] ?? 0);
            $previousValue = (float) ($metric['previous'] ?? 0);
            $deltaValue = $currentValue - $previousValue;
            $deltaClass = abs($deltaValue) <= 0.009 ? 'text-secondary' : ($deltaValue > 0 ? 'text-emerald-700' : 'text-rose-700');
            $currentText = ($metric['format'] === 'int')
                ? (string) ((int) round($currentValue))
                : number_format($currentValue, 2, ',', '.');
            $previousText = ($metric['format'] === 'int')
                ? (string) ((int) round($previousValue))
                : number_format($previousValue, 2, ',', '.');
            $deltaText = ($metric['format'] === 'int')
                ? (($deltaValue > 0 ? '+' : '') . (string) ((int) round($deltaValue)))
                : (($deltaValue > 0 ? '+' : '') . number_format($deltaValue, 2, ',', '.'));
            ?>
            <div class="rounded-lg border border-secondary/10 bg-surface p-3">
              <p class="label-mono text-[10px] text-secondary"><?php echo s($label); ?></p>
              <p class="text-xl font-bold text-primary"><?php echo s($currentText . (string) ($metric['suffix'] ?? '')); ?></p>
              <p class="text-xs text-secondary mt-1">Última cerrada: <?php echo s($previousText . (string) ($metric['suffix'] ?? '')); ?></p>
              <p class="text-xs mt-1 <?php echo s($deltaClass); ?>">Delta <?php echo s($deltaText . (string) ($metric['suffix'] ?? '')); ?></p>
              <?php
              $currentActionUrl = $comparisonActionUrl((string) $label, 'current');
              $previousActionUrl = $comparisonActionUrl((string) $label, 'previous');
              ?>
              <?php if ($currentActionUrl !== '' || $previousActionUrl !== ''): ?>
                <div class="mt-2 flex flex-wrap gap-2">
                  <?php if ($currentActionUrl !== ''): ?>
                    <button type="button" hx-get="<?php echo s($currentActionUrl); ?>" hx-target="#main-content" class="px-2 py-1 rounded-md border border-secondary/20 label-mono text-[9px] text-secondary"><?php echo $currentLiquidacionId > 0 ? 'Abrir actual' : 'Abrir contratos'; ?></button>
                  <?php endif; ?>
                  <?php if ($previousActionUrl !== ''): ?>
                    <button type="button" hx-get="<?php echo s($previousActionUrl); ?>" hx-target="#main-content" class="px-2 py-1 rounded-md border border-secondary/20 label-mono text-[9px] text-secondary">Abrir anterior</button>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php if (empty($previewOpenPeriodo['by_owner'])): ?>
      <p class="label-mono text-[10px] text-secondary mt-4"><?php echo !empty($previewOpenPeriodo['has_liquidacion']) ? 'El periodo ya está materializado; consulta el detalle de la liquidación actual.' : 'No hay estimaciones abiertas para este periodo con el scope actual.'; ?></p>
    <?php else: ?>
      <div class="mt-4 overflow-x-auto">
        <table data-ds-component="table" class="w-full min-w-[980px]">
          <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Comercial</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Recoveries</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto comisiones</th><th class="px-4 py-3 label-mono text-secondary text-left">Recoveries €</th><th class="px-4 py-3 label-mono text-secondary text-left">Neto</th><th class="px-4 py-3 label-mono text-secondary text-left">Comercial</th><th class="px-4 py-3 label-mono text-secondary text-left">Gerente</th><th class="px-4 py-3 label-mono text-secondary text-left">Director</th></tr></thead>
          <tbody>
          <?php foreach (array_slice((array) ($previewOpenPeriodo['by_owner'] ?? []), 0, 10) as $row): ?>
            <tr class="border-b border-secondary/10">
              <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['owner_nombre'] ?? 'Sin comercial')); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contracts'] ?? 0); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['recoveries'] ?? 0); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['gross_contracts'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-rose-700"><?php echo number_format((float) ($row['gross_recoveries'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm font-semibold <?php echo (float) ($row['total'] ?? 0) < 0 ? 'text-rose-700' : 'text-primary'; ?>"><?php echo number_format((float) ($row['total'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['comercial'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['gerente'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['director'] ?? 0), 2, ',', '.'); ?> €</td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (!empty($previewOpenPeriodo['by_carrier'])): ?>
      <div class="mt-4 overflow-x-auto">
        <table data-ds-component="table" class="w-full min-w-[920px]">
          <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Comercializadora</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Recoveries</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto comisiones</th><th class="px-4 py-3 label-mono text-secondary text-left">Recoveries €</th><th class="px-4 py-3 label-mono text-secondary text-left">Neto</th><th class="px-4 py-3 label-mono text-secondary text-left">Pago carrier pendiente</th><th class="px-4 py-3 label-mono text-secondary text-left">Comercial</th></tr></thead>
          <tbody>
          <?php foreach (array_slice((array) ($previewOpenPeriodo['by_carrier'] ?? []), 0, 8) as $row): ?>
            <tr class="border-b border-secondary/10">
              <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['carrier_nombre'] ?? 'Sin comercializadora')); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contracts'] ?? 0); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['recoveries'] ?? 0); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['gross_contracts'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-rose-700"><?php echo number_format((float) ($row['gross_recoveries'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm font-semibold <?php echo (float) ($row['total'] ?? 0) < 0 ? 'text-rose-700' : 'text-primary'; ?>"><?php echo number_format((float) ($row['total'] ?? 0), 2, ',', '.'); ?> €</td>
              <td class="px-4 py-3 text-sm text-amber-700"><?php echo (int) ($row['pending_payment_count'] ?? 0); ?></td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['comercial'] ?? 0), 2, ',', '.'); ?> €</td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <?php if ($canCreate): ?>
  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <form hx-post="router.php?view=energia_liquidaciones&action=create_liquidacion" hx-target="#main-content" class="flex flex-wrap items-end gap-3">
      <label class="block"><span class="label-mono text-[10px] text-secondary">Periodo</span><input type="month" name="periodo" required class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">% Empresa</span><input type="number" name="pct_empresa" step="0.01" min="0" max="100" value="40" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">% Gerencia</span><input type="number" name="pct_gerencia" step="0.01" min="0" max="100" value="20" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">% Comercial</span><input type="number" name="pct_comercial" step="0.01" min="0" max="100" value="40" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Recuperaciones BA</span><select name="include_recoveries" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="1">Si</option><option value="0">No</option></select></label>
      <button class="px-5 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Generar liquidacion</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto">
      <table data-ds-component="table" class="w-full text-left border-collapse min-w-[1120px]">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary">Periodo</th><th class="px-4 py-3 label-mono text-secondary">Estado</th><th class="px-4 py-3 label-mono text-secondary">Preflight</th><th class="px-4 py-3 label-mono text-secondary">Bruto</th><th class="px-4 py-3 label-mono text-secondary">Empresa</th><th class="px-4 py-3 label-mono text-secondary">Gerencias</th><th class="px-4 py-3 label-mono text-secondary">Directores</th><th class="px-4 py-3 label-mono text-secondary">Gerentes</th><th class="px-4 py-3 label-mono text-secondary">Venta propia gerente</th><th class="px-4 py-3 label-mono text-secondary">Equipo gerente</th><th class="px-4 py-3 label-mono text-secondary">Comerciales</th><th class="px-4 py-3 label-mono text-secondary">Recuperaciones</th><th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th></tr></thead>
        <tbody class="divide-y divide-secondary/10">
          <?php if (!$list): ?><tr><td colspan="13" class="px-6 py-10 text-center label-mono text-[10px] text-secondary"><?php echo $scopeFilters !== [] ? 'Sin liquidaciones visibles para tu scope actual.' : 'Sin liquidaciones generadas.'; ?></td></tr><?php endif; ?>
          <?php foreach ($list as $row): ?>
            <?php $preflight = $preflightByLiquidacion[(int) ($row['id'] ?? 0)] ?? null; ?>
            <?php $scopeItem = $scopePayoutMap[(int) ($row['id'] ?? 0)] ?? null; ?>
            <?php $schedule = energia_liquidacion_schedule((string) ($row['periodo'] ?? '')); ?>
            <tr>
              <td class="px-4 py-3 text-sm font-semibold text-primary"><?php echo s((string)$row['periodo']); ?><?php if (is_array($scopeItem)): ?><p class="text-xs text-secondary mt-1">Visible <?php echo number_format((float) ($scopeItem['importe_scope'] ?? 0), 2, ',', '.'); ?> €</p><?php endif; ?><?php if (($schedule['payout_label'] ?? '') !== ''): ?><p class="text-xs text-secondary mt-1">Pago previsto <?php echo s((string) ($schedule['payout_label'] ?? '')); ?></p><?php endif; ?></td>
              <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px]"><?php echo s((string)$row['estado']); ?></span></td>
              <td class="px-4 py-3 text-sm text-primary">
                <?php if (is_array($preflight) && !empty($preflight['ok'])): ?>
                  <span class="inline-flex px-2 py-1 rounded-xs border border-emerald-500/30 label-mono text-[9px] text-emerald-700">OK</span>
                <?php else: ?>
                  <span class="inline-flex px-2 py-1 rounded-xs border border-amber-500/30 label-mono text-[9px] text-amber-700">Bloqueada</span>
                <?php endif; ?>
                <?php if (is_array($preflight)): ?>
                  <p class="text-xs text-secondary mt-1"><?php echo (int) ($preflight['counts']['comerciales_sin_cobertura'] ?? 0); ?> sin cobertura</p>
                  <p class="text-xs text-secondary"><?php echo (int) ($preflight['counts']['integridad_bloqueos'] ?? 0); ?> bloqueos econ. · <?php echo (int) ($preflight['counts']['integridad_avisos'] ?? 0); ?> avisos</p>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)$row['total_bruto'], 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)$row['total_empresa'], 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)$row['total_gerencias'], 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)($row['total_directores'] ?? 0), 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)($row['total_gerentes'] ?? 0), 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)($row['total_venta_propia_gerente'] ?? 0), 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)($row['total_equipo_gerente'] ?? 0), 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)$row['total_comerciales'], 2); ?> €</td>
              <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float)($row['total_recuperaciones'] ?? 0), 2); ?> €</td>
              <td class="px-4 py-3 text-right">
                <?php if ((string)$row['estado'] === 'borrador' && $canClose && (!is_array($preflight) || !empty($preflight['ok']))): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=close_liquidacion" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Cerrar</button>
                </form>
                <?php elseif ((string)$row['estado'] === 'borrador' && $canClose): ?>
                  <span class="px-3 py-1 rounded-xs border border-amber-500/30 text-amber-700 label-mono text-[9px]">Revisar preflight</span>
                <?php endif; ?>
                <button hx-get="router.php?view=energia_liquidacion_detalle&id=<?php echo (int)$row['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Detalle</button>
                <?php if ((string)$row['estado'] === 'cerrada' && $canApprove): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=approve_liquidacion" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Aprobar</button>
                </form>
                <?php endif; ?>
                <?php if (in_array((string)$row['estado'], ['cerrada', 'aprobada'], true) && $canReopen): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=reopen_liquidacion" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-amber-500/30 text-amber-700 label-mono text-[9px]">Reabrir</button>
                </form>
                <?php endif; ?>
                <?php if ((string)$row['estado'] === 'aprobada' && $canPay): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=pay_liquidacion" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Pagar</button>
                </form>
                <?php endif; ?>
                <?php if (in_array((string) $row['estado'], ['cerrada', 'aprobada', 'pagada'], true) && $canRecalculate): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=recalculate_liquidacion" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Recalcular</button>
                </form>
                <?php endif; ?>
                <?php if ($canExport): ?>
                <form hx-post="router.php?view=energia_liquidaciones&action=export_liquidacion_resumen_xls" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Exportar resumen</button>
                </form>
                <form hx-post="router.php?view=energia_liquidaciones&action=export_liquidacion_csv" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Exportar CSV</button>
                </form>
                <form hx-post="router.php?view=energia_liquidaciones&action=export_liquidacion_asientos_csv" hx-target="#main-content" class="inline">
                  <input type="hidden" name="liquidacion_id" value="<?php echo (int)$row['id']; ?>">
                  <button class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Exportar asientos</button>
                </form>
                <?php endif; ?>
                <?php if (!((string)$row['estado'] === 'borrador' && $canClose) && !((string)$row['estado'] === 'cerrada' && $canApprove) && !(in_array((string)$row['estado'], ['cerrada', 'aprobada'], true) && $canReopen) && !((string)$row['estado'] === 'aprobada' && $canPay) && !(in_array((string) $row['estado'], ['cerrada', 'aprobada', 'pagada'], true) && $canRecalculate) && !$canExport): ?>
                  <span class="label-mono text-[9px] text-secondary">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3 border-t border-secondary/10 flex items-center justify-between gap-3">
      <p class="label-mono text-[10px] text-secondary">
        <?php
        $fromRow = $totalRows > 0 ? ($pageOffset + 1) : 0;
        $toRow = $totalRows > 0 ? min($pageOffset + $filters['per_page'], $totalRows) : 0;
        ?>
        Mostrando <?php echo (int) $fromRow; ?>-<?php echo (int) $toRow; ?> de <?php echo (int) $totalRows; ?> liquidaciones
      </p>
      <div class="flex gap-2 flex-wrap justify-end">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <button
            hx-get="router.php?view=energia_liquidaciones&liq_page=<?php echo $i; ?>&liq_estado=<?php echo urlencode((string) $filters['estado']); ?>&liq_preflight=<?php echo urlencode((string) $filters['preflight']); ?>&liq_periodo_desde=<?php echo urlencode((string) $filters['periodo_desde']); ?>&liq_periodo_hasta=<?php echo urlencode((string) $filters['periodo_hasta']); ?>&liq_owner=<?php echo (int) $filters['owner_user_id']; ?>&liq_carrier=<?php echo (int) $filters['carrier_id']; ?>&liq_sort=<?php echo urlencode((string) $filters['sort']); ?>&liq_per_page=<?php echo (int) $filters['per_page']; ?>"
            hx-target="#main-content"
            class="px-3 py-1 rounded-xs border <?php echo $i === $currentPage ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary'; ?> label-mono text-[9px]"
          ><?php echo $i; ?></button>
        <?php endfor; ?>
      </div>
    </div>
  </section>
</div>
<script>
(() => {
  const sortSelect = document.getElementById('energia-liq-sort');
  const perPageSelect = document.getElementById('energia-liq-per-page');
  if (!sortSelect || !perPageSelect || !window.fetch) {
    return;
  }
  let saveTimer = null;
  const persistView = () => {
    const payload = {
      sort: String(sortSelect.value || 'periodo_desc'),
      per_page: Number(perPageSelect.value || 24)
    };
    fetch('actions/usuarios/save_setting.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json; charset=UTF-8' },
      body: JSON.stringify({
        key: 'energia_liquidaciones_view_v1',
        value: JSON.stringify(payload)
      })
    }).catch(() => {});
  };
  const queuePersistView = () => {
    if (saveTimer) {
      window.clearTimeout(saveTimer);
    }
    saveTimer = window.setTimeout(persistView, 180);
  };
  sortSelect.addEventListener('change', queuePersistView);
  perPageSelect.addEventListener('change', queuePersistView);
})();
</script>
